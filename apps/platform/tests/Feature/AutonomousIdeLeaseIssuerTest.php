<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Commerce\KmjProductCatalog;
use App\Services\Licensing\AutonomousIdeLicenseContract;
use App\Services\Licensing\Kslp\AutonomousIdeLeaseIssuer;
use App\Services\Licensing\Kslp\KslpActivationProof;
use App\Services\Licensing\Kslp\KslpIssuerSubscriptionAuthority;
use App\Services\Licensing\Kslp\KslpKeyRegistry;
use App\Services\Licensing\Kslp\KslpLicenseControlPlane;
use App\Services\Licensing\Kslp\KslpSigner;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use KMJ\MainPlatform\Catalog\Models\Plan;
use KMJ\MainPlatform\Catalog\Models\Product;
use KMJ\MainPlatform\Organizations\Models\Organization;
use Tests\TestCase;

final class AutonomousIdeLeaseIssuerTest extends TestCase
{
    use RefreshDatabase;

    private function b64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    private function unb64(string $encoded): string
    {
        $raw = base64_decode(strtr($encoded, '-_', '+/'), true);
        self::assertNotFalse($raw);

        return $raw;
    }

    /** @return array{license_id:string,activation_id:string,signer:KslpSigner,public:string,kid:string} */
    private function approvedSeat(): array
    {
        $product = Product::query()->create([
            'slug' => AutonomousIdeLicenseContract::PRODUCT_SLUG,
            'name' => KmjProductCatalog::AUTONOMOUS_IDE_NAME,
            'status' => 'active',
        ]);
        Plan::query()->create([
            'product_id' => $product->getKey(),
            'code' => 'ide.enterprise',
            'name' => 'IDE Enterprise',
            'pricing_model' => 'quote',
            'status' => 'active',
            'features' => [AutonomousIdeLicenseContract::CAPABILITY => true],
            'limits' => ['concurrent_sessions' => 1],
        ]);
        $id = (string) Str::uuid();
        $now = now();
        DB::table('kslp_licenses')->insert([
            'id' => $id,
            'customer_id' => 'synthetic-test-customer',
            'issuer_organization_id' => null,
            'product' => AutonomousIdeLicenseContract::PRODUCT_ID,
            'plan' => 'enterprise',
            'status' => 'active',
            'sequence' => 4,
            'starts_at' => $now->copy()->subMinute(),
            'expires_at' => $now->copy()->addDay(),
            'grace_until' => $now->copy()->addDays(2),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $devicePair = sodium_crypto_sign_keypair();
        $deviceSecret = sodium_crypto_sign_secretkey($devicePair);
        $deviceIdentity = 'ed25519:'.$this->b64(sodium_crypto_sign_publickey($devicePair));
        $challenge = app(KslpActivationProof::class)->challenge($id, $deviceIdentity);
        $proof = $this->b64(sodium_crypto_sign_detached(
            'KSLP-ACTIVATE-v1|'.$id.'|'.$challenge['nonce'],
            $deviceSecret,
        ));
        $activation = app(KslpLicenseControlPlane::class)->activate(
            $id, $deviceIdentity, str_repeat('a', 64), (string) Str::uuid(), 'owner-test',
            $challenge['challenge_id'], $challenge['nonce'], $proof,
        );

        $signerPair = sodium_crypto_sign_keypair();
        $signerPrivate = sodium_crypto_sign_secretkey($signerPair);
        $signerPublic = sodium_crypto_sign_publickey($signerPair);
        $kid = 'ide-test-'.Str::lower(Str::random(8));
        app(KslpKeyRegistry::class)->publish(
            $kid, 'license', $this->b64($signerPublic), 'active',
            AutonomousIdeLicenseContract::PRODUCT_ID, now()->addHour(),
        );
        $signer = new class($kid, $signerPrivate) implements KslpSigner
        {
            public function __construct(private string $id, private string $secret) {}

            public function kid(): string
            {
                return $this->id;
            }

            public function sign(string $message): string
            {
                return sodium_crypto_sign_detached($message, $this->secret);
            }
        };

        return [
            'license_id' => $id,
            'activation_id' => (string) $activation['id'],
            'signer' => $signer,
            'public' => $signerPublic,
            'kid' => $kid,
        ];
    }

    public function test_first_party_active_plan_issues_real_five_minute_signed_product_bound_lease(): void
    {
        $seat = $this->approvedSeat();
        $token = app(AutonomousIdeLeaseIssuer::class)->lease(
            $seat['license_id'], $seat['activation_id'], $seat['signer'],
        );
        $parts = explode('.', $token);
        self::assertCount(3, $parts);
        self::assertTrue(sodium_crypto_sign_verify_detached(
            $this->unb64($parts[2]), $parts[0].'.'.$parts[1], $seat['public'],
        ));
        $header = json_decode($this->unb64($parts[0]), true, flags: JSON_THROW_ON_ERROR);
        $claims = json_decode($this->unb64($parts[1]), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(['alg' => 'EdDSA', 'kid' => $seat['kid'], 'typ' => 'KSLP-v1'], $header);
        self::assertSame(AutonomousIdeLicenseContract::PRODUCT_ID, $claims['product']);
        self::assertSame(AutonomousIdeLicenseContract::CONTRACT_VERSION, $claims['contract_version']);
        self::assertSame(AutonomousIdeLicenseContract::PRODUCT_SLUG, $claims['aud']);
        self::assertTrue($claims['features'][AutonomousIdeLicenseContract::CAPABILITY]);
        self::assertSame(4, $claims['sequence']);
        self::assertSame($seat['activation_id'], $claims['activation_id']);
        self::assertStringStartsWith('ed25519:', $claims['server_identity']);
        self::assertGreaterThan($claims['iat'], $claims['exp']);
        self::assertLessThanOrEqual(300, $claims['exp'] - $claims['iat']);
    }

    public function test_license_is_denied_without_approved_plan_feature_or_active_product(): void
    {
        $seat = $this->approvedSeat();
        $issuer = app(AutonomousIdeLeaseIssuer::class);
        DB::table('products')
            ->where('slug', AutonomousIdeLicenseContract::PRODUCT_SLUG)
            ->update(['status' => 'sandbox']);
        try {
            $issuer->lease($seat['license_id'], $seat['activation_id'], $seat['signer']);
            self::fail('Sandbox product activated itself.');
        } catch (DomainException $error) {
            self::assertSame('IDE_KSLP_PRODUCT_NOT_ACTIVATED', $error->getMessage());
        }
        DB::table('products')
            ->where('slug', AutonomousIdeLicenseContract::PRODUCT_SLUG)
            ->update(['status' => 'active']);
        Plan::query()->where('code', 'ide.enterprise')->firstOrFail()->forceFill([
            'features' => [AutonomousIdeLicenseContract::CAPABILITY => false],
        ])->save();
        $this->expectExceptionMessage('IDE_KSLP_ENTITLEMENT_DENIED');
        $issuer->lease($seat['license_id'], $seat['activation_id'], $seat['signer']);
    }

    public function test_revoked_or_deactivated_license_never_yields_a_fresh_lease(): void
    {
        $seat = $this->approvedSeat();
        $issuer = app(AutonomousIdeLeaseIssuer::class);
        DB::table('kslp_licenses')->where('id', $seat['license_id'])
            ->update(['revoked_at' => now(), 'status' => 'revoked']);
        try {
            $issuer->lease($seat['license_id'], $seat['activation_id'], $seat['signer']);
            self::fail('Revoked license was accepted.');
        } catch (DomainException $error) {
            self::assertSame('IDE_KSLP_LICENSE_INACTIVE', $error->getMessage());
        }
        DB::table('kslp_licenses')->where('id', $seat['license_id'])
            ->update(['revoked_at' => null, 'status' => 'active']);
        DB::table('kslp_activations')->where('id', $seat['activation_id'])
            ->update(['deactivated_at' => now()]);
        $this->expectExceptionMessage('IDE_KSLP_DEVICE_NOT_ACTIVE');
        $issuer->lease($seat['license_id'], $seat['activation_id'], $seat['signer']);
    }

    public function test_delegated_license_and_cross_product_issuer_are_not_accepted(): void
    {
        $seat = $this->approvedSeat();
        DB::table('kslp_licenses')->where('id', $seat['license_id'])
            ->update(['issuer_organization_id' => (string) Str::uuid()]);
        $this->expectExceptionMessage('IDE_KSLP_NOT_FIRST_PARTY');
        app(AutonomousIdeLeaseIssuer::class)->lease(
            $seat['license_id'], $seat['activation_id'], $seat['signer'],
        );
    }

    public function test_public_product_id_is_reserved_from_external_delegated_issuers(): void
    {
        $org = Organization::query()->create(['name' => 'External Vendor', 'slug' => 'ide-vendor']);
        $authority = app(KslpIssuerSubscriptionAuthority::class);
        $authority->subscribe((string) $org->id, 'professional', 5, 1000);
        $this->expectExceptionMessage('KSLP_RESERVED_PRODUCT_CODE');
        $authority->registerProduct(
            (string) $org->id, AutonomousIdeLicenseContract::PRODUCT_ID,
            'Unauthorized IDE Clone', [AutonomousIdeLicenseContract::CAPABILITY => true],
        );
    }

    public function test_legacy_delegated_product_row_cannot_issue_official_ide_license(): void
    {
        $org = Organization::query()->create(['name' => 'Historical Vendor', 'slug' => 'old-ide-vendor']);
        $id = (string) $org->id;
        app(KslpIssuerSubscriptionAuthority::class)->subscribe($id, 'professional', 5, 1000);
        // Historical, pre-reservation entry; no application policy should grant
        // the official ID to a vendor simply because an old row exists.
        DB::table('kslp_licensed_products')->insert([
            'id' => (string) Str::uuid(),
            'organization_id' => $id,
            'product_code' => AutonomousIdeLicenseContract::PRODUCT_ID,
            'name' => 'Old Vendor Impersonation',
            'status' => 'active',
            'default_features' => json_encode([AutonomousIdeLicenseContract::CAPABILITY => true]),
            'default_limits' => json_encode([]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->expectExceptionMessage('KSLP_RESERVED_PRODUCT_CODE');
        app(KslpLicenseControlPlane::class)->issueDelegated(
            $id, 'customer-spoof', AutonomousIdeLicenseContract::PRODUCT_ID, 'enterprise', 'vendor',
        );
    }

    public function test_explicitly_promoted_ide_product_survives_catalog_sync_without_auto_promoting_sandbox(): void
    {
        $catalog = app(KmjProductCatalog::class)->syncAll();
        $product = $catalog[AutonomousIdeLicenseContract::PRODUCT_SLUG];
        self::assertSame('sandbox', $product->status);
        $product->forceFill(['status' => 'active'])->save();
        $again = app(KmjProductCatalog::class)->syncAll();
        self::assertSame('active', $again[AutonomousIdeLicenseContract::PRODUCT_SLUG]->status);
    }
}
