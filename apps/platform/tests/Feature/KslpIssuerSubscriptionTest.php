<?php

namespace Tests\Feature;

use App\Services\Licensing\Kslp\KslpActivationProof;
use App\Services\Licensing\Kslp\KslpIssuerSubscriptionAuthority;
use App\Services\Licensing\Kslp\KslpLicenseControlPlane;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use KMJ\MainPlatform\Organizations\Models\Organization;
use Tests\TestCase;

final class KslpIssuerSubscriptionTest extends TestCase
{
    use RefreshDatabase;

    public function test_own_product_requires_active_issuer_subscription(): void
    {
        $organization = Organization::query()->create(['name' => 'Vendor', 'slug' => 'vendor']);
        $authority = app(KslpIssuerSubscriptionAuthority::class);

        try {
            $authority->registerProduct((string) $organization->id, 'VENDOR.APP', 'Vendor App');
            self::fail('Registration without a subscription must fail closed.');
        } catch (DomainException $exception) {
            self::assertSame('KSLP_ISSUER_SUBSCRIPTION_REQUIRED', $exception->getMessage());
        }

        $authority->subscribe((string) $organization->id, 'professional', 5, 1000);
        $product = $authority->registerProduct(
            (string) $organization->id,
            'VENDOR.APP',
            'Vendor App',
            ['pro' => true],
            ['seats' => 10],
        );

        self::assertSame('VENDOR.APP', $product['product_code']);
        self::assertSame(
            'VENDOR.APP',
            $authority->authorizeIssue((string) $organization->id, 'VENDOR.APP')['product_code'],
        );
    }

    /**
     * Only first-party KMJ authority may own the CloudOS product identity.
     * A developer-issued application must never mint an official CloudOS
     * license even when the developer has an active subscription.
     */
    public function test_delegated_vendor_cannot_register_first_party_cloudos_code(): void
    {
        $org = Organization::query()->create([
            'name' => 'CloudOS Impersonation Test Vendor',
            'slug' => 'vendor-cloudos-registration',
        ]);
        $issuer = app(KslpIssuerSubscriptionAuthority::class);
        $issuer->subscribe((string) $org->id, 'professional', 3, 100);

        try {
            $issuer->registerProduct((string) $org->id, 'KMJ_CLOUDOS', 'Vendor CloudOS Impersonation');
            self::fail('A delegated developer registered the official KMJ CloudOS product identity.');
        } catch (DomainException $error) {
            self::assertSame('KSLP_RESERVED_PRODUCT_CODE', $error->getMessage());
        }

        $this->assertDatabaseCount('kslp_licensed_products', 0);
    }

    /** A delegated vendor cannot impersonate any KMJ-owned product audience. */
    public function test_delegated_vendor_cannot_register_other_first_party_product_codes(): void
    {
        $org = Organization::query()->create([
            'name' => 'Multiple KMJ Product Identity Impersonation',
            'slug' => 'reserved-official-product-identities',
        ]);
        $id = (string) $org->id;
        $issuer = app(KslpIssuerSubscriptionAuthority::class);
        $issuer->subscribe($id, 'professional', 10, 100);

        foreach ([
            'KMJ_OMNIDESK',
            'KMJ_CODEBRIDGE',
            'KMJ_CINECORE',
            'KMJ_CALIBRATION_PRO',
        ] as $product) {
            try {
                $issuer->registerProduct($id, $product, 'Fake official '.$product);
                self::fail('Developer impersonated reserved official product '.$product);
            } catch (DomainException $error) {
                self::assertSame('KSLP_RESERVED_PRODUCT_CODE', $error->getMessage(), $product);
            }
        }

        $this->assertDatabaseCount('kslp_licensed_products', 0);
    }

    /** Prevent registering official KMJ namespace codes before a product launches. */
    public function test_developer_cannot_pre_register_future_kmj_owner_namespace_code(): void
    {
        $org = Organization::query()->create([
            'name' => 'Prelaunch Identity Squatting Vendor',
            'slug' => 'vendor-future-kmj-namespace',
        ]);
        $id = (string) $org->id;
        $issuer = app(KslpIssuerSubscriptionAuthority::class);
        $issuer->subscribe($id, 'professional', 3, 100);

        try {
            $issuer->registerProduct($id, 'KMJ_FUTURE_OWNER_PRODUCT', 'Future owner impersonation');
            self::fail('A developer was able to squat a future KMJ-owned identity.');
        } catch (DomainException $error) {
            self::assertSame('KSLP_RESERVED_PRODUCT_CODE', $error->getMessage());
        }

        $this->assertDatabaseCount('kslp_licensed_products', 0);
    }

