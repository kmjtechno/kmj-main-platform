<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Commerce\CloudOSProductCatalog;
use App\Services\Licensing\Kslp\CloudOSPaidSignerReadiness;
use App\Services\Licensing\Kslp\KslpKeyRegistry;
use App\Services\Licensing\Kslp\KslpSigner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

final class CloudOSPaidSignerReadinessTest extends TestCase
{
    use RefreshDatabase;

    public function test_scalar_native_profile_never_counts_as_configured(): void
    {
        $product = app(CloudOSProductCatalog::class)->sync();
        $plan = DB::table('plans')->where('product_id', $product->getKey())
            ->where('code', 'cloudos.professional');
        $plan->update(['limits' => json_encode(['nodes' => 1], JSON_THROW_ON_ERROR)]);
        foreach (['not-a-map', true, 1, null] as $invalid) {
            $plan->update(['features' => json_encode($invalid, JSON_THROW_ON_ERROR)]);
            self::assertFalse(app(CloudOSPaidSignerReadiness::class)->snapshot()['professional_profile_configured']);
        }
        $plan->update(['features' => json_encode(['hosting' => true], JSON_THROW_ON_ERROR)]);
        self::assertTrue(app(CloudOSPaidSignerReadiness::class)->snapshot()['professional_profile_configured']);
        $this->assertDatabaseCount('kslp_licenses', 0);
        $this->assertDatabaseCount('kslp_activations', 0);
    }

    public function test_inventory_is_read_only_and_public_registry_is_not_private_signer_acceptance(): void
    {
        $product = app(CloudOSProductCatalog::class)->sync();
        $service = app(CloudOSPaidSignerReadiness::class);
        $before = $service->snapshot();
        self::assertTrue($before['schema_ready']);
        self::assertFalse($before['professional_profile_configured']);
        self::assertFalse($before['business_profile_configured']);

        $key = rtrim(strtr(base64_encode(sodium_crypto_sign_publickey(sodium_crypto_sign_keypair())), '+/', '-_'), '=');
        $registry = app(KslpKeyRegistry::class);
        $registry->publish('inventory-active', 'license', $key);
        $registry->publish('inventory-finite', 'license', $key, 'active', null, now()->addDay());
        $registry->publish('inventory-retiring', 'license', $key, 'retiring');
        $registry->publish('inventory-revoked', 'license', $key);
        $registry->revoke('inventory-revoked');
        $registry->publish('inventory-release', 'release', $key);
        $registry->publish('inventory-other-product', 'license', $key, 'active', 'KMJ_OMNIDESK', now()->addDay());
        $registry->publish('inventory-corrupt', 'license', $key);
        DB::table('kslp_signing_keys')->where('kid', 'inventory-corrupt')->update(['public_key' => 'invalid']);
        $registry->publish('inventory-expired', 'license', $key, 'active', null, now()->addHour());
        DB::table('kslp_signing_keys')->where('kid', 'inventory-expired')->update(['not_after' => now()->subSecond()]);
        $registry->publish('inventory-future', 'license', $key);
        DB::table('kslp_signing_keys')->where('kid', 'inventory-future')->update(['not_before' => now()->addHour()]);
        DB::table('plans')->where('product_id', $product->getKey())->where('code', 'cloudos.professional')
            ->update(['features' => json_encode(['test_feature' => true], JSON_THROW_ON_ERROR)]);
        $this->app->bind(KslpSigner::class, static fn () => throw new RuntimeException('Read-only inventory must not resolve a private signer.'));

        $actual = $service->snapshot();
        self::assertSame(2, $actual['active_valid_public_keys']);
        self::assertSame(1, $actual['active_invalid_public_keys']);
        self::assertSame(1, $actual['active_finite_public_keys']);
        self::assertTrue($actual['professional_profile_configured']);
        self::assertFalse($actual['business_profile_configured']);
        self::assertTrue($actual['signer_container_binding_present']);
        self::assertFalse($actual['protected_signer_verified']);
        self::assertFalse($actual['native_device_verified']);
        self::assertFalse($actual['production_issuance_authorized']);
        self::assertStringNotContainsString($key, json_encode($actual, JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString('inventory-active', json_encode($actual, JSON_THROW_ON_ERROR));

        $this->artisan('licenses:inspect-cloudos-paid-signer')
            ->expectsOutputToContain('SIGNER_POSSESSION_PROVEN=NO NATIVE_CLIENT_PROVEN=NO PRODUCTION_ISSUANCE_AUTHORIZED=NO')
            ->assertSuccessful();
        $this->assertDatabaseCount('kslp_signing_keys', 9);
        $this->assertDatabaseCount('kslp_licenses', 0);
        $this->assertDatabaseCount('kslp_activations', 0);
        $this->assertDatabaseCount('entitlements', 0);
    }
}
