<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Licensing\Kslp\KslpLicenseControlPlane;
use App\Services\Licensing\Kslp\KslpManagedKeyService;
use App\Services\Licensing\Kslp\KslpProductOnboardingService;
use App\Services\Licensing\OmniDesk\OmniDeskActivationProof;
use App\Services\Licensing\OmniDesk\OmniDeskApiAuthorizer;
use App\Services\Licensing\OmniDesk\OmniDeskApiPrincipal;
use App\Services\Licensing\OmniDesk\OmniDeskSigner;
use App\Services\Licensing\OmniDeskDeviceRenewalProof;
use App\Services\Licensing\OmniDeskLicenseContract;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use KMJ\MainPlatform\Catalog\Models\Product;
use KMJ\MainPlatform\Entitlements\Models\Entitlement;
use KMJ\MainPlatform\Entitlements\Models\EntitlementPolicy;
use KMJ\MainPlatform\Organizations\Models\Organization;
use Tests\TestCase;

final class KslpManagedSigningKeysTest extends TestCase
{
    use RefreshDatabase;

    public function test_generated_db_key_is_encrypted_and_served_from_keys_endpoint_without_private_material(): void
    {
        $service = app(KslpManagedKeyService::class);
        $published = $service->generateAndPublish('KMJ_OMNIDESK', false);

        self::assertArrayNotHasKey('encrypted_private_key', $published);
        self::assertArrayNotHasKey('private_key', $published);
        self::assertTrue($published['has_managed_private_key']);

        $row = DB::table('kslp_signing_keys')->where('kid', $published['kid'])->first();
        self::assertNotNull($row);
        self::assertNotEmpty($row->encrypted_private_key);
        self::assertNotSame($published['public_key'], $row->encrypted_private_key);

        $response = $this->getJson('/api/v1/licensing/keys')
            ->assertOk()
            ->assertJsonPath('product_id', 'KMJ_OMNIDESK')
            ->assertJsonPath('keys.0.kid', $published['kid'])
            ->assertJsonPath('keys.0.status', 'ACTIVE');

        $json = $response->getContent();
        self::assertIsString($json);
        self::assertStringNotContainsString('private_key', $json);
        self::assertStringNotContainsString('encrypted_private_key', $json);

        // Rotate key: previous becomes ROLLOVER, new key becomes ACTIVE.
        $rotated = $service->generateAndPublish('KMJ_OMNIDESK', true);
        self::assertNotSame($published['kid'], $rotated['kid']);
        $list = $this->getJson('/api/v1/licensing/keys?product=KMJ_OMNIDESK')
            ->assertOk()
            ->json('keys');
        $byKid = collect($list)->keyBy('kid');
        self::assertSame('ROLLOVER', $byKid[$published['kid']]['status']);
        self::assertSame('ACTIVE', $byKid[$rotated['kid']]['status']);

        // Other products are isolated.
        $cinecore = $service->generateAndPublish('KMJ_CINECORE', false);
        $this->getJson('/api/v1/licensing/keys?product=KMJ_CINECORE')
            ->assertOk()
            ->assertJsonPath('product_id', 'KMJ_CINECORE')
            ->assertJsonCount(1, 'keys')
            ->assertJsonPath('keys.0.kid', $cinecore['kid']);
    }

    public function test_one_click_enable_product_licensing_creates_key_enables_flag_and_seeds_plans(): void
    {
        $product = Product::query()->create([
            'slug' => 'kmj-cinecore',
            'name' => 'KMJ CineCore',
            'status' => 'active',
            'lifecycle' => 'active',
            'purchase_enabled' => false,
            'licensing_enabled' => false,
        ]);

        $result = app(KslpProductOnboardingService::class)->enableForProduct('kmj-cinecore');

        self::assertTrue($result['licensing_enabled']);
        self::assertTrue($result['key_created']);
        self::assertNotEmpty($result['active_kid']);
        self::assertSame(5, $result['plans_seeded']);

        $product->refresh();
        self::assertTrue((bool) $product->getAttribute('licensing_enabled'));

        $plans = DB::table('kslp_product_plans')
            ->where('product_slug', 'kmj-cinecore')
            ->orderBy('sort_order')
            ->pluck('plan_code')
            ->all();
        self::assertSame(
            ['Personal_Free', 'Trial', 'Professional', 'Business', 'Enterprise'],
            $plans,
        );
    }