    /** Preexisting vendor-owned KMJ namespace codes cannot mint valid licenses. */
    public function test_historical_vendor_future_kmj_namespace_code_cannot_issue(): void
    {
        $org = Organization::query()->create([
            'name' => 'Historical KMJ Namespace Vendor',
            'slug' => 'historical-kmj-namespace-vendor',
        ]);
        $id = (string) $org->id;
        app(KslpIssuerSubscriptionAuthority::class)->subscribe($id, 'professional', 3, 100);
        DB::table('kslp_licensed_products')->insert([
            'id' => (string) Str::uuid(),
            'organization_id' => $id,
            'product_code' => 'KMJ_FUTURE_OWNER_PRODUCT',
            'name' => 'Historical first party namespace impersonation',
            'status' => 'active',
            'default_features' => '{}',
            'default_limits' => '{}',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            app(KslpLicenseControlPlane::class)->issueDelegated(
                $id, 'customer-future', 'KMJ_FUTURE_OWNER_PRODUCT', 'professional',
                'vendor', 'Historical developer namespace must remain owner-reserved',
            );
            self::fail('A historical vendor minted a future KMJ owner license.');
        } catch (DomainException $error) {
            self::assertSame('KSLP_RESERVED_PRODUCT_CODE', $error->getMessage());
        }

        $this->assertDatabaseCount('kslp_licenses', 0);
    }

    /** Historical mixed-case aliases cannot evade owner-owned namespace rules. */
    public function test_historical_vendor_mixed_case_kmj_identity_cannot_issue(): void
    {
        foreach (['kmj_cloudos', 'KmJ_OMNIDESK', 'kmj_future_owner_product'] as $code) {
            self::assertTrue(KslpLicenseControlPlane::isReservedFirstPartyCode($code), $code);
        }
        self::assertFalse(KslpLicenseControlPlane::isReservedFirstPartyCode('VENDOR.APP'));

        $org = Organization::query()->create([
            'name' => 'Historical Mixed Case Vendor',
            'slug' => 'historical-mixed-case-kmj-vendor',
        ]);
        $id = (string) $org->id;
        $authority = app(KslpIssuerSubscriptionAuthority::class);
        $authority->subscribe($id, 'professional', 3, 100);

        // Modern delegated registration must reject mixed-case reservation
        // before its separate uppercase-code validation.
        try {
            $authority->registerProduct($id, 'KmJ_FUTURE_OWNER_PRODUCT', 'Impersonated owner code');
            self::fail('Mixed-case KMJ namespace was registered.');
        } catch (DomainException $error) {
            self::assertSame('KSLP_RESERVED_PRODUCT_CODE', $error->getMessage());
        }

        // Existing databases may carry a historical noncanonical product row.
        DB::table('kslp_licensed_products')->insert([
            'id' => (string) Str::uuid(),
            'organization_id' => $id,
            'product_code' => 'KmJ_FUTURE_OWNER_PRODUCT',
            'name' => 'Historical mixed-case impersonation',
            'status' => 'active',
            'default_features' => '{}',
            'default_limits' => '{}',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        try {
            app(KslpLicenseControlPlane::class)->issueDelegated(
                $id, 'customer-case-alias', 'KmJ_FUTURE_OWNER_PRODUCT',
                'professional', 'vendor', 'Reserved alias may not mint a delegated license',
            );
            self::fail('A historical mixed-case KMJ namespace row minted a license.');
        } catch (DomainException $error) {
            self::assertSame('KSLP_RESERVED_PRODUCT_CODE', $error->getMessage());
        }
        $this->assertDatabaseCount('kslp_licenses', 0);
    }

    /** Historical delegated rows must not bypass KMJ-owned product reservation. */
    public function test_historical_vendor_omnidesk_registration_cannot_issue_official_license(): void
    {
        $org = Organization::query()->create([
            'name' => 'Legacy Vendor OmniDesk Product',
            'slug' => 'historical-vendor-omnidesk',
        ]);
        $id = (string) $org->id;
        app(KslpIssuerSubscriptionAuthority::class)->subscribe($id, 'professional', 3, 100);
        DB::table('kslp_licensed_products')->insert([
            'id' => (string) Str::uuid(),
            'organization_id' => $id,
            'product_code' => 'KMJ_OMNIDESK',
            'name' => 'Preexisting Impersonated OmniDesk',
            'status' => 'active',
            'default_features' => '{}',
            'default_limits' => '{}',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            app(KslpLicenseControlPlane::class)->issueDelegated(
                $id, 'customer-omnidesk', 'KMJ_OMNIDESK', 'professional',
                'vendor', 'A preexisting vendor row must never issue OmniDesk',
            );
            self::fail('A delegated vendor issued an official OmniDesk license.');
        } catch (DomainException $error) {
            self::assertSame('KSLP_RESERVED_PRODUCT_CODE', $error->getMessage());
        }
        $this->assertDatabaseCount('kslp_licenses', 0);
    }

    /** Create a historical delegated product row bypassing modern registration. */
    private function historicalDelegatedCloudOsIssuer(): string
    {
        $org = Organization::query()->create([
            'name' => 'Historical CloudOS Vendor',
            'slug' => 'historical-delegated-cloudos',
        ]);
        $id = (string) $org->id;
        app(KslpIssuerSubscriptionAuthority::class)->subscribe($id, 'professional', 3, 100);

        DB::table('kslp_licensed_products')->insert([
            'id' => (string) Str::uuid(),
            'organization_id' => $id,
            'product_code' => 'KMJ_CLOUDOS',
            'name' => 'Old Delegated CloudOS Product Record',
            'status' => 'active',
            'default_features' => '{}',
            'default_limits' => '{}',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }

    public function test_historical_delegated_cloudos_row_cannot_issue_new_official_license(): void
    {
        $issuerId = $this->historicalDelegatedCloudOsIssuer();
        try {
            app(KslpLicenseControlPlane::class)->issueDelegated(
                $issuerId, 'test-customer', 'KMJ_CLOUDOS', 'professional', 'vendor',
                'Historical product ID must not be delegated to a new customer',
            );
            self::fail('A historical vendor product row issued an official CloudOS license.');
        } catch (DomainException $error) {
            self::assertSame('KSLP_RESERVED_PRODUCT_CODE', $error->getMessage());
        }
        $this->assertDatabaseCount('kslp_licenses', 0);
    }

    public function test_historical_delegated_cloudos_license_cannot_activate_as_first_party(): void
    {
        $issuerId = $this->historicalDelegatedCloudOsIssuer();
        $control = app(KslpLicenseControlPlane::class);
        $license = $control->issue('test-customer', 'professional', 'owner', 'Genuine fixture');
        DB::table('kslp_licenses')->where('id', $license['id'])->update([
            'issuer_organization_id' => $issuerId,
        ]);

        $pair = sodium_crypto_sign_keypair();
        $publicKey = sodium_crypto_sign_publickey($pair);
        $secretKey = sodium_crypto_sign_secretkey($pair);
        $identity = 'ed25519:'.rtrim(strtr(base64_encode($publicKey), '+/', '-_'), '=');
        $challenge = app(KslpActivationProof::class)->challenge($license['id'], $identity);
        $signature = rtrim(strtr(base64_encode(sodium_crypto_sign_detached(
            'KSLP-ACTIVATE-v1|'.$license['id'].'|'.$challenge['nonce'], $secretKey,
        )), '+/', '-_'), '=');

        try {
            $control->activate(
                $license['id'], $identity, str_repeat('a', 64), (string) Str::uuid(),
                'vendor', $challenge['challenge_id'], $challenge['nonce'], $signature,
            );
            self::fail('A delegated vendor successfully activated a first-party CloudOS license.');
        } catch (DomainException $error) {
            self::assertSame('KSLP_RESERVED_PRODUCT_CODE', $error->getMessage());
        }
        $this->assertDatabaseCount('kslp_activations', 0);
        $this->assertDatabaseHas('kslp_activation_challenges', [
            'id' => $challenge['challenge_id'], 'used_at' => null,
        ]);
    }

    public function test_issuer_subscription_expires_at_exact_period_end_for_all_issuer_actions(): void
    {
        $before = Carbon::parse('2026-12-06 10:00:00', 'UTC');
        $expires = Carbon::parse('2026-12-06 10:00:01', 'UTC');
        $this->travelTo($before);
        $org = Organization::query()->create([
            'name' => 'Exact Expiry Vendor',
            'slug' => 'vendor-exact-expiry',
        ]);
        $id = (string) $org->id;
        $authority = app(KslpIssuerSubscriptionAuthority::class);
        $authority->subscribe($id, 'professional', 3, 10, $expires);
        $product = $authority->registerProduct($id, 'VENDOR.EXPIRY', 'Before expiry');
        self::assertSame('VENDOR.EXPIRY', $product['product_code']);
        self::assertSame('VENDOR.EXPIRY', $authority->authorizeIssue($id, 'VENDOR.EXPIRY')['product_code']);

        // Freeze precisely at the boundary; a one-second grace period must
        // not let a delegated issuer register, manage, or authorize products.
        $this->travelTo($expires);
        $actions = [
            'register' => fn () => $authority->registerProduct($id, 'VENDOR.LATE', 'At expiry'),
            'authorize' => fn () => $authority->authorizeIssue($id, 'VENDOR.EXPIRY'),
            'manage' => fn () => $authority->manageProduct(
                $id, (string) $product['id'], 'resume', null, 'Expired issuer cannot resume', 1,
            ),
            'issue' => fn () => app(KslpLicenseControlPlane::class)->issueDelegated(
                $id, 'customer-expiry', 'VENDOR.EXPIRY', 'trial', 'owner',
            ),
        ];
        foreach ($actions as $name => $attempt) {
            try {
                $attempt();
                self::fail('Expired issuer action unexpectedly succeeded: '.$name);
            } catch (DomainException $exception) {
                self::assertSame('KSLP_ISSUER_SUBSCRIPTION_EXPIRED', $exception->getMessage(), $name);
            }
        }

        $this->assertDatabaseCount('kslp_licensed_products', 1);
        $this->assertDatabaseCount('kslp_licenses', 0);
    }

    public function test_subscription_update_preserves_identity_and_updates_policy(): void
    {
        $organization = Organization::query()->create(['name' => 'Vendor', 'slug' => 'vendor-update']);
        $authority = app(KslpIssuerSubscriptionAuthority::class);

        $first = $authority->subscribe((string) $organization->id, 'professional', 1, 10);
        $second = $authority->subscribe((string) $organization->id, 'business', 3, 100);

        self::assertSame($first['id'], $second['id']);
        self::assertSame('business', $second['tier']);
        self::assertSame(3, (int) $second['product_limit']);
        self::assertSame(100, (int) $second['monthly_issue_limit']);
        $this->assertDatabaseCount('kslp_issuer_subscriptions', 1);
    }

    public function test_product_limit_fails_closed_without_over_issuing(): void
    {
        $organization = Organization::query()->create(['name' => 'Vendor', 'slug' => 'vendor-limit']);
        $authority = app(KslpIssuerSubscriptionAuthority::class);
        $authority->subscribe((string) $organization->id, 'professional', 1, 100);
        $authority->registerProduct((string) $organization->id, 'VENDOR.ONE', 'Vendor One');

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('KSLP_ISSUER_PRODUCT_LIMIT');

        $authority->registerProduct((string) $organization->id, 'VENDOR.TWO', 'Vendor Two');
    }

    public function test_suspended_issuer_cannot_mint_delegated_trial_license(): void
    {
        $org = Organization::query()->create(['name' => 'Suspended Vendor', 'slug' => 'suspended-vendor']);
        $id = (string) $org->id;
        $issuer = app(KslpIssuerSubscriptionAuthority::class);
        $issuer->subscribe($id, 'professional', 2, 10);
        $issuer->registerProduct($id, 'VENDOR.SUSPENDED', 'Suspended App');
        DB::table('kslp_issuer_subscriptions')->where('organization_id', $id)
            ->update(['status' => 'suspended']);

        try {
            app(KslpLicenseControlPlane::class)->issueDelegated(
                $id, 'customer-one', 'VENDOR.SUSPENDED', 'trial', 'owner',
            );
            self::fail('A suspended issuer must not issue trial or paid licenses.');
        } catch (DomainException $exception) {
            self::assertSame('KSLP_ISSUER_SUBSCRIPTION_REQUIRED', $exception->getMessage());
        }
        $this->assertDatabaseCount('kslp_licenses', 0);
    }

    public function test_revoked_product_cannot_issue_delegated_license(): void
    {
        $org = Organization::query()->create(['name' => 'Revoked Vendor', 'slug' => 'revoked-vendor']);
        $id = (string) $org->id;
        $issuer = app(KslpIssuerSubscriptionAuthority::class);
        $issuer->subscribe($id, 'professional', 2, 10);
        $issuer->registerProduct($id, 'VENDOR.REVOKED', 'Revoked App');
        DB::table('kslp_licensed_products')->where('product_code', 'VENDOR.REVOKED')
            ->update(['status' => 'revoked']);

        try {
            app(KslpLicenseControlPlane::class)->issueDelegated(
                $id, 'customer-two', 'VENDOR.REVOKED', 'trial', 'owner',
            );
            self::fail('Revoked product cannot issue any delegated license.');
        } catch (DomainException $exception) {
            self::assertSame('KSLP_ISSUER_PRODUCT_NOT_AUTHORIZED', $exception->getMessage());
        }
        $this->assertDatabaseCount('kslp_licenses', 0);
    }
}
