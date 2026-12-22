<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Services\Licensing\Kslp\KslpKeyRegistry;
use App\Services\Licensing\OmniDesk\OmniDeskActivationProof;
use App\Services\Licensing\OmniDesk\OmniDeskApiAuthorizer;
use App\Services\Licensing\OmniDesk\OmniDeskApiPrincipal;
use App\Services\Licensing\OmniDesk\OmniDeskRenewalChallengeStore;
use App\Services\Licensing\OmniDesk\OmniDeskSigner;
use App\Services\Licensing\OmniDeskDeviceRenewalProof;
use App\Services\Licensing\OmniDeskLicenseContract;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use KMJ\MainPlatform\Catalog\Models\Product;
use KMJ\MainPlatform\Entitlements\Models\Entitlement;
use KMJ\MainPlatform\Entitlements\Models\EntitlementPolicy;
use KMJ\MainPlatform\Organizations\Models\Organization;
use KMJ\MainPlatform\Organizations\Models\OrganizationMembership;
use Tests\TestCase;

final class OmniDeskPrivateApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_desktop_link_is_disabled_by_default_and_does_not_bind_global_api_authorizer(): void
    {
        config(['omnidesk-desktop-link.enabled' => false]);
        $this->postJson('/api/v1/licensing/omnidesk/desktop-link/prepare', [])
            ->assertStatus(503)->assertExactJson(['error' => 'SERVER_UNAVAILABLE']);
        $this->postJson('/api/v1/licensing/omnidesk/desktop-link/redeem', [])
            ->assertStatus(503)->assertExactJson(['error' => 'SERVER_UNAVAILABLE']);
        self::assertFalse($this->app->bound(OmniDeskApiAuthorizer::class));
    }

    public function test_desktop_link_requires_browser_consent_pkce_and_device_proof_then_consumes_once(): void
    {
        [$fixture, $secret, $activation, $key] = $this->protectedIssuerFixture();
        $owner = User::factory()->create();
        OrganizationMembership::query()->create([
            'organization_id' => $fixture['organization_id'],
            'user_id' => $owner->getKey(),
            'role' => 'owner',
        ]);
        DB::table('products')->where('id', $fixture['product_id'])->update(['lifecycle' => 'available']);
        config(['omnidesk-desktop-link.enabled' => true]);
        $this->app->forgetInstance(OmniDeskApiAuthorizer::class);

        $verifier = $this->test_url_base64(random_bytes(32));
        $start = [
            'callback' => 'http://127.0.0.1:41234/callback',
            'state' => $this->test_url_base64(random_bytes(32)),
            'code_challenge' => $this->test_url_base64(hash('sha256', $verifier, true)),
            'code_challenge_method' => 'S256',
            'device_fingerprint' => $activation['device_public_key_fingerprint'],
            'installation_id' => $activation['installation_id'],
            'device_public_key' => $activation['device_public_key'],
        ];
        $browser = '/omnidesk/desktop-link';
        $api = '/api/v1/licensing/omnidesk/desktop-link';
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()]);
        $this->get($browser.'?'.http_build_query(array_replace($start, [
            'callback' => 'http://127.0.0.1.evil.example:41234/callback',
        ])))->assertStatus(422);
        $this->get($browser.'?'.http_build_query($start))->assertOk();
        $this->assertDatabaseCount('omnidesk_desktop_link_grants', 0);
        $pending = session('omnidesk_desktop_link_consent');
        $this->post($browser, ['consent' => $pending['consent']])->assertStatus(303);
        $location = $this->post($browser, ['consent' => $pending['consent']]);
        $location->assertStatus(403);

        // Exercise a fresh consent; previously issued codes cannot be
        // reconstructed from the stored SHA-256 digest.
        $start['state'] = $this->test_url_base64(random_bytes(32));
        $this->get($browser.'?'.http_build_query($start))->assertOk();
        $response = $this->post($browser, ['consent' => session('omnidesk_desktop_link_consent.consent')]);
        $response->assertStatus(303);
        $redirect = (string) $response->headers->get('Location');
        self::assertStringStartsWith($start['callback'].'?', $redirect);
        parse_str((string) parse_url($redirect, PHP_URL_QUERY), $query);
        self::assertSame(['code', 'state'], array_keys($query));
        self::assertSame($start['state'], $query['state']);
        $this->assertDatabaseHas('omnidesk_desktop_link_grants', [
            'code_sha256' => hash('sha256', $query['code']),
            'consumed_at' => null,
        ]);
        $exchange = [
            'code' => $query['code'],
            'code_verifier' => $verifier,
            'device_fingerprint' => $start['device_fingerprint'],
            'installation_id' => $start['installation_id'],
            'device_public_key' => $start['device_public_key'],
        ];

        $this->postJson($api.'/prepare', array_replace($exchange, ['code_verifier' => $this->test_url_base64(random_bytes(32))]))
            ->assertStatus(403);
        $this->postJson($api.'/prepare', array_replace($exchange, ['installation_id' => 'different-device']))
            ->assertStatus(403);
        $this->postJson($api.'/prepare', $exchange)->assertOk()
            ->assertExactJson(['license_or_entitlement_reference' => $fixture['license_id']]);
        $this->postJson($api.'/redeem', $exchange, ['Idempotency-Key' => $key])->assertStatus(422);

        $forged = array_replace($activation, ['device_signature' => $this->test_url_base64(random_bytes(64))]);
        $this->postJson($api.'/redeem', $exchange + ['activation_request' => $forged], ['Idempotency-Key' => $key])
            ->assertStatus(403);
        $this->assertDatabaseCount('kslp_activations', 0);
        $this->assertDatabaseHas('omnidesk_desktop_link_grants', ['code_sha256' => hash('sha256', $query['code']), 'consumed_at' => null]);

        DB::table('products')->where('id', $fixture['product_id'])->update(['licensing_enabled' => false]);
        $this->postJson($api.'/prepare', $exchange)->assertStatus(403);
        DB::table('products')->where('id', $fixture['product_id'])->update(['licensing_enabled' => true]);
        OrganizationMembership::query()->where('user_id', $owner->getKey())->update(['role' => 'member']);
        // The combined browser/API rate budget is exhausted by the earlier
        // negative requests. Verify the throttle and advance the test clock,
        // not the production limit, before checking the revoked membership.
        $this->postJson($api.'/prepare', $exchange)->assertStatus(429);
        $this->travel(61)->seconds();
        $this->postJson($api.'/prepare', $exchange)->assertStatus(403);
        OrganizationMembership::query()->where('user_id', $owner->getKey())->update(['role' => 'owner']);

        $signed = $this->postJson($api.'/redeem', $exchange + ['activation_request' => $activation], ['Idempotency-Key' => $key]);
        $signed->assertOk()->assertJsonStructure(['activation_id', 'signed_entitlement', 'lease_expires_at', 'server_time', 'key_set_version']);
        $claims = $this->decodeProtectedToken($signed->json('signed_entitlement'));
        self::assertSame($fixture['organization_id'], $claims['organization_id']);
        self::assertSame($activation['device_public_key_fingerprint'], $claims['device_public_key_fingerprint']);
        $this->assertDatabaseCount('kslp_activations', 1);
        $this->postJson($api.'/prepare', $exchange)->assertStatus(403);
        $this->postJson($api.'/redeem', $exchange + ['activation_request' => $activation], ['Idempotency-Key' => $key])->assertStatus(403);
        $this->assertDatabaseCount('kslp_activations', 1);
    }

    public function test_private_status_fails_closed_when_authorizer_is_not_bound(): void
    {
        $fixture = $this->fixture();
        $this->app->forgetInstance(OmniDeskApiAuthorizer::class);

        $response = $this->getJson(
            '/api/v1/licensing/omnidesk/activations/'.$fixture['activation_id'].'/status',
        );

        $response
            ->assertStatus(503)
            ->assertExactJson(['error' => 'SERVER_UNAVAILABLE'])
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_authorized_tenant_can_read_its_activation_status(): void
    {
        $fixture = $this->fixture();
        $this->bindPrincipal($fixture['organization_id']);

        $response = $this->getJson(
            '/api/v1/licensing/omnidesk/activations/'.$fixture['activation_id'].'/status',
        );

        $response
            ->assertOk()
            ->assertJsonPath('activation_id', $fixture['activation_id'])
            ->assertJsonPath('state', 'ACTIVE')
            ->assertJsonPath('current_sequence', 1)
            ->assertJsonPath('reason_codes', [])
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_future_dated_license_never_reports_active_status(): void
    {
        $fixture = $this->fixture();
        DB::table('kslp_licenses')
            ->where('id', $fixture['license_id'])
            ->update(['starts_at' => now()->addDay()]);
        $this->bindPrincipal($fixture['organization_id']);

        $this->getJson(
            '/api/v1/licensing/omnidesk/activations/'.$fixture['activation_id'].'/status',
        )
            ->assertOk()
            ->assertJsonPath('state', 'RESTRICTED')
            ->assertJsonPath('reason_codes.0', 'LICENSE_NOT_YET_ACTIVE')
            ->assertJsonPath('current_sequence', 1);
    }

    public function test_paused_license_cannot_report_active_status(): void
    {
        $fixture = $this->fixture();
        DB::table('kslp_licenses')
            ->where('id', $fixture['license_id'])
            ->update(['status' => 'suspended']);
        $this->bindPrincipal($fixture['organization_id']);

        $this->getJson(
            '/api/v1/licensing/omnidesk/activations/'.$fixture['activation_id'].'/status',
        )
            ->assertOk()
            ->assertJsonPath('state', 'RESTRICTED')
            ->assertJsonPath('reason_codes.0', 'LICENSE_INACTIVE');
    }

    public function test_binding_without_issued_signed_lease_is_restricted(): void
    {
        $fixture = $this->fixture();
        DB::table('omnidesk_activation_bindings')
            ->where('activation_id', $fixture['activation_id'])
            ->update([
                'current_jti' => null,
                'current_sequence' => 0,
            ]);
        $this->bindPrincipal($fixture['organization_id']);

        $this->getJson(
            '/api/v1/licensing/omnidesk/activations/'.$fixture['activation_id'].'/status',
        )
            ->assertOk()
            ->assertJsonPath('state', 'RESTRICTED')
            ->assertJsonPath('reason_codes.0', 'LEASE_NOT_ISSUED')
            ->assertJsonPath('current_sequence', 0);
    }

    public function test_future_entitlement_never_reports_active_license_status(): void
    {
        $fixture = $this->fixture();
        DB::table('entitlements')
            ->where('id', $fixture['entitlement_id'])
            ->update(['starts_at' => now()->addHour()]);
        $this->bindPrincipal($fixture['organization_id']);

        $this->getJson(
            '/api/v1/licensing/omnidesk/activations/'.$fixture['activation_id'].'/status',
        )
            ->assertOk()
            ->assertJsonPath('state', 'RESTRICTED')
            ->assertJsonPath('reason_codes.0', 'ENTITLEMENT_NOT_YET_ACTIVE')
            ->assertJsonPath('current_sequence', 1);
    }

    public function test_retargeted_entitlement_capability_is_not_valid_for_omnidesk(): void
    {
        $fixture = $this->fixture();
        DB::table('entitlements')
            ->where('id', $fixture['entitlement_id'])
            ->update(['capability' => 'unrelated.capability']);
        $this->bindPrincipal($fixture['organization_id']);

        $this->getJson(
            '/api/v1/licensing/omnidesk/activations/'.$fixture['activation_id'].'/status',
        )
            ->assertOk()
            ->assertJsonPath('state', 'RESTRICTED')
            ->assertJsonPath('reason_codes.0', 'ENTITLEMENT_INACTIVE');
    }

    public function test_cross_tenant_activation_lookup_does_not_disclose_binding(): void
    {
        $fixture = $this->fixture();
        $other = Organization::query()->create(['name' => 'Other tenant']);
        $this->bindPrincipal((string) $other->getKey());

        $response = $this->getJson(
            '/api/v1/licensing/omnidesk/activations/'.$fixture['activation_id'].'/status',
        );

        $response
            ->assertStatus(404)
            ->assertExactJson(['error' => 'ACTIVATION_REVOKED'])
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_current_entitlements_are_scoped_to_tenant_product_and_capability(): void
    {
        $fixture = $this->fixture();
        $other = Organization::query()->create(['name' => 'Other tenant']);
        Entitlement::query()->create([
            'organization_id' => $other->getKey(),
            'product_id' => $fixture['product_id'],
            'policy_id' => $fixture['policy_id'],
            'capability' => OmniDeskLicenseContract::CAPABILITY,
            'status' => 'active',
            'idempotency_key' => 'other-entitlement-'.Str::uuid(),
            'starts_at' => now()->subMinute(),
            'ends_at' => now()->addDay(),
        ]);
        Entitlement::query()->create([
            'organization_id' => $fixture['organization_id'],
            'product_id' => $fixture['product_id'],
            'policy_id' => $fixture['policy_id'],
            'capability' => 'unrelated.capability',
            'status' => 'active',
            'idempotency_key' => 'wrong-capability-'.Str::uuid(),
            'starts_at' => now()->subMinute(),
            'ends_at' => now()->addDay(),
        ]);
        $this->bindPrincipal($fixture['organization_id']);

        $response = $this->getJson('/api/v1/licensing/omnidesk/entitlements/current');

        $response
            ->assertOk()
            ->assertJsonPath('product_id', OmniDeskLicenseContract::PRODUCT_ID)
            ->assertJsonPath('product_slug', OmniDeskLicenseContract::PRODUCT_SLUG)
            ->assertJsonCount(1, 'entitlements')
            ->assertJsonPath('entitlements.0.entitlement_id', $fixture['entitlement_id'])
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_non_manager_cannot_deactivate_activation(): void
    {
        $fixture = $this->fixture();
        $this->bindPrincipal($fixture['organization_id'], false);

        $response = $this->postJson(
            '/api/v1/licensing/omnidesk/activations/'.$fixture['activation_id'].'/deactivate',
            ['reason' => 'user requested device removal'],
        );

        $response
            ->assertStatus(403)
            ->assertExactJson(['error' => 'FORBIDDEN'])
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertDatabaseHas('kslp_activations', [
            'id' => $fixture['activation_id'],
            'deactivated_at' => null,
        ]);
    }

    public function test_manager_deactivation_is_audited_and_idempotent(): void
    {
        $fixture = $this->fixture();
        $this->bindPrincipal($fixture['organization_id'], true);

        $url = '/api/v1/licensing/omnidesk/activations/'
            .$fixture['activation_id'].'/deactivate';

        $first = $this->postJson($url, ['reason' => 'replace retired workstation']);
        $first
            ->assertOk()
            ->assertJsonPath('activation_id', $fixture['activation_id'])
            ->assertJsonPath('state', 'REVOKED')
            ->assertJsonFragment(['ACTIVATION_REVOKED'])
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->assertDatabaseMissing('kslp_activations', [
            'id' => $fixture['activation_id'],
            'deactivated_at' => null,
        ]);
        $this->assertDatabaseHas('kslp_license_events', [
            'license_id' => $fixture['license_id'],
            'actor_id' => 'test-user',
            'action' => 'omnidesk_activation_deactivated',
            'reason' => 'replace retired workstation',
        ]);

        $second = $this->postJson($url, ['reason' => 'repeat same request']);
        $second
            ->assertOk()
            ->assertJsonPath('state', 'REVOKED');

        self::assertSame(
            1,
            DB::table('kslp_license_events')
                ->where('license_id', $fixture['license_id'])
                ->where('action', 'omnidesk_activation_deactivated')
                ->count(),
        );
    }

    public function test_deactivation_rechecks_license_tenant_after_preview_without_mutation(): void
    {
        $fixture = $this->fixture();
        $other = Organization::query()->create(['name' => 'Reassigned license tenant']);
        DB::table('kslp_licenses')
            ->where('id', $fixture['license_id'])
            ->update(['customer_id' => $other->getKey()]);
        $this->bindPrincipal($fixture['organization_id'], true);

        $this->postJson(
            '/api/v1/licensing/omnidesk/activations/'.$fixture['activation_id'].'/deactivate',
            ['reason' => 'refuse stale tenant ownership'],
        )
            ->assertStatus(404)
            ->assertExactJson(['error' => 'ACTIVATION_REVOKED']);

        $this->assertDatabaseHas('kslp_activations', [
            'id' => $fixture['activation_id'],
            'deactivated_at' => null,
        ]);
    }

    public function test_invalid_deactivation_reason_maps_to_deterministic_invalid_request(): void
    {
        $fixture = $this->fixture();
        $this->bindPrincipal($fixture['organization_id'], true);

        $response = $this->postJson(
            '/api/v1/licensing/omnidesk/activations/'.$fixture['activation_id'].'/deactivate',
            ['reason' => 'x'],
        );

        $response
            ->assertStatus(422)
            ->assertExactJson(['error' => 'INVALID_REQUEST'])
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_challenge_route_fails_closed_without_authorizer(): void
    {
        $fixture = $this->fixture();
        $this->app->forgetInstance(OmniDeskApiAuthorizer::class);

        $response = $this->postJson(
            '/api/v1/licensing/omnidesk/activations/'.$fixture['activation_id'].'/renewal-challenge',
            [],
        );

        $response
            ->assertStatus(503)
            ->assertExactJson(['error' => 'SERVER_UNAVAILABLE'])
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertDatabaseCount('omnidesk_renewal_challenges', 0);
    }

    public function test_renewal_challenge_endpoint_requires_manager_scope(): void
    {
        $fixture = $this->fixture();
        $this->bindPrincipal($fixture['organization_id'], false);

        $response = $this->postJson(
            '/api/v1/licensing/omnidesk/activations/'.$fixture['activation_id'].'/renewal-challenge',
            [],
        );

        $response->assertStatus(403)->assertExactJson(['error' => 'FORBIDDEN']);
        $this->assertDatabaseCount('omnidesk_renewal_challenges', 0);
    }

    public function test_renewal_challenge_route_issues_single_tenant_bound_non_cacheable_response(): void
    {
        $fixture = $this->fixture();
        $this->bindPrincipal($fixture['organization_id'], true);
        $endpoint = '/api/v1/licensing/omnidesk/activations/'
            .$fixture['activation_id'].'/renewal-challenge';

        $first = $this->postJson($endpoint, [])
            ->assertOk()
            ->assertJsonPath('activation_id', $fixture['activation_id'])
            ->assertJsonPath('proof_scheme', 'KMJ-OMNIDESK-RENEW-v1')
            ->assertJsonPath('expires_in', 300)
            ->assertHeader('Cache-Control', 'no-store, private')
            ->json();

        self::assertSame(43, strlen($first['server_challenge']));
        $this->assertDatabaseHas('omnidesk_renewal_challenges', [
            'activation_id' => $fixture['activation_id'],
            'challenge_sha256' => hash('sha256', $first['server_challenge']),
            'consumed_at' => null,
        ]);

        $next = $this->postJson($endpoint, [])->assertOk()->json();
        self::assertNotSame($first['server_challenge'], $next['server_challenge']);
        $this->assertDatabaseCount('omnidesk_renewal_challenges', 1);
        $this->assertDatabaseMissing('omnidesk_renewal_challenges', [
            'activation_id' => $fixture['activation_id'],
            'challenge_sha256' => hash('sha256', $first['server_challenge']),
        ]);
    }

    public function test_cross_tenant_challenge_route_does_not_expose_binding(): void
    {
        $fixture = $this->fixture();
        $other = Organization::query()->create(['name' => 'Other challenge tenant']);
        $this->bindPrincipal((string) $other->getKey(), true);

        $this->postJson(
            '/api/v1/licensing/omnidesk/activations/'.$fixture['activation_id'].'/renewal-challenge',
            [],
        )->assertStatus(404)->assertExactJson(['error' => 'ACTIVATION_REVOKED']);

        $this->assertDatabaseCount('omnidesk_renewal_challenges', 0);
    }

    public function test_invalid_renewal_challenge_body_and_revocation_fail_closed(): void
    {
        $fixture = $this->fixture();
        $this->bindPrincipal($fixture['organization_id'], true);
        $endpoint = '/api/v1/licensing/omnidesk/activations/'
            .$fixture['activation_id'].'/renewal-challenge';

        $this->postJson($endpoint, ['device_public_key' => 'client-supplied'])
            ->assertStatus(422)
            ->assertExactJson(['error' => 'INVALID_REQUEST']);
        $this->assertDatabaseCount('omnidesk_renewal_challenges', 0);

        DB::table('kslp_licenses')->where('id', $fixture['license_id'])
            ->update(['status' => 'revoked', 'revoked_at' => now()]);

        $this->postJson($endpoint, [])
            ->assertStatus(404)
            ->assertExactJson(['error' => 'ACTIVATION_REVOKED']);
        $this->assertDatabaseCount('omnidesk_renewal_challenges', 0);
    }

    public function test_renewal_server_challenge_is_hashed_and_consumed_only_once_with_device_signature(): void
    {
        [$f, $secret] = $this->renewalFixture();
        $store = app(OmniDeskRenewalChallengeStore::class);
        $issued = $store->issue($f['activation_id'], $f['organization_id']);

        self::assertSame(300, $issued['expires_in']);
        self::assertSame(43, strlen($issued['server_challenge']));
        $this->assertDatabaseHas('omnidesk_renewal_challenges', [
            'activation_id' => $f['activation_id'],
            'challenge_sha256' => hash('sha256', $issued['server_challenge']),
            'consumed_at' => null,
        ]);

        $proof = $this->signedRenewalRequest($f, $secret, $issued['server_challenge']);
        $store->verifyAndConsume($proof, $f['organization_id']);
        $used = DB::table('omnidesk_renewal_challenges')
            ->where('activation_id', $f['activation_id'])->first();
        self::assertNotNull($used->consumed_at);

        try {
            $store->verifyAndConsume($proof, $f['organization_id']);
            self::fail('A one-time renewal challenge cannot be consumed twice.');
        } catch (DomainException $e) {
            self::assertSame('OMNIDESK_REPLAY_DETECTED', $e->getMessage());
        }
    }

    public function test_renewal_challenge_cannot_be_claimed_by_another_tenant(): void
    {
        [$f, $secret] = $this->renewalFixture();
        $store = app(OmniDeskRenewalChallengeStore::class);
        $other = Organization::query()->create(['name' => 'Renewal attacker tenant']);
        $otherId = (string) $other->getKey();

        try {
            $store->issue($f['activation_id'], $otherId);
            self::fail('Foreign tenant issued challenge.');
        } catch (DomainException $e) {
            self::assertSame('OMNIDESK_RENEWAL_CHALLENGE_DENIED', $e->getMessage());
        }

        $issued = $store->issue($f['activation_id'], $f['organization_id']);
        try {
            $store->verifyAndConsume(
                $this->signedRenewalRequest($f, $secret, $issued['server_challenge']),
                $otherId,
            );
            self::fail('Foreign tenant consumed challenge.');
        } catch (DomainException $e) {
            self::assertSame('OMNIDESK_RENEWAL_CHALLENGE_DENIED', $e->getMessage());
        }

        $this->assertDatabaseHas('omnidesk_renewal_challenges', [
            'activation_id' => $f['activation_id'],
            'consumed_at' => null,
        ]);
    }

    public function test_invalid_signature_does_not_consume_renewal_challenge(): void
    {
        [$f, $secret] = $this->renewalFixture();
        $store = app(OmniDeskRenewalChallengeStore::class);
        $issued = $store->issue($f['activation_id'], $f['organization_id']);
        $proof = $this->signedRenewalRequest($f, $secret, $issued['server_challenge']);
        $proof['client_nonce'] = 'nonce-wrong-0123456789abcdef';

        try {
            $store->verifyAndConsume($proof, $f['organization_id']);
            self::fail('Tampered signed request was accepted.');
        } catch (DomainException $e) {
            self::assertSame('FORBIDDEN', $e->getMessage());
        }

        $this->assertDatabaseHas('omnidesk_renewal_challenges', [
            'activation_id' => $f['activation_id'],
            'consumed_at' => null,
        ]);
    }

    public function test_renewal_challenge_denies_unissued_lease_cursor_without_a_challenge(): void
    {
        $f = $this->fixture();
        DB::table('omnidesk_activation_bindings')
            ->where('activation_id', $f['activation_id'])
            ->update(['current_jti' => null, 'current_sequence' => 0]);
        $store = app(OmniDeskRenewalChallengeStore::class);

        try {
            $store->issue($f['activation_id'], $f['organization_id']);
            self::fail('Unissued lease cannot receive a renewal challenge.');
        } catch (DomainException $e) {
            self::assertSame('OMNIDESK_RENEWAL_CHALLENGE_DENIED', $e->getMessage());
        }

        $this->assertDatabaseCount('omnidesk_renewal_challenges', 0);
    }

    public function test_renewal_challenge_denies_reassigned_license_before_consuming_device_proof(): void
    {
        [$f, $secret] = $this->renewalFixture();
        $store = app(OmniDeskRenewalChallengeStore::class);
        $issued = $store->issue($f['activation_id'], $f['organization_id']);
        $proof = $this->signedRenewalRequest($f, $secret, $issued['server_challenge']);

        $other = Organization::query()->create(['name' => 'Reassigned license tenant']);
        DB::table('kslp_licenses')->where('id', $f['license_id'])
            ->update(['customer_id' => $other->getKey()]);

        try {
            $store->verifyAndConsume($proof, $f['organization_id']);
            self::fail('A re-parented license must not consume device proof.');
        } catch (DomainException $e) {
            self::assertSame('OMNIDESK_RENEWAL_CHALLENGE_DENIED', $e->getMessage());
        }

        $this->assertDatabaseHas('omnidesk_renewal_challenges', [
            'activation_id' => $f['activation_id'],
            'consumed_at' => null,
        ]);
    }

    public function test_renewal_challenge_denies_changed_entitlement_and_deactivation(): void
    {
        [$f, $secret] = $this->renewalFixture();
        $store = app(OmniDeskRenewalChallengeStore::class);
        $issued = $store->issue($f['activation_id'], $f['organization_id']);
        $proof = $this->signedRenewalRequest($f, $secret, $issued['server_challenge']);

        DB::table('entitlements')->where('id', $f['entitlement_id'])
            ->update(['capability' => 'unrelated.capability']);
        try {
            $store->verifyAndConsume($proof, $f['organization_id']);
            self::fail('Retargeted entitlement must not renew OmniDesk.');
        } catch (DomainException $e) {
            self::assertSame('OMNIDESK_RENEWAL_CHALLENGE_DENIED', $e->getMessage());
        }
        $this->assertDatabaseHas('omnidesk_renewal_challenges', [
            'activation_id' => $f['activation_id'],
            'consumed_at' => null,
        ]);

        DB::table('entitlements')->where('id', $f['entitlement_id'])
            ->update(['capability' => OmniDeskLicenseContract::CAPABILITY]);
        DB::table('kslp_activations')->where('id', $f['activation_id'])
            ->update(['deactivated_at' => now()]);
        try {
            $store->verifyAndConsume($proof, $f['organization_id']);
            self::fail('A deactivated device must not renew OmniDesk.');
        } catch (DomainException $e) {
            self::assertSame('OMNIDESK_RENEWAL_CHALLENGE_DENIED', $e->getMessage());
        }
        $this->assertDatabaseHas('omnidesk_renewal_challenges', [
            'activation_id' => $f['activation_id'],
            'consumed_at' => null,
        ]);
    }

    public function test_expired_server_challenge_and_stale_cursor_fail_closed(): void
    {
        [$f, $secret] = $this->renewalFixture();
        $store = app(OmniDeskRenewalChallengeStore::class);
        $issued = $store->issue($f['activation_id'], $f['organization_id']);
        $proof = $this->signedRenewalRequest($f, $secret, $issued['server_challenge']);

        $stale = $proof;
        $stale['current_sequence'] = 2;
        try {
            $store->verifyAndConsume($stale, $f['organization_id']);
            self::fail('Stale lease cursor accepted.');
        } catch (DomainException $e) {
            self::assertSame('OMNIDESK_REPLAY_DETECTED', $e->getMessage());
        }

        DB::table('omnidesk_renewal_challenges')
            ->where('activation_id', $f['activation_id'])
            ->update(['expires_at' => now()->subSecond()]);
        try {
            $store->verifyAndConsume($proof, $f['organization_id']);
            self::fail('Expired renewal challenge accepted.');
        } catch (DomainException $e) {
            self::assertSame('OMNIDESK_RENEWAL_CHALLENGE_EXPIRED', $e->getMessage());
        }
    }

    public function test_issuing_new_challenge_invalidates_old_one_and_revocation_blocks_new_issue(): void
    {
        [$f, $secret] = $this->renewalFixture();
        $store = app(OmniDeskRenewalChallengeStore::class);
        $old = $store->issue($f['activation_id'], $f['organization_id']);
        $fresh = $store->issue($f['activation_id'], $f['organization_id']);
        self::assertNotSame($old['server_challenge'], $fresh['server_challenge']);
        $this->assertDatabaseCount('omnidesk_renewal_challenges', 1);

        try {
            $store->verifyAndConsume(
                $this->signedRenewalRequest($f, $secret, $old['server_challenge']),
                $f['organization_id'],
            );
            self::fail('Prior server challenge was not rotated away.');
        } catch (DomainException $e) {
            self::assertSame('OMNIDESK_REPLAY_DETECTED', $e->getMessage());
        }

        DB::table('kslp_licenses')->where('id', $f['license_id'])
            ->update(['status' => 'revoked', 'revoked_at' => now()]);
        try {
            $store->issue($f['activation_id'], $f['organization_id']);
            self::fail('Revoked license issued renewal challenge.');
        } catch (DomainException $e) {
            self::assertSame('OMNIDESK_RENEWAL_CHALLENGE_DENIED', $e->getMessage());
        }
    }

    public function test_protected_signed_activation_and_one_time_renewal_are_atomic(): void
    {
        [$f, $deviceSecret, $body, $idempotency] = $this->protectedIssuerFixture();
        $this->bindPrincipal($f['organization_id'], true);

        $activation = $this->postJson(
            '/api/v1/licensing/omnidesk/activations',
            $body,
            ['Idempotency-Key' => $idempotency],
        )->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->json();

        $activationId = $activation['activation_id'];
        $firstClaims = $this->decodeProtectedToken($activation['signed_entitlement']);
        self::assertSame(1, $firstClaims['sequence']);
        self::assertSame($activationId, $firstClaims['activation_id']);
        self::assertSame($f['license_id'], $firstClaims['license_id']);
        self::assertSame($f['entitlement_id'], $firstClaims['entitlement_id']);
        self::assertSame($f['organization_id'], $firstClaims['organization_id']);
        self::assertSame(['remote.interactive'], $firstClaims['capabilities']);
        self::assertSame(0, $firstClaims['limits']['unattended_devices']);
        self::assertSame('direct_only', $firstClaims['limits']['relay_policy']);
        self::assertGreaterThan(time(), $activation['lease_expires_at']);
        $this->assertDatabaseHas('omnidesk_activation_bindings', [
            'activation_id' => $activationId,
            'organization_id' => $f['organization_id'],
            'current_sequence' => 1,
            'current_jti' => $firstClaims['jti'],
        ]);

        $challenge = $this->postJson(
            '/api/v1/licensing/omnidesk/activations/'.$activationId.'/renewal-challenge',
            [],
        )->assertOk()->json();
        $proof = [
            'activation_id' => $activationId,
            'current_jti' => $firstClaims['jti'],
            'current_sequence' => 1,
            'server_challenge' => $challenge['server_challenge'],
            'client_nonce' => 'nonce-protected-renew-0123456789',
            'client_version' => '0.0.1',
            'proof_scheme' => 'KMJ-OMNIDESK-RENEW-v1',
            'device_signature' => 'unsigned',
        ];
        $message = app(OmniDeskDeviceRenewalProof::class)->canonicalMessage($proof);
        $proof['device_signature'] = $this->test_url_base64(
            sodium_crypto_sign_detached($message, $deviceSecret),
        );
        $renewal = $this->postJson(
            '/api/v1/licensing/omnidesk/leases/renew',
            $proof,
        )->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json();

        $renewedClaims = $this->decodeProtectedToken($renewal['signed_entitlement']);
        self::assertSame(2, $renewedClaims['sequence']);
        self::assertNotSame($firstClaims['jti'], $renewedClaims['jti']);
        self::assertSame($activationId, $renewedClaims['activation_id']);
        self::assertLessThanOrEqual($renewal['lease_expires_at'], $renewal['next_renewal_at']);
        $this->assertDatabaseHas('omnidesk_activation_bindings', [
            'activation_id' => $activationId,
            'current_sequence' => 2,
            'current_jti' => $renewedClaims['jti'],
        ]);

        $this->postJson('/api/v1/licensing/omnidesk/leases/renew', $proof)
            ->assertStatus(409)
            ->assertJsonPath('error', 'REPLAY_DETECTED');
        $this->assertDatabaseHas('kslp_license_events', [
            'license_id' => $f['license_id'],
            'action' => 'omnidesk_signed_renewal',
            'actor_id' => 'test-user',
        ]);

        // An activation replay must not mint a fresh signature or cursor.
        $this->postJson(
            '/api/v1/licensing/omnidesk/activations',
            $body,
            ['Idempotency-Key' => $idempotency],
        )->assertStatus(409)->assertJsonPath('error', 'ACTIVATION_CONFLICT');
        $this->assertDatabaseCount('kslp_activations', 1);
    }

    public function test_owner_authorized_device_transfer_revokes_first_lease_before_new_signature(): void
    {
        [$fixture, $firstSecret, $firstBody, $firstIdempotency] = $this->protectedIssuerFixture();
        unset($firstSecret);
        $this->bindPrincipal($fixture['organization_id'], true);

        $first = $this->postJson(
            '/api/v1/licensing/omnidesk/activations',
            $firstBody,
            ['Idempotency-Key' => $firstIdempotency],
        )->assertOk()->json();
        $firstId = $first['activation_id'];

        // A second device must not silently consume a second seat.
        $secondPair = sodium_crypto_sign_seed_keypair(
            hash('sha256', 'omnidesk-protected-transfer-device-test-only', true),
        );
        $secondPublic = sodium_crypto_sign_publickey($secondPair);
        $secondBody = $firstBody;
        $secondBody['device_public_key'] = $this->test_url_base64($secondPublic);
        $secondBody['device_public_key_fingerprint'] = 'sha256:'.hash('sha256', $secondPublic);
        $secondBody['installation_id'] = 'install-protected-transfer-second-device';
        $secondBody['client_nonce'] = 'nonce-protected-transfer-second-0123456789';
        $secondIdempotency = 'omnidesk-transfer-'.Str::random(32);
        $message = app(OmniDeskActivationProof::class)->canonicalMessage(
            $secondBody,
            $secondIdempotency,
        );
        $secondBody['device_signature'] = $this->test_url_base64(
            sodium_crypto_sign_detached($message, sodium_crypto_sign_secretkey($secondPair)),
        );

        $this->postJson(
            '/api/v1/licensing/omnidesk/activations',
            $secondBody,
            ['Idempotency-Key' => $secondIdempotency],
        )->assertStatus(409)->assertJsonPath('error', 'ACTIVATION_CONFLICT');
        $this->assertDatabaseCount('kslp_activations', 1);
        $this->assertDatabaseCount('omnidesk_activation_bindings', 1);

        // Only a managing tenant may release the old seat.
        $this->bindPrincipal($fixture['organization_id'], false);
        $this->postJson(
            '/api/v1/licensing/omnidesk/activations/'.$firstId.'/deactivate',
            ['reason' => 'customer-approved device replacement'],
        )->assertStatus(403);
        $this->assertDatabaseHas('kslp_activations', [
            'id' => $firstId,
            'deactivated_at' => null,
        ]);

        $this->bindPrincipal($fixture['organization_id'], true);
        $this->postJson(
            '/api/v1/licensing/omnidesk/activations/'.$firstId.'/deactivate',
            ['reason' => 'customer-approved device replacement'],
        )->assertOk()->assertJsonPath('state', 'REVOKED');

        $second = $this->postJson(
            '/api/v1/licensing/omnidesk/activations',
            $secondBody,
            ['Idempotency-Key' => $secondIdempotency],
        )->assertOk()->json();
        self::assertNotSame($firstId, $second['activation_id']);
        $claims = $this->decodeProtectedToken($second['signed_entitlement']);
        self::assertSame($fixture['license_id'], $claims['license_id']);
        self::assertSame($second['activation_id'], $claims['activation_id']);
        self::assertSame($secondBody['device_public_key_fingerprint'], $claims['device_public_key_fingerprint']);
        self::assertSame(1, $claims['sequence']);

        $this->assertDatabaseHas('kslp_activations', [
            'id' => $firstId,
            'license_id' => $fixture['license_id'],
        ]);
        $this->assertDatabaseHas('omnidesk_activation_bindings', [
            'activation_id' => $second['activation_id'],
            'current_sequence' => 1,
            'device_public_key_fingerprint' => $secondBody['device_public_key_fingerprint'],
        ]);
        self::assertSame(1, DB::table('kslp_activations')
            ->where('license_id', $fixture['license_id'])
            ->whereNull('deactivated_at')
            ->count());
        $this->getJson(
            '/api/v1/licensing/omnidesk/activations/'.$firstId.'/status',
        )->assertOk()->assertJsonPath('state', 'REVOKED');
        $this->postJson(
            '/api/v1/licensing/omnidesk/activations/'.$firstId.'/renewal-challenge',
            [],
        )->assertStatus(404)->assertJsonPath('error', 'ACTIVATION_REVOKED');
    }

    public function test_unscoped_generic_signing_key_cannot_issue_omnidesk_lease(): void
    {
        [$fixture, $secret, $body, $idempotency] = $this->protectedIssuerFixture();
        unset($secret);
        $this->bindPrincipal($fixture['organization_id'], true);

        // A generic or CloudOS issuer must never become an OmniDesk issuer.
        DB::table('kslp_signing_keys')
            ->where('kid', 'omnidesk-protected-test-01')
            ->update(['product_id' => null]);

        $this->postJson(
            '/api/v1/licensing/omnidesk/activations',
            $body,
            ['Idempotency-Key' => $idempotency],
        )->assertStatus(503)->assertJsonPath('error', 'ISSUANCE_NOT_CONFIGURED');

        $this->assertDatabaseCount('kslp_activations', 0);
        $this->assertDatabaseCount('omnidesk_activation_bindings', 0);
        $this->assertDatabaseCount('kslp_license_events', 0);
    }

    public function test_protected_lease_expiration_is_bounded_by_published_key_validity(): void
    {
        [$fixture, $deviceSecret, $body, $idempotency] = $this->protectedIssuerFixture();
        unset($deviceSecret);
        $this->bindPrincipal($fixture['organization_id'], true);

        $keyExpiresAt = now()->addMinutes(30);
        DB::table('kslp_signing_keys')
            ->where('kid', 'omnidesk-protected-test-01')
            ->update(['not_after' => $keyExpiresAt]);

        $activation = $this->postJson(
            '/api/v1/licensing/omnidesk/activations',
            $body,
            ['Idempotency-Key' => $idempotency],
        )->assertOk()->json();

        $claims = $this->decodeProtectedToken($activation['signed_entitlement']);
        self::assertLessThanOrEqual($keyExpiresAt->getTimestamp(), $claims['exp']);
        self::assertLessThanOrEqual($keyExpiresAt->getTimestamp(), $claims['lease_expires_at']);
        self::assertSame($claims['lease_expires_at'], $activation['lease_expires_at']);
        self::assertGreaterThan(time(), $activation['lease_expires_at']);
    }

    public function test_near_expired_signing_key_does_not_commit_an_unverifiable_lease(): void
    {
        [$fixture, $deviceSecret, $body, $idempotency] = $this->protectedIssuerFixture();
        unset($deviceSecret);
        $this->bindPrincipal($fixture['organization_id'], true);

        DB::table('kslp_signing_keys')
            ->where('kid', 'omnidesk-protected-test-01')
            ->update(['not_after' => now()->addSeconds(90)]);

        $this->postJson(
            '/api/v1/licensing/omnidesk/activations',
            $body,
            ['Idempotency-Key' => $idempotency],
        )->assertStatus(503)->assertJsonPath('error', 'ISSUANCE_NOT_CONFIGURED');

        $this->assertDatabaseCount('kslp_activations', 0);
        $this->assertDatabaseCount('omnidesk_activation_bindings', 0);
        $this->assertDatabaseCount('kslp_license_events', 0);
    }

    public function test_revoked_protected_signing_key_cannot_issue_or_bind_a_lease(): void
    {
        [$fixture, $deviceSecret, $body, $idempotency] = $this->protectedIssuerFixture();
        unset($deviceSecret);
        $this->bindPrincipal($fixture['organization_id'], true);

        DB::table('kslp_signing_keys')
            ->where('kid', 'omnidesk-protected-test-01')
            ->update(['status' => 'revoked', 'revoked_at' => now()]);

        $this->postJson(
            '/api/v1/licensing/omnidesk/activations',
            $body,
            ['Idempotency-Key' => $idempotency],
        )->assertStatus(503)->assertJsonPath('error', 'ISSUANCE_NOT_CONFIGURED');

        $this->assertDatabaseCount('kslp_activations', 0);
        $this->assertDatabaseCount('omnidesk_activation_bindings', 0);
        $this->assertDatabaseCount('kslp_license_events', 0);
    }

    public function test_retiring_key_may_verify_but_must_not_sign_new_omnidesk_lease(): void
    {
        [$fixture, $deviceSecret, $body, $idempotency] = $this->protectedIssuerFixture();
        unset($deviceSecret);
        $this->bindPrincipal($fixture['organization_id'], true);

        DB::table('kslp_signing_keys')
            ->where('kid', 'omnidesk-protected-test-01')
            ->update(['status' => 'retiring']);

        $this->postJson(
            '/api/v1/licensing/omnidesk/activations',
            $body,
            ['Idempotency-Key' => $idempotency],
        )->assertStatus(503)->assertJsonPath('error', 'ISSUANCE_NOT_CONFIGURED');

        $this->assertDatabaseCount('kslp_activations', 0);
        $this->assertDatabaseCount('omnidesk_activation_bindings', 0);
        $this->assertDatabaseCount('kslp_license_events', 0);
    }

    public function test_expired_omnidesk_signing_key_cannot_issue_lease(): void
    {
        [$fixture, $secret, $body, $idempotency] = $this->protectedIssuerFixture();
        unset($secret);
        $this->bindPrincipal($fixture['organization_id'], true);

        DB::table('kslp_signing_keys')
            ->where('kid', 'omnidesk-protected-test-01')
            ->update(['not_after' => now()->subMinute()]);

        $this->postJson(
            '/api/v1/licensing/omnidesk/activations',
            $body,
            ['Idempotency-Key' => $idempotency],
        )->assertStatus(503)->assertJsonPath('error', 'ISSUANCE_NOT_CONFIGURED');

        $this->assertDatabaseCount('kslp_activations', 0);
        $this->assertDatabaseCount('omnidesk_activation_bindings', 0);
        $this->assertDatabaseCount('kslp_license_events', 0);
    }

    public function test_expired_protected_renewal_challenge_is_conflict_without_cursor_mutation(): void
    {
        [$fixture, $deviceSecret, $body, $idempotency] = $this->protectedIssuerFixture();
        $this->bindPrincipal($fixture['organization_id'], true);

        $activation = $this->postJson(
            '/api/v1/licensing/omnidesk/activations',
            $body,
            ['Idempotency-Key' => $idempotency],
        )->assertOk()->json();
        $activationId = $activation['activation_id'];
        $claims = $this->decodeProtectedToken($activation['signed_entitlement']);
        $challenge = $this->postJson(
            '/api/v1/licensing/omnidesk/activations/'.$activationId.'/renewal-challenge',
            [],
        )->assertOk()->json();

        $proof = [
            'activation_id' => $activationId,
            'current_jti' => $claims['jti'],
            'current_sequence' => 1,
            'server_challenge' => $challenge['server_challenge'],
            'client_nonce' => 'nonce-expired-renewal-test-0123456789',
            'client_version' => '0.0.1',
            'proof_scheme' => 'KMJ-OMNIDESK-RENEW-v1',
            'device_signature' => 'unsigned',
        ];
        $message = app(OmniDeskDeviceRenewalProof::class)->canonicalMessage($proof);
        $proof['device_signature'] = $this->test_url_base64(
            sodium_crypto_sign_detached($message, $deviceSecret),
        );

        DB::table('omnidesk_renewal_challenges')
            ->where('activation_id', $activationId)
            ->update(['expires_at' => now()->subSecond()]);

        $this->postJson('/api/v1/licensing/omnidesk/leases/renew', $proof)
            ->assertStatus(409)
            ->assertJsonPath('error', 'REPLAY_DETECTED')
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertDatabaseHas('omnidesk_renewal_challenges', [
            'activation_id' => $activationId,
            'consumed_at' => null,
        ]);
        $this->assertDatabaseHas('omnidesk_activation_bindings', [
            'activation_id' => $activationId,
            'current_sequence' => 1,
            'current_jti' => $claims['jti'],
        ]);
        $this->assertDatabaseMissing('kslp_license_events', [
            'license_id' => $fixture['license_id'],
            'action' => 'omnidesk_signed_renewal',
        ]);
    }

    public function test_unpublished_signing_key_rolls_back_activation_and_binding(): void
    {
        [$f, $secret, $body, $idempotency] = $this->protectedIssuerFixture(false);
        unset($secret);
        $this->bindPrincipal($f['organization_id'], true);

        $this->postJson(
            '/api/v1/licensing/omnidesk/activations',
            $body,
            ['Idempotency-Key' => $idempotency],
        )->assertStatus(503)->assertJsonPath('error', 'ISSUANCE_NOT_CONFIGURED');
        $this->assertDatabaseCount('kslp_activations', 0);
        $this->assertDatabaseCount('omnidesk_activation_bindings', 0);
        $this->assertDatabaseCount('kslp_license_events', 0);
    }

    public function test_tampered_device_proof_cannot_activate_or_create_binding(): void
    {
        [$f, $secret, $body, $idempotency] = $this->protectedIssuerFixture();
        unset($secret);
        $this->bindPrincipal($f['organization_id'], true);
        $body['client_nonce'] = 'nonce-tampered-0123456789';

        $this->postJson(
            '/api/v1/licensing/omnidesk/activations',
            $body,
            ['Idempotency-Key' => $idempotency],
        )->assertStatus(403)->assertJsonPath('error', 'FORBIDDEN');
        $this->assertDatabaseCount('kslp_activations', 0);
        $this->assertDatabaseCount('omnidesk_activation_bindings', 0);
    }

    public function test_published_kid_with_wrong_signer_key_rolls_back_all_activation_mutations(): void
    {
        [$f, $deviceSecret, $body, $idempotency] = $this->protectedIssuerFixture();
        unset($deviceSecret);
        $this->bindPrincipal($f['organization_id'], true);

        $wrongPair = sodium_crypto_sign_seed_keypair(hash('sha256', 'wrong-protected-signer-test', true));
        $wrongPrivateKey = sodium_crypto_sign_secretkey($wrongPair);
        $this->app->instance(OmniDeskSigner::class, new class($wrongPrivateKey) implements OmniDeskSigner
        {
            public function __construct(private readonly string $privateKey) {}

            public function kid(): string
            {
                return 'omnidesk-protected-test-01';
            }

            public function sign(string $canonicalPayload): string
            {
                return sodium_crypto_sign_detached($canonicalPayload, $this->privateKey);
            }
        });

        $this->postJson(
            '/api/v1/licensing/omnidesk/activations',
            $body,
            ['Idempotency-Key' => $idempotency],
        )->assertStatus(503)->assertJsonPath('error', 'ISSUANCE_NOT_CONFIGURED');

        $this->assertDatabaseCount('kslp_activations', 0);
        $this->assertDatabaseCount('omnidesk_activation_bindings', 0);
        $this->assertDatabaseCount('kslp_license_events', 0);
    }

    public function test_cross_tenant_license_reference_is_not_activatable(): void
    {
        [$f, $deviceSecret, $body, $idempotency] = $this->protectedIssuerFixture();
        unset($deviceSecret);
        $other = Organization::query()->create(['name' => 'Unauthorized issuing tenant']);
        $this->bindPrincipal((string) $other->getKey(), true);

        $this->postJson(
            '/api/v1/licensing/omnidesk/activations',
            $body,
            ['Idempotency-Key' => $idempotency],
        )->assertStatus(404)->assertJsonPath('error', 'ACTIVATION_REVOKED');

        $this->assertDatabaseCount('kslp_activations', 0);
        $this->assertDatabaseCount('omnidesk_activation_bindings', 0);
    }

    public function test_tampered_renewal_signature_is_forbidden_and_challenge_remains_unconsumed(): void
    {
        [$f, $secret, $body, $idempotency] = $this->protectedIssuerFixture();
        $this->bindPrincipal($f['organization_id'], true);

        $activation = $this->postJson(
            '/api/v1/licensing/omnidesk/activations',
            $body,
            ['Idempotency-Key' => $idempotency],
        )->assertOk()->json();
        $activationId = $activation['activation_id'];
        $claims = $this->decodeProtectedToken($activation['signed_entitlement']);
        $challenge = $this->postJson(
            '/api/v1/licensing/omnidesk/activations/'.$activationId.'/renewal-challenge',
            [],
        )->assertOk()->json();
        $proof = [
            'activation_id' => $activationId,
            'current_jti' => $claims['jti'],
            'current_sequence' => 1,
            'server_challenge' => $challenge['server_challenge'],
            'client_nonce' => 'nonce-protected-renew-0123456789',
            'client_version' => '0.0.1',
            'proof_scheme' => 'KMJ-OMNIDESK-RENEW-v1',
            'device_signature' => 'unsigned',
        ];
        $message = app(OmniDeskDeviceRenewalProof::class)->canonicalMessage($proof);
        $proof['device_signature'] = $this->test_url_base64(
            sodium_crypto_sign_detached($message, $secret),
        );
        $proof['client_nonce'] = 'nonce-modified-after-signature';

        $this->postJson('/api/v1/licensing/omnidesk/leases/renew', $proof)
            ->assertStatus(403)
            ->assertJsonPath('error', 'FORBIDDEN');
        $this->assertDatabaseHas('omnidesk_renewal_challenges', [
            'activation_id' => $activationId,
            'consumed_at' => null,
        ]);
        $this->assertDatabaseHas('omnidesk_activation_bindings', [
            'activation_id' => $activationId,
            'current_sequence' => 1,
        ]);
    }

    /**
     * Creates an isolated pre-activation license and binds a private signer
     * only for the test container, never in a production provider.
     *
     * @return array{array<string,string>,non-empty-string,array<string,string>,string}
     */
    private function protectedIssuerFixture(bool $publishSigner = true): array
    {
        $f = $this->fixture();
        DB::table('omnidesk_activation_bindings')
            ->where('activation_id', $f['activation_id'])
            ->delete();
        DB::table('kslp_activations')
            ->where('id', $f['activation_id'])
            ->delete();

        $signerPair = sodium_crypto_sign_seed_keypair(
            hash('sha256', 'omnidesk-protected-issuer-test-only', true),
        );
        $signerSecret = sodium_crypto_sign_secretkey($signerPair);
        $signerPublic = sodium_crypto_sign_publickey($signerPair);
        $kid = 'omnidesk-protected-test-01';
        if ($publishSigner) {
            app(KslpKeyRegistry::class)->publish(
                $kid,
                'license',
                $this->test_url_base64($signerPublic),
                'active',
                OmniDeskLicenseContract::PRODUCT_ID,
                now()->addDays(30),
            );
        }
        $this->app->instance(OmniDeskSigner::class, new class($signerSecret, $kid) implements OmniDeskSigner
        {
            public function __construct(
                private readonly string $secret,
                private readonly string $signerKid,
            ) {}

            public function kid(): string
            {
                return $this->signerKid;
            }

            public function sign(string $canonicalPayload): string
            {
                return sodium_crypto_sign_detached($canonicalPayload, $this->secret);
            }
        });

        $devicePair = sodium_crypto_sign_seed_keypair(
            hash('sha256', 'omnidesk-protected-device-test-only', true),
        );
        $devicePublic = sodium_crypto_sign_publickey($devicePair);
        $deviceSecret = sodium_crypto_sign_secretkey($devicePair);
        $idempotency = 'omnidesk-test-'.Str::random(32);
        $body = [
            'license_or_entitlement_reference' => $f['license_id'],
            'device_public_key' => $this->test_url_base64($devicePublic),
            'device_public_key_fingerprint' => 'sha256:'.hash('sha256', $devicePublic),
            'installation_id' => 'install-protected-test-p520',
            'client_version' => '0.0.1',
            'protocol_version' => OmniDeskLicenseContract::PROTOCOL_VERSION,
            'platform' => 'windows',
            'architecture' => 'x86_64',
            'client_nonce' => 'nonce-protected-activate-0123456789',
            'proof_scheme' => 'KMJ-OMNIDESK-ACTIVATE-v1',
        ];
        $message = app(OmniDeskActivationProof::class)->canonicalMessage($body, $idempotency);
        $body['device_signature'] = $this->test_url_base64(
            sodium_crypto_sign_detached($message, $deviceSecret),
        );

        return [$f, $deviceSecret, $body, $idempotency];
    }

    /** @return array<string, mixed> */
    private function decodeProtectedToken(string $token): array
    {
        $parts = explode('.', $token);
        self::assertCount(2, $parts);
        $encoded = static function (string $input): string {
            $padding = (4 - strlen($input) % 4) % 4;
            $decoded = base64_decode(
                strtr($input, '-_', '+/').str_repeat('=', $padding),
                true,
            );
            self::assertIsString($decoded);

            return $decoded;
        };
        $payload = $encoded($parts[0]);
        $signature = $encoded($parts[1]);
        $public = app(KslpKeyRegistry::class)->publicKey('omnidesk-protected-test-01', 'license', OmniDeskLicenseContract::PRODUCT_ID);
        self::assertTrue(sodium_crypto_sign_verify_detached($signature, $payload, $public));

        return json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
    }

    private function test_url_base64(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    /**
     * @return array{array<string, string>, non-empty-string}
     */
    private function renewalFixture(): array
    {
        $f = $this->fixture();
        $pair = sodium_crypto_sign_seed_keypair(hash('sha256', 'omnidesk-renewal-test-only', true));
        $public = sodium_crypto_sign_publickey($pair);
        $secret = sodium_crypto_sign_secretkey($pair);
        DB::table('omnidesk_activation_bindings')
            ->where('activation_id', $f['activation_id'])
            ->update([
                'device_public_key' => rtrim(strtr(base64_encode($public), '+/', '-_'), '='),
                'device_public_key_fingerprint' => 'sha256:'.hash('sha256', $public),
            ]);

        return [$f, $secret];
    }

    /**
     * @param  array<string, string>  $fixture
     * @return array<string, mixed>
     */
    private function signedRenewalRequest(array $fixture, string $secret, string $challenge): array
    {
        $request = [
            'activation_id' => $fixture['activation_id'],
            'current_jti' => 'jti-private-api-test',
            'current_sequence' => 1,
            'server_challenge' => $challenge,
            'client_nonce' => 'nonce-0123456789abcdef',
            'client_version' => '0.0.1',
            'proof_scheme' => 'KMJ-OMNIDESK-RENEW-v1',
            'device_signature' => 'unsigned',
        ];
        $message = app(OmniDeskDeviceRenewalProof::class)->canonicalMessage($request);
        $signature = sodium_crypto_sign_detached($message, $secret);
        $request['device_signature'] = rtrim(strtr(base64_encode($signature), '+/', '-_'), '=');

        return $request;
    }

    private function bindPrincipal(string $organizationId, bool $canManage = true): void
    {
        $this->app->instance(
            OmniDeskApiAuthorizer::class,
            new class($organizationId, $canManage) implements OmniDeskApiAuthorizer
            {
                public function __construct(
                    private readonly string $organizationId,
                    private readonly bool $canManage,
                ) {}

                public function authorize(Request $request): OmniDeskApiPrincipal
                {
                    unset($request);

                    return new OmniDeskApiPrincipal(
                        actorId: 'test-user',
                        organizationId: $this->organizationId,
                        canManage: $this->canManage,
                    );
                }
            },
        );
    }

    /**
     * @return array{
     *   activation_id:string,
     *   license_id:string,
     *   entitlement_id:string,
     *   organization_id:string,
     *   product_id:string,
     *   policy_id:string
     * }
     */
    private function fixture(): array
    {
        $organization = Organization::query()->create(['name' => 'OmniDesk tenant']);
        $product = Product::query()->create([
            'slug' => OmniDeskLicenseContract::PRODUCT_SLUG,
            'name' => 'KMJ OmniDesk',
            'status' => 'active',
            'lifecycle' => 'pre-alpha',
            'is_public' => false,
            'purchase_enabled' => false,
            'licensing_enabled' => true,
        ]);
        $policy = EntitlementPolicy::query()->create([
            'product_id' => $product->getKey(),
            'code' => 'omnidesk.private.api.test',
            'capability' => OmniDeskLicenseContract::CAPABILITY,
            'status' => 'active',
        ]);
        $entitlement = Entitlement::query()->create([
            'organization_id' => $organization->getKey(),
            'product_id' => $product->getKey(),
            'policy_id' => $policy->getKey(),
            'capability' => OmniDeskLicenseContract::CAPABILITY,
            'status' => 'active',
            'idempotency_key' => 'omnidesk-private-api-'.Str::uuid(),
            'starts_at' => now()->subMinute(),
            'ends_at' => now()->addDays(30),
        ]);

        $licenseId = (string) Str::uuid();
        DB::table('kslp_licenses')->insert([
            'id' => $licenseId,
            'customer_id' => $organization->getKey(),
            'product' => OmniDeskLicenseContract::PRODUCT_ID,
            'plan' => 'professional',
            'status' => 'active',
            'trial_subject_hash' => null,
            'sequence' => 1,
            'starts_at' => now()->subDay(),
            'expires_at' => now()->addDays(30),
            'grace_until' => now()->addDays(37),
            'revoked_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $activationId = (string) Str::uuid();
        DB::table('kslp_activations')->insert([
            'id' => $activationId,
            'license_id' => $licenseId,
            'server_identity' => 'omnidesk-private-api-device',
            'machine_identity_hash' => hash('sha256', 'omnidesk-private-api-machine'),
            'idempotency_key' => 'generic-private-api-'.Str::uuid(),
            'activated_at' => now(),
            'deactivated_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('omnidesk_activation_bindings')->insert([
            'activation_id' => $activationId,
            'entitlement_id' => $entitlement->getKey(),
            'organization_id' => $organization->getKey(),
            'device_public_key' => rtrim(strtr(base64_encode(str_repeat('k', 32)), '+/', '-_'), '='),
            'device_public_key_fingerprint' => 'sha256:'.hash('sha256', str_repeat('k', 32)),
            'installation_id' => 'install-private-api-test',
            'idempotency_key' => 'omnidesk-private-binding-'.Str::uuid(),
            'current_jti' => 'jti-private-api-test',
            'current_sequence' => 1,
            'current_nonce' => 'nonce-private-api-0000000000000000001',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [
            'activation_id' => $activationId,
            'license_id' => $licenseId,
            'entitlement_id' => (string) $entitlement->getKey(),
            'organization_id' => (string) $organization->getKey(),
            'product_id' => (string) $product->getKey(),
            'policy_id' => (string) $policy->getKey(),
        ];
    }
}
