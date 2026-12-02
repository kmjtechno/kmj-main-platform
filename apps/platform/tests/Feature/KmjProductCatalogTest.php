<?php

namespace Tests\Feature;

use App\Services\Commerce\CloudOSProductCatalog;
use App\Services\Commerce\KmjProductCatalog;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use KMJ\MainPlatform\Catalog\Models\Product;
use Tests\TestCase;

final class KmjProductCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_sync_all_creates_canonical_product_portfolio_idempotently(): void
    {
        $catalog = app(KmjProductCatalog::class);

        $first = $catalog->syncAll();
        $second = $catalog->syncAll();

        foreach ([
            KmjProductCatalog::CLOUDOS_SLUG,
            KmjProductCatalog::CALIBRATION_SLUG,
            KmjProductCatalog::FORGE_SLUG,
            KmjProductCatalog::OMNIDESK_SLUG,
            KmjProductCatalog::CODEBRIDGE_SLUG,
            KmjProductCatalog::AUTONOMOUS_IDE_SLUG,
            KmjProductCatalog::CONNECT_SLUG,
            KmjProductCatalog::CLOUD_NEXUS_SLUG,
            KmjProductCatalog::AGENT_SLUG,
            KmjProductCatalog::CREATIVE_STUDIO_SLUG,
            KmjProductCatalog::CINEMA_PLATFORM_SLUG,
            KmjProductCatalog::DOME_SLUG,
            KmjProductCatalog::CINEMA_PLAYER_SLUG,
            KmjProductCatalog::IMMERSIVE_CINEMA_SUITE_SLUG,
            KmjProductCatalog::LICENSING_HUB_SLUG,
        ] as $slug) {
            self::assertSame($first[$slug]->getKey(), $second[$slug]->getKey());
        }

        // A clean install receives useful categories before any manual edits.
        $this->assertDatabaseHas('products', ['slug' => KmjProductCatalog::CLOUDOS_SLUG, 'category' => 'cloud']);
        $this->assertDatabaseHas('products', ['slug' => KmjProductCatalog::CINEMA_PLATFORM_SLUG, 'category' => 'cinema']);
        $this->assertDatabaseHas('products', ['slug' => KmjProductCatalog::CALIBRATION_SLUG, 'category' => 'industrial']);
        $this->assertDatabaseHas('products', ['slug' => KmjProductCatalog::CODEBRIDGE_SLUG, 'category' => 'developer']);
        $this->assertDatabaseHas('products', ['slug' => KmjProductCatalog::AUTONOMOUS_IDE_SLUG, 'category' => 'developer', 'licensing_enabled' => true, 'purchase_enabled' => false]);
        $this->assertDatabaseHas('products', ['slug' => KmjProductCatalog::OMNIDESK_SLUG, 'category' => 'business']);

        $this->assertDatabaseCount('products', 15);
        $this->assertDatabaseHas('products', [
            'slug' => CloudOSProductCatalog::SLUG,
            'name' => CloudOSProductCatalog::NAME,
            'status' => 'active',
        ]);

        foreach ([
            KmjProductCatalog::CALIBRATION_SLUG => KmjProductCatalog::CALIBRATION_NAME,
            KmjProductCatalog::FORGE_SLUG => KmjProductCatalog::FORGE_NAME,
            KmjProductCatalog::OMNIDESK_SLUG => KmjProductCatalog::OMNIDESK_NAME,
            KmjProductCatalog::CODEBRIDGE_SLUG => KmjProductCatalog::CODEBRIDGE_NAME,
            KmjProductCatalog::AUTONOMOUS_IDE_SLUG => KmjProductCatalog::AUTONOMOUS_IDE_NAME,
            KmjProductCatalog::CONNECT_SLUG => KmjProductCatalog::CONNECT_NAME,
            KmjProductCatalog::CLOUD_NEXUS_SLUG => KmjProductCatalog::CLOUD_NEXUS_NAME,
            KmjProductCatalog::AGENT_SLUG => KmjProductCatalog::AGENT_NAME,
            KmjProductCatalog::CREATIVE_STUDIO_SLUG => KmjProductCatalog::CREATIVE_STUDIO_NAME,
            KmjProductCatalog::CINEMA_PLATFORM_SLUG => KmjProductCatalog::CINEMA_PLATFORM_NAME,
            KmjProductCatalog::DOME_SLUG => KmjProductCatalog::DOME_NAME,
            KmjProductCatalog::CINEMA_PLAYER_SLUG => KmjProductCatalog::CINEMA_PLAYER_NAME,
            KmjProductCatalog::IMMERSIVE_CINEMA_SUITE_SLUG => KmjProductCatalog::IMMERSIVE_CINEMA_SUITE_NAME,
            KmjProductCatalog::LICENSING_HUB_SLUG => KmjProductCatalog::LICENSING_HUB_NAME,
        ] as $slug => $name) {
            $this->assertDatabaseHas('products', [
                'slug' => $slug,
                'name' => $name,
                'status' => 'sandbox',
            ]);
        }
    }

    public function test_sandbox_product_fails_closed_if_slug_is_bound_to_conflicting_facts(): void
    {
        Product::query()->create([
            'slug' => KmjProductCatalog::FORGE_SLUG,
            'name' => 'Conflicting Forge Product',
            'status' => 'active',
        ]);

        $this->expectException(DomainException::class);

        app(KmjProductCatalog::class)->syncAll();
    }
}