    public function test_omnidesk_onboarding_creates_required_policy_code_and_is_idempotent(): void
    {
        $product = Product::query()->create([
            'slug' => OmniDeskLicenseContract::PRODUCT_SLUG,
            'name' => 'KMJ OmniDesk',
            'status' => 'active',
            'lifecycle' => 'available',
            'purchase_enabled' => false,
            'licensing_enabled' => false,
        ]);
        $service = app(KslpProductOnboardingService::class);
        $first = $service->enableForProduct(OmniDeskLicenseContract::PRODUCT_SLUG);
        $second = $service->enableForProduct(OmniDeskLicenseContract::PRODUCT_SLUG);

        self::assertTrue($first['key_created']);
        self::assertFalse($second['key_created']);
        self::assertSame($first['active_kid'], $second['active_kid']);
        self::assertSame(0, $second['plans_seeded']);
        $this->assertDatabaseHas('entitlement_policies', [
            'product_id' => $product->getKey(),
            'code' => 'omnidesk.default',
            'capability' => OmniDeskLicenseContract::CAPABILITY,
            'status' => 'active',
        ]);
        self::assertSame(1, EntitlementPolicy::query()->where('product_id', $product->getKey())->count());
    }

    public function test_omnidesk_owner_issue_refuses_missing_entitlement(): void
    {
        $org = Organization::query()->create([
            'name' => 'No OmniDesk Entitlement',
            'slug' => 'omnidesk-no-entitlement',
        ]);
        Product::query()->create([
            'slug' => OmniDeskLicenseContract::PRODUCT_SLUG,
            'name' => 'KMJ OmniDesk',
            'status' => 'active',
            'lifecycle' => 'available',
            'purchase_enabled' => true,
            'licensing_enabled' => true,
        ]);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('OMNIDESK_ENTITLEMENT_INACTIVE');
        app(KslpLicenseControlPlane::class)->issue(
            (string) $org->getKey(), 'professional', 'owner', 'Reviewed owner issue', OmniDeskLicenseContract::PRODUCT_ID,
        );
    }

