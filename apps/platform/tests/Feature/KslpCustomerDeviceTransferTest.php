<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Services\Licensing\Kslp\KslpActivationProof;
use App\Services\Licensing\Kslp\KslpLicenseControlPlane;
use App\Services\Licensing\Kslp\KslpIssuerSubscriptionAuthority;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use KMJ\MainPlatform\Organizations\Models\Organization;
use Tests\TestCase;

final class KslpCustomerDeviceTransferTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config()->set('services.kmj_customer_device_transfer.enabled', true);
    }

    /** @return array{string, string} */
    private function identity(): array
    {
        $pair = sodium_crypto_sign_keypair();
        $public = sodium_crypto_sign_publickey($pair);
        $secret = sodium_crypto_sign_secretkey($pair);

        return ['ed25519:'.rtrim(strtr(base64_encode($public), '+/', '-_'), '='), $secret];
    }

    /** @return array{string, string, string} */
    private function proof(string $licenseId, string $identity, string $secret): array
    {
        $challenge = app(KslpActivationProof::class)->challenge($licenseId, $identity);
        $message = 'KSLP-ACTIVATE-v1|'.$licenseId.'|'.$challenge['nonce'];
        $signature = rtrim(strtr(base64_encode(
            sodium_crypto_sign_detached($message, $secret),
        ), '+/', '-_'), '=');

        return [$challenge['challenge_id'], $challenge['nonce'], $signature];
    }

    /** @param array<string, string> $payload
     * @return array<string, string>
     */
    private function withDeviceBindingSignature(string $licenseId, string $secret, array $payload): array
    {
        $message = implode('|', [
            'KSLP-DEVICE-TRANSFER-v1',
            $licenseId,
            $payload['server_identity'],
            $payload['machine_hash'],
            $payload['request_id'],
            $payload['challenge_id'],
            $payload['nonce'],
        ]);

        return [
            ...$payload,
            'device_signature' => rtrim(strtr(base64_encode(
                sodium_crypto_sign_detached($message, $secret),
            ), '+/', '-_'), '='),
        ];
    }

    /** @return array{User, string, string, string} */
    private function activeAccount(): array
    {
        $customer = User::factory()->create(['email_verified_at' => now()]);
        $license = app(KslpLicenseControlPlane::class)->issue(
            (string) $customer->getKey(), 'professional', 'test-owner', 'verified purchase fixture',
        );

        [$identity, $secret] = $this->identity();
        [$challenge, $nonce, $signature] = $this->proof($license['id'], $identity, $secret);
        $activation = app(KslpLicenseControlPlane::class)->activate(
            $license['id'], $identity, str_repeat('a', 64), 'first-device',
            'test-owner', $challenge, $nonce, $signature,
        );

        // Fixtures only: real customers must wait for a 24-hour cooldown.
        DB::table('kslp_activations')->where('id', $activation['id'])->update([
            'activated_at' => now()->subDays(2),
        ]);

        return [$customer, $license['id'], $activation['id'], $identity];
    }

    private function signedIn(User $customer): void
    {
        $this->actingAs($customer)->withSession(['auth.password_confirmed_at' => time()]);
    }

    public function test_guest_and_unverified_accounts_cannot_request_transfer(): void
    {
        $licenseId = (string) Str::uuid();
        $this->post("/licensing/devices/transfer/{$licenseId}/challenge", [])
            ->assertRedirect('/login');

        $unverified = User::factory()->create(['email_verified_at' => null]);
        $this->actingAs($unverified)->withSession(['auth.password_confirmed_at' => time()])
            ->post("/licensing/devices/transfer/{$licenseId}/challenge", [
                'server_identity' => $this->identity()[0],
            ])->assertRedirect(route('verification.notice'));
    }

    public function test_transfer_endpoints_are_default_off_even_for_verified_user(): void
    {
        [$user, $licenseId] = $this->activeAccount();
        $this->signedIn($user);
        config()->set('services.kmj_customer_device_transfer.enabled', false);
        $this->post("/licensing/devices/transfer/{$licenseId}/challenge", [
            'server_identity' => $this->identity()[0],
        ])->assertStatus(503);
        $this->post("/licensing/devices/transfer/{$licenseId}/complete", [])
            ->assertStatus(503);
        $this->assertDatabaseCount('kslp_activation_challenges', 1);
    }

    public function test_legacy_delegated_cloudos_seat_cannot_transfer_after_issuer_suspension(): void
    {
        [$customer, $licenseId, $oldSeat] = $this->activeAccount();
        $this->signedIn($customer);

        $org = Organization::query()->create([
            'name' => 'Legacy Vendor CloudOS Recovery',
            'slug' => 'legacy-delegated-cloudos-transfer',
        ]);
        $orgId = (string) $org->id;
        app(KslpIssuerSubscriptionAuthority::class)
            ->subscribe($orgId, 'professional', 3, 100);

        // Historical policy violation: an official KMJ_CLOUDOS license
        // points at an unrelated developer issuer rather than KMJ authority.
        DB::table('kslp_licenses')->where('id', $licenseId)->update([
            'issuer_organization_id' => $orgId,
        ]);
        DB::table('kslp_issuer_subscriptions')->where('organization_id', $orgId)
            ->update(['status' => 'suspended']);

        [$identity] = $this->identity();
        $this->postJson("/licensing/devices/transfer/{$licenseId}/challenge", [
            'server_identity' => $identity,
        ])->assertStatus(409)->assertJsonPath('error', 'KSLP_DEVICE_TRANSFER_DENIED');

        $this->assertDatabaseHas('kslp_activations', [
            'id' => $oldSeat, 'license_id' => $licenseId, 'deactivated_at' => null,
        ]);
        $this->assertDatabaseHas('kslp_licenses', ['id' => $licenseId, 'sequence' => 1]);
        self::assertSame(0, DB::table('kslp_license_events')
            ->where('license_id', $licenseId)->where('action', 'transferred')->count());
    }

    public function test_malformed_license_path_is_denied_before_postgresql_uuid_comparison(): void
    {
        [$customer, $licenseId, $original] = $this->activeAccount();
        $this->signedIn($customer);
        [$identity, $secret] = $this->identity();

        // This is not a 404-only route fixture: exercise the service's
        // UUID fail-closed check with a valid request body.
        $this->postJson('/licensing/devices/transfer/not-a-uuid/challenge', [
            'server_identity' => $identity,
        ])->assertStatus(409)->assertJsonPath('error', 'KSLP_DEVICE_TRANSFER_DENIED');

        $challenge = app(KslpActivationProof::class)->challenge($licenseId, $identity);
        $payload = $this->withDeviceBindingSignature($licenseId, $secret, [
            'server_identity' => $identity,
            'machine_hash' => str_repeat('b', 64),
            'request_id' => (string) Str::uuid(),
            'challenge_id' => $challenge['challenge_id'],
            'nonce' => $challenge['nonce'],
            'signature' => rtrim(strtr(base64_encode(sodium_crypto_sign_detached(
                'KSLP-ACTIVATE-v1|'.$licenseId.'|'.$challenge['nonce'], $secret,
            )), '+/', '-_'), '='),
            'reason' => 'Customer requested a verified workstation replacement',
        ]);

        $this->postJson('/licensing/devices/transfer/not-a-uuid/complete', $payload)
            ->assertStatus(409)->assertJsonPath('error', 'KSLP_DEVICE_TRANSFER_DENIED');

        $this->assertDatabaseHas('kslp_activations', [
            'id' => $original, 'license_id' => $licenseId, 'deactivated_at' => null,
        ]);
        $this->assertDatabaseHas('kslp_activation_challenges', [
            'id' => $challenge['challenge_id'], 'used_at' => null,
        ]);
        $this->assertDatabaseHas('kslp_licenses', ['id' => $licenseId, 'sequence' => 1]);
        self::assertSame(0, DB::table('kslp_license_events')
            ->where('license_id', $licenseId)->where('action', 'transferred')->count());
    }

    public function test_other_customers_cannot_challenge_or_transfer_a_foreign_license(): void
    {
        [, $licenseId, $original] = $this->activeAccount();
        $other = User::factory()->create(['email_verified_at' => now()]);
        $this->signedIn($other);
        [$identity] = $this->identity();

        $this->postJson("/licensing/devices/transfer/{$licenseId}/challenge", [
            'server_identity' => $identity,
        ])->assertStatus(409)->assertJson(['error' => 'KSLP_DEVICE_TRANSFER_DENIED']);

        $this->assertDatabaseHas('kslp_activations', [
            'id' => $original, 'deactivated_at' => null,
        ]);
    }

    public function test_foreign_verified_user_cannot_complete_an_owner_challenge(): void
    {
        [$owner, $licenseId, $original] = $this->activeAccount();
        $this->signedIn($owner);
        [$identity, $secret] = $this->identity();

        // A real, authorized owner issues the proof before the account switches.
        $challenge = $this->postJson("/licensing/devices/transfer/{$licenseId}/challenge", [
            'server_identity' => $identity,
        ])->assertOk()->json();
        $signature = rtrim(strtr(base64_encode(sodium_crypto_sign_detached(
            'KSLP-ACTIVATE-v1|'.$licenseId.'|'.$challenge['nonce'],
            $secret,
        )), '+/', '-_'), '=');
        $payload = $this->withDeviceBindingSignature($licenseId, $secret, [
            'server_identity' => $identity,
            'machine_hash' => str_repeat('b', 64),
            'request_id' => (string) Str::uuid(),
            'challenge_id' => $challenge['challenge_id'],
            'nonce' => $challenge['nonce'],
            'signature' => $signature,
            'reason' => 'Authorized owner workstation replacement',
        ]);

        // Device proof never replaces current customer/tenant authorization.
        $other = User::factory()->create(['email_verified_at' => now()]);
        $this->signedIn($other);
        $this->postJson("/licensing/devices/transfer/{$licenseId}/complete", $payload)
            ->assertStatus(409)
            ->assertJsonPath('error', 'KSLP_DEVICE_TRANSFER_DENIED');

        $this->assertDatabaseCount('kslp_activations', 1);
        $this->assertDatabaseHas('kslp_activations', [
            'id' => $original, 'license_id' => $licenseId, 'deactivated_at' => null,
        ]);
        $this->assertDatabaseHas('kslp_licenses', ['id' => $licenseId, 'sequence' => 1]);
        $this->assertDatabaseHas('kslp_activation_challenges', [
            'id' => $challenge['challenge_id'], 'used_at' => null,
        ]);
        self::assertSame(0, DB::table('kslp_license_events')
            ->where('license_id', $licenseId)->where('action', 'transferred')->count());

        // The denied foreign request must not destroy the genuine owner's proof.
        $this->signedIn($owner);
        $this->postJson("/licensing/devices/transfer/{$licenseId}/complete", $payload)
            ->assertOk()->assertJsonPath('status', 'device_transfer_recorded_pending_signed_lease');
    }

    public function test_revoked_organization_membership_cannot_complete_earlier_valid_proof(): void
    {
        [$owner, $licenseId, $original] = $this->activeAccount();
        $this->signedIn($owner);
        $this->post('/organizations', ['name' => 'Revoked Device Recovery Team']);
        $organization = (string) DB::table('organization_memberships')
            ->where('user_id', $owner->getKey())->value('organization_id');
        self::assertNotSame('', $organization);

        // Create an organization-owned license fixture: member authority is
        // checked afresh on BOTH challenge and transfer completion requests.
        DB::table('kslp_licenses')->where('id', $licenseId)
            ->update(['customer_id' => $organization]);

        [$identity, $secret] = $this->identity();
        $challenge = $this->postJson("/licensing/devices/transfer/{$licenseId}/challenge", [
            'server_identity' => $identity,
        ])->assertOk()->json();

        $payload = $this->withDeviceBindingSignature($licenseId, $secret, [
            'server_identity' => $identity,
            'machine_hash' => str_repeat('b', 64),
            'request_id' => (string) Str::uuid(),
            'challenge_id' => $challenge['challenge_id'],
            'nonce' => $challenge['nonce'],
            'signature' => rtrim(strtr(base64_encode(sodium_crypto_sign_detached(
                'KSLP-ACTIVATE-v1|'.$licenseId.'|'.$challenge['nonce'], $secret,
            )), '+/', '-_'), '='),
            'reason' => 'Organization owner replacement after approved service incident',
        ]);

        DB::table('organization_memberships')
            ->where('user_id', $owner->getKey())
            ->where('organization_id', $organization)->delete();

        $this->postJson("/licensing/devices/transfer/{$licenseId}/complete", $payload)
            ->assertStatus(409)->assertJsonPath('error', 'KSLP_DEVICE_TRANSFER_DENIED');

        $this->assertDatabaseHas('kslp_activations', [
            'id' => $original, 'license_id' => $licenseId, 'deactivated_at' => null,
        ]);
        $this->assertDatabaseHas('kslp_activation_challenges', [
            'id' => $challenge['challenge_id'], 'used_at' => null,
        ]);
        $this->assertDatabaseHas('kslp_licenses', ['id' => $licenseId, 'sequence' => 1]);
        self::assertSame(0, DB::table('kslp_license_events')
            ->where('license_id', $licenseId)->where('action', 'transferred')->count());
    }

    public function test_signed_proof_transfers_one_seat_and_retry_never_redebits_sequence(): void
    {
        [$user, $licenseId, $original] = $this->activeAccount();
        $this->signedIn($user);
        [$identity, $secret] = $this->identity();

        $challenge = $this->postJson("/licensing/devices/transfer/{$licenseId}/challenge", [
            'server_identity' => $identity,
        ])->assertOk()->assertJsonPath('status', 'proof_required')->json();

        $signature = rtrim(strtr(base64_encode(sodium_crypto_sign_detached(
            'KSLP-ACTIVATE-v1|'.$licenseId.'|'.$challenge['nonce'],
            $secret,
        )), '+/', '-_'), '=');
        $payload = $this->withDeviceBindingSignature($licenseId, $secret, [
            'server_identity' => $identity,
            'machine_hash' => str_repeat('b', 64),
            'request_id' => (string) Str::uuid(),
            'challenge_id' => $challenge['challenge_id'],
            'nonce' => $challenge['nonce'],
            'signature' => $signature,
            'reason' => 'Customer replaced workstation after disk failure',
        ]);

        $first = $this->postJson("/licensing/devices/transfer/{$licenseId}/complete", $payload)
            ->assertOk()
            ->assertJsonPath('signed_lease_issued', false)
            ->assertJsonPath('status', 'device_transfer_recorded_pending_signed_lease')
            ->json();

        $this->assertDatabaseHas('kslp_activations', [
            'id' => $original, 'license_id' => $licenseId,
        ]);
        self::assertNotNull(DB::table('kslp_activations')->where('id', $original)->value('deactivated_at'));
        $this->assertDatabaseHas('kslp_activations', [
            'id' => $first['activation_id'], 'license_id' => $licenseId,
            'deactivated_at' => null,
        ]);
        $this->assertDatabaseHas('kslp_licenses', ['id' => $licenseId, 'sequence' => 2]);
        $this->assertDatabaseHas('kslp_license_events', [
            'license_id' => $licenseId, 'action' => 'transferred',
            'actor_id' => 'customer:'.$user->getKey(),
        ]);

        $retry = $this->postJson("/licensing/devices/transfer/{$licenseId}/complete", $payload)
            ->assertOk()->json();
        self::assertSame($first['activation_id'], $retry['activation_id']);
        $this->assertDatabaseHas('kslp_licenses', ['id' => $licenseId, 'sequence' => 2]);
        self::assertSame(1, DB::table('kslp_license_events')->where('license_id', $licenseId)
            ->where('action', 'transferred')->count());
    }

    public function test_ordinary_activation_retry_key_never_masquerades_as_customer_transfer(): void
    {
        [$user, $licenseId, $original] = $this->activeAccount();
        $this->signedIn($user);
        [$identity, $secret] = $this->identity();
        $originalActivationKey = (string) Str::uuid();
        // Model a legitimate original activation using a UUID idempotency key
        // and the same device key capable of signing an honest challenge.
        DB::table('kslp_activations')->where('id', $original)->update([
            'server_identity' => $identity,
            'idempotency_key' => $originalActivationKey,
        ]);
        $challenge = $this->postJson("/licensing/devices/transfer/{$licenseId}/challenge", [
            'server_identity' => $identity,
        ])->assertOk()->json();
        $signature = rtrim(strtr(base64_encode(sodium_crypto_sign_detached(
            'KSLP-ACTIVATE-v1|'.$licenseId.'|'.$challenge['nonce'], $secret,
        )), '+/', '-_'), '=');
        $payload = $this->withDeviceBindingSignature($licenseId, $secret, [
            'server_identity' => $identity,
            'machine_hash' => str_repeat('a', 64),
            'request_id' => $originalActivationKey,
            'challenge_id' => $challenge['challenge_id'],
            'nonce' => $challenge['nonce'],
            'signature' => $signature,
            'reason' => 'Original activation cannot masquerade as a device transfer',
        ]);

        // Previously returned false-success 200 despite no transferred event.
        // A real transfer retry remains allowed in the positive test above.
        $this->postJson("/licensing/devices/transfer/{$licenseId}/complete", $payload)
            ->assertStatus(409)->assertJsonPath('error', 'KSLP_DEVICE_TRANSFER_DENIED');
        $this->assertDatabaseHas('kslp_activations', [
            'id' => $original, 'license_id' => $licenseId, 'deactivated_at' => null,
        ]);
        $this->assertDatabaseHas('kslp_activation_challenges', [
            'id' => $challenge['challenge_id'], 'used_at' => null,
        ]);
        $this->assertDatabaseHas('kslp_licenses', ['id' => $licenseId, 'sequence' => 1]);
        self::assertSame(0, DB::table('kslp_license_events')
            ->where('license_id', $licenseId)->where('action', 'transferred')->count());
    }

    public function test_forged_activation_signature_is_denied_on_existing_idempotent_transfer(): void
    {
        [$user, $licenseId] = $this->activeAccount();
        $this->signedIn($user);
        [$identity, $secret] = $this->identity();
        $challenge = $this->postJson("/licensing/devices/transfer/{$licenseId}/challenge", [
            'server_identity' => $identity,
        ])->assertOk()->json();
        $activationSignature = rtrim(strtr(base64_encode(sodium_crypto_sign_detached(
            'KSLP-ACTIVATE-v1|'.$licenseId.'|'.$challenge['nonce'], $secret,
        )), '+/', '-_'), '=');
        $payload = $this->withDeviceBindingSignature($licenseId, $secret, [
            'server_identity' => $identity,
            'machine_hash' => str_repeat('b', 64),
            'request_id' => (string) Str::uuid(),
            'challenge_id' => $challenge['challenge_id'],
            'nonce' => $challenge['nonce'],
            'signature' => $activationSignature,
            'reason' => 'Customer replaces retired workstation after support review',
        ]);
        $first = $this->postJson("/licensing/devices/transfer/{$licenseId}/complete", $payload)
            ->assertOk()->json();

        // Third HTTP request stays within the actual 3/minute limit.
        // The valid transfer signature must not mask a forged activation
        // signature merely because the idempotency key already exists.
        $forged = [...$payload, 'signature' => str_repeat('A', 86)];
        $this->postJson("/licensing/devices/transfer/{$licenseId}/complete", $forged)
            ->assertStatus(409)->assertJsonPath('error', 'KSLP_DEVICE_TRANSFER_DENIED');

        $this->assertDatabaseHas('kslp_activations', [
            'id' => $first['activation_id'], 'license_id' => $licenseId,
            'deactivated_at' => null,
        ]);
        $this->assertDatabaseHas('kslp_licenses', ['id' => $licenseId, 'sequence' => 2]);
        self::assertSame(1, DB::table('kslp_license_events')->where('license_id', $licenseId)
            ->where('action', 'transferred')->count());
    }

    public function test_machine_hash_and_request_key_tampering_cannot_reuse_valid_device_proof(): void
    {
        [$user, $licenseId, $original] = $this->activeAccount();
        $this->signedIn($user);
        [$identity, $secret] = $this->identity();
        $challenge = $this->postJson("/licensing/devices/transfer/{$licenseId}/challenge", [
            'server_identity' => $identity,
        ])->assertOk()->json();

        $payload = $this->withDeviceBindingSignature($licenseId, $secret, [
            'server_identity' => $identity,
            'machine_hash' => str_repeat('b', 64),
            'request_id' => (string) Str::uuid(),
            'challenge_id' => $challenge['challenge_id'],
            'nonce' => $challenge['nonce'],
            'signature' => rtrim(strtr(base64_encode(sodium_crypto_sign_detached(
                'KSLP-ACTIVATE-v1|'.$licenseId.'|'.$challenge['nonce'], $secret,
            )), '+/', '-_'), '='),
            'reason' => 'Customer replacement of an authorized workstation',
        ]);

        $otherMachine = [...$payload, 'machine_hash' => str_repeat('c', 64)];
        $this->postJson("/licensing/devices/transfer/{$licenseId}/complete", $otherMachine)
            ->assertStatus(409)->assertJsonPath('error', 'KSLP_DEVICE_TRANSFER_DENIED');

        $otherRequest = [...$payload, 'request_id' => (string) Str::uuid()];
        $this->postJson("/licensing/devices/transfer/{$licenseId}/complete", $otherRequest)
            ->assertStatus(409)->assertJsonPath('error', 'KSLP_DEVICE_TRANSFER_DENIED');

        $this->assertDatabaseHas('kslp_activations', [
            'id' => $original, 'deactivated_at' => null,
        ]);
        $this->assertDatabaseHas('kslp_activation_challenges', [
            'id' => $challenge['challenge_id'], 'used_at' => null,
        ]);
        $this->assertDatabaseHas('kslp_licenses', ['id' => $licenseId, 'sequence' => 1]);
        self::assertSame(0, DB::table('kslp_license_events')
            ->where('license_id', $licenseId)->where('action', 'transferred')->count());
    }

    /**
     * A signature/nonce may have alternative unpadded Base64URL spellings
     * with identical decoded bytes. Native Rust rejects these aliases;
     * PHP must reject them too before deactivating an existing customer seat.
     */
    public function test_noncanonical_protocol_base64url_aliases_cannot_transfer_a_seat(): void
    {
        [$user, $licenseId, $original] = $this->activeAccount();
        $this->signedIn($user);
        [$identity, $secret] = $this->identity();
        $challenge = $this->postJson("/licensing/devices/transfer/{$licenseId}/challenge", [
            'server_identity' => $identity,
        ])->assertOk()->json();
        $activationMessage = 'KSLP-ACTIVATE-v1|'.$licenseId.'|'.$challenge['nonce'];
        $activationSignature = rtrim(strtr(base64_encode(
            sodium_crypto_sign_detached($activationMessage, $secret),
        ), '+/', '-_'), '=');
        $payload = $this->withDeviceBindingSignature($licenseId, $secret, [
            'server_identity' => $identity,
            'machine_hash' => str_repeat('b', 64),
            'request_id' => (string) Str::uuid(),
            'challenge_id' => $challenge['challenge_id'],
            'nonce' => $challenge['nonce'],
            'signature' => $activationSignature,
            'reason' => 'Authorized device migration with signed proof',
        ]);

        foreach (['signature', 'device_signature'] as $field) {
            $alias = $this->noncanonicalAlias($payload[$field]);
            self::assertSame(
                base64_decode(strtr($payload[$field], '-_', '+/'), true),
                base64_decode(strtr($alias, '-_', '+/'), true),
            );
            $bad = [...$payload, $field => $alias];
            $this->postJson("/licensing/devices/transfer/{$licenseId}/complete", $bad)
                ->assertStatus(409)->assertJsonPath('error', 'KSLP_DEVICE_TRANSFER_DENIED');
        }

        $this->assertDatabaseHas('kslp_activations', [
            'id' => $original, 'deactivated_at' => null,
        ]);
        $this->assertDatabaseHas('kslp_activation_challenges', [
            'id' => $challenge['challenge_id'], 'used_at' => null,
        ]);
        $this->assertDatabaseHas('kslp_licenses', ['id' => $licenseId, 'sequence' => 1]);
        self::assertSame(0, DB::table('kslp_license_events')
            ->where('license_id', $licenseId)->where('action', 'transferred')->count());
    }

    public function test_noncanonical_nonce_alias_is_rejected_without_changing_a_device_seat(): void
    {
        [$user, $licenseId, $original] = $this->activeAccount();
        $this->signedIn($user);
        [$identity, $secret] = $this->identity();
        $challenge = $this->postJson("/licensing/devices/transfer/{$licenseId}/challenge", [
            'server_identity' => $identity,
        ])->assertOk()->json();

        $aliasedNonce = $this->noncanonicalAlias($challenge['nonce']);
        self::assertSame(
            base64_decode(strtr($challenge['nonce'], '-_', '+/'), true),
            base64_decode(strtr($aliasedNonce, '-_', '+/'), true),
        );
        // Re-sign BOTH messages with the alias; rejection must be because
        // the native protocol insists on canonical nonce encoding.
        $badNonce = $this->withDeviceBindingSignature($licenseId, $secret, [
            'server_identity' => $identity,
            'machine_hash' => str_repeat('b', 64),
            'request_id' => (string) Str::uuid(),
            'challenge_id' => $challenge['challenge_id'],
            'nonce' => $aliasedNonce,
            'signature' => rtrim(strtr(base64_encode(sodium_crypto_sign_detached(
                'KSLP-ACTIVATE-v1|'.$licenseId.'|'.$aliasedNonce,
                $secret,
            )), '+/', '-_'), '='),
            'reason' => 'Authorized device migration with signed proof',
        ]);
        $this->postJson("/licensing/devices/transfer/{$licenseId}/complete", $badNonce)
            ->assertStatus(409)->assertJsonPath('error', 'KSLP_DEVICE_TRANSFER_DENIED');

        $this->assertDatabaseHas('kslp_activations', [
            'id' => $original, 'deactivated_at' => null,
        ]);
        $this->assertDatabaseHas('kslp_activation_challenges', [
            'id' => $challenge['challenge_id'], 'used_at' => null,
        ]);
        $this->assertDatabaseHas('kslp_licenses', ['id' => $licenseId, 'sequence' => 1]);
        self::assertSame(0, DB::table('kslp_license_events')
            ->where('license_id', $licenseId)->where('action', 'transferred')->count());
    }

    private function noncanonicalAlias(string $encoded): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-_';
        $last = strpos($alphabet, substr($encoded, -1));
        $unusedBitsMask = match (strlen($encoded) % 4) {
            2 => 15,
            3 => 3,
            default => 0,
        };
        if ($last === false || $unusedBitsMask === 0 || ($last & $unusedBitsMask) !== 0) {
            self::fail('Test requires a canonical Base64URL value with unused low bits');
        }

        return substr($encoded, 0, -1).$alphabet[$last + 1];
    }

    public function test_invalid_signature_rolls_back_old_seat_and_unconsumed_challenge(): void
    {
        [$user, $licenseId, $original] = $this->activeAccount();
        $this->signedIn($user);
        [$identity, $secret] = $this->identity();
        [, $wrongSecret] = $this->identity();

        $challenge = $this->postJson("/licensing/devices/transfer/{$licenseId}/challenge", [
            'server_identity' => $identity,
        ])->assertOk()->json();
        $signature = rtrim(strtr(base64_encode(sodium_crypto_sign_detached(
            'KSLP-ACTIVATE-v1|'.$licenseId.'|'.$challenge['nonce'],
            $wrongSecret,
        )), '+/', '-_'), '=');

        $payload = $this->withDeviceBindingSignature($licenseId, $secret, [
            'server_identity' => $identity,
            'machine_hash' => str_repeat('b', 64),
            'request_id' => (string) Str::uuid(),
            'challenge_id' => $challenge['challenge_id'],
            'nonce' => $challenge['nonce'],
            'signature' => $signature,
            'reason' => 'Lost device and customer support approved case',
        ]);
        $this->postJson("/licensing/devices/transfer/{$licenseId}/complete", $payload)
            ->assertStatus(409)->assertJsonPath('error', 'KSLP_DEVICE_TRANSFER_DENIED');

        $this->assertDatabaseHas('kslp_activations', [
            'id' => $original, 'deactivated_at' => null,
        ]);
        $this->assertDatabaseHas('kslp_licenses', ['id' => $licenseId, 'sequence' => 1]);
        $this->assertDatabaseHas('kslp_activation_challenges', [
            'id' => $challenge['challenge_id'], 'used_at' => null,
        ]);
        self::assertSame(0, DB::table('kslp_license_events')
            ->where('license_id', $licenseId)->where('action', 'transferred')->count());
    }

    public function test_recent_activation_and_trial_cannot_reset_their_device(): void
    {
        [$user, $licenseId, $activation] = $this->activeAccount();
        $this->signedIn($user);
        DB::table('kslp_activations')->where('id', $activation)->update(['activated_at' => now()]);

        $this->postJson("/licensing/devices/transfer/{$licenseId}/challenge", [
            'server_identity' => $this->identity()[0],
        ])->assertStatus(409);

        DB::table('kslp_activations')->where('id', $activation)
            ->update(['activated_at' => now()->subDays(2)]);
        DB::table('kslp_licenses')->where('id', $licenseId)->update(['plan' => 'trial']);
        $this->postJson("/licensing/devices/transfer/{$licenseId}/challenge", [
            'server_identity' => $this->identity()[0],
        ])->assertStatus(409);
    }

    public function test_second_transfer_within_cooldown_is_denied_without_new_proof(): void
    {
        [$user, $licenseId] = $this->activeAccount();
        $this->signedIn($user);
        DB::table('kslp_license_events')->insert([
            'license_id' => $licenseId, 'actor_id' => (string) $user->getKey(),
            'action' => 'transferred', 'reason' => 'Previous approved transfer',
            'correlation_id' => (string) Str::uuid(),
            'metadata' => null, 'created_at' => now(),
        ]);
        $this->postJson("/licensing/devices/transfer/{$licenseId}/challenge", [
            'server_identity' => $this->identity()[0],
        ])->assertStatus(409)->assertJsonPath('error', 'KSLP_DEVICE_TRANSFER_DENIED');
    }

    public function test_cross_product_transfer_is_denied_before_any_challenge(): void
    {
        [$user, $licenseId] = $this->activeAccount();
        $this->signedIn($user);
        DB::table('kslp_licenses')->where('id', $licenseId)->update(['product' => 'KMJ_OMNIDESK']);
        $count = DB::table('kslp_activation_challenges')->count();
        $this->postJson("/licensing/devices/transfer/{$licenseId}/challenge", [
            'server_identity' => $this->identity()[0],
        ])->assertStatus(409);
        self::assertSame($count, DB::table('kslp_activation_challenges')->count());
    }

    public function test_password_confirmation_is_required_before_transfer(): void
    {
        [$user, $licenseId] = $this->activeAccount();
        $this->actingAs($user);
        $this->post("/licensing/devices/transfer/{$licenseId}/challenge", [
            'server_identity' => $this->identity()[0],
        ])->assertRedirect(route('password.confirm'));
    }
}
