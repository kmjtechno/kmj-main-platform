<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Commerce\CloudOSProductCatalog;
use App\Services\Commerce\KmjProductCatalog;
use App\Services\Commerce\OwnerProductRevenueReadiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use KMJ\MainPlatform\Catalog\Models\Product;
use Tests\TestCase;

final class OwnerProductRevenueReadinessTest extends TestCase
{
    use RefreshDatabase;

    public function test_snapshot_distinguishes_pricing_catalog_controls_and_policy_facts(): void
    {
        app(KmjProductCatalog::class)->syncAll();
        $snapshot = app(OwnerProductRevenueReadiness::class);
        $rows = collect($snapshot->snapshot()['products'])->keyBy('slug');

        $cloud = $rows->get('kmj-cloudos');
        self::assertTrue($cloud['purchase_enabled']);
        self::assertTrue($cloud['licensing_enabled']);
        self::assertNotEmpty($cloud['pricing']['plans']);
        self::assertGreaterThan(0, $cloud['active_policy_count']);
        self::assertSame([CloudOSProductCatalog::CAPABILITY], $cloud['eligible_capabilities']);

        $calibration = $rows->get(KmjProductCatalog::CALIBRATION_SLUG);
        self::assertSame('preview', $calibration['lifecycle']);
        self::assertFalse($calibration['purchase_enabled']);
        self::assertFalse($calibration['licensing_enabled']);
        self::assertSame([], $calibration['eligible_capabilities']);

        Product::query()->where('slug', 'kmj-cloudos')->update(['purchase_enabled' => false]);
        $updated = collect($snapshot->snapshot()['products'])->keyBy('slug')->get('kmj-cloudos');
        self::assertFalse($updated['purchase_enabled']);
        self::assertSame($cloud['pricing'], $updated['pricing']);
        self::assertArrayNotHasKey('checkout_enabled', $updated);
        self::assertArrayNotHasKey('license_verified', $updated);

        Product::query()->where('slug', CloudOSProductCatalog::SLUG)->update(['licensing_enabled' => false]);
        $disabled = collect($snapshot->snapshot()['products'])->keyBy('slug')->get(CloudOSProductCatalog::SLUG);
        self::assertGreaterThan(0, $disabled['active_policy_count']);
        self::assertSame([], $disabled['eligible_capabilities']);
    }
}