    public function test_omnidesk_activation_and_renewal_sign_with_db_key_without_env_override(): void
    {
        // Ensure NO container / env OmniDeskSigner override is bound.
        $this->app->forgetInstance(OmniDeskSigner::class);
        self::assertFalse($this->app->bound(OmniDeskSigner::class));

        $published = app(KslpManagedKeyService::class)->generateAndPublish('KMJ_OMNIDESK', false);

        $org = Organization::query()->create([
            'name' => 'OmniDesk DB Key Org',
            'slug' => 'omnidesk-db-key-'.Str::lower(Str::random(6)),
        ]);
        $product = Product::query()->create([
            'slug' => 'kmj-omnidesk',
            'name' => 'KMJ OmniDesk',
            'status' => 'active',
            'lifecycle' => 'available',
            'purchase_enabled' => true,
            'licensing_enabled' => true,
        ]);
        $policy = EntitlementPolicy::query()->create([
            'product_id' => $product->getKey(),
            'code' => 'omnidesk.remote_access',
            'capability' => 'omnidesk.remote_access',
            'status' => 'active',
        ]);
        $entitlement = Entitlement::query()->create([
            'organization_id' => $org->getKey(),
            'product_id' => $product->getKey(),
            'policy_id' => $policy->getKey(),
            'idempotency_key' => (string) Str::uuid(),
            'capability' => 'omnidesk.remote_access',
            'status' => 'active',
            'starts_at' => now()->subMinute(),
            'ends_at' => now()->addYear(),
        ]);

        $issued = app(KslpLicenseControlPlane::class)->issue(
            (string) $org->getKey(), 'professional', 'owner', 'Reviewed owner issue', OmniDeskLicenseContract::PRODUCT_ID,
        );
        $licenseId = (string) $issued['id'];
        self::assertSame(OmniDeskLicenseContract::PRODUCT_ID, $issued['product']);
        self::assertSame((string) $org->getKey(), $issued['customer_id']);
        $this->assertDatabaseHas('kslp_license_events', [
            'license_id' => $licenseId,
            'action' => 'omnidesk_owner_issued',
        ]);

        $orgId = (string) $org->getKey();
        $this->app->instance(
            OmniDeskApiAuthorizer::class,
            new class($orgId) implements OmniDeskApiAuthorizer
            {
                public function __construct(private readonly string $orgId) {}

                public function authorize(Request $request): OmniDeskApiPrincipal
                {
                    return new OmniDeskApiPrincipal('db-key-actor', $this->orgId, true);
                }
            }
        );

        $devicePair = sodium_crypto_sign_keypair();
        $devicePub = sodium_crypto_sign_publickey($devicePair);
        $deviceSec = sodium_crypto_sign_secretkey($devicePair);
        $b64u = static fn (string $b): string => rtrim(strtr(base64_encode($b), '+/', '-_'), '=');
        $b64uDecode = static function (string $input): string {
            $padding = (4 - strlen($input) % 4) % 4;
            $decoded = base64_decode(strtr($input, '-_', '+/').str_repeat('=', $padding), true);
            self::assertIsString($decoded);

            return $decoded;
        };

        $idempotency = 'idem-db-key-'.Str::random(32);
        $body = [
            'license_or_entitlement_reference' => $licenseId,
            'device_public_key' => $b64u($devicePub),
            'device_public_key_fingerprint' => 'sha256:'.hash('sha256', $devicePub),
            'installation_id' => 'install-db-key-test-01',
            'client_version' => '1.0.0',
            'protocol_version' => OmniDeskLicenseContract::PROTOCOL_VERSION,
            'platform' => 'linux',
            'architecture' => 'x86_64',
            'client_nonce' => 'nonce-db-key-activate-0123456789',
            'proof_scheme' => 'KMJ-OMNIDESK-ACTIVATE-v1',
        ];
        $actMsg = app(OmniDeskActivationProof::class)->canonicalMessage($body, $idempotency);
        $body['device_signature'] = $b64u(sodium_crypto_sign_detached($actMsg, $deviceSec));

        $activation = $this->postJson(
            '/api/v1/licensing/omnidesk/activations',
            $body,
            ['Idempotency-Key' => $idempotency],
        )->assertOk()->json();

        self::assertNotEmpty($activation['activation_id']);
        self::assertNotEmpty($activation['signed_entitlement']);

        // Verify signature against the DB-published public key from GET /api/v1/licensing/keys.
        $keysResp = $this->getJson('/api/v1/licensing/keys')->assertOk()->json('keys');
        $activeKey = collect($keysResp)->firstWhere('kid', $published['kid']);
        self::assertNotNull($activeKey);
        $pubRaw = $b64uDecode((string) $activeKey['public_key_base64']);

        [$payloadB64, $sigB64] = explode('.', (string) $activation['signed_entitlement'], 2);
        $payloadJson = $b64uDecode($payloadB64);
        $sigRaw = $b64uDecode($sigB64);
        self::assertTrue(sodium_crypto_sign_verify_detached($sigRaw, $payloadJson, $pubRaw));
        $firstClaims = json_decode($payloadJson, true);
        self::assertSame(1, $firstClaims['sequence']);

        // Renew using the same DB-backed Ed25519 key.
        $challenge = $this->postJson(
            '/api/v1/licensing/omnidesk/activations/'.$activation['activation_id'].'/renewal-challenge',
            [],
        )->assertOk()->json();

        $proof = [
            'activation_id' => $activation['activation_id'],
            'current_jti' => $firstClaims['jti'],
            'current_sequence' => 1,
            'server_challenge' => $challenge['server_challenge'],
            'client_nonce' => 'nonce-db-key-renew-0123456789',
            'client_version' => '1.0.0',
            'proof_scheme' => 'KMJ-OMNIDESK-RENEW-v1',
            'device_signature' => 'unsigned',
        ];
        $renMsg = app(OmniDeskDeviceRenewalProof::class)->canonicalMessage($proof);
        $proof['device_signature'] = $b64u(sodium_crypto_sign_detached($renMsg, $deviceSec));

        $renewal = $this->postJson('/api/v1/licensing/omnidesk/leases/renew', $proof)
            ->assertOk()
            ->json();

        [$renPayloadB64, $renSigB64] = explode('.', (string) $renewal['signed_entitlement'], 2);
        $renPayloadJson = $b64uDecode($renPayloadB64);
        $renSigRaw = $b64uDecode($renSigB64);
        self::assertTrue(sodium_crypto_sign_verify_detached($renSigRaw, $renPayloadJson, $pubRaw));
        $renewedClaims = json_decode($renPayloadJson, true);
        self::assertSame(2, $renewedClaims['sequence']);
    }
}
