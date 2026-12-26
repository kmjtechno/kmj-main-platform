<?php

namespace Tests\Feature;

use App\Services\Commerce\KmjProductCatalog;
use App\Services\Commerce\PublicProductCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class DigitalServicesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        app(KmjProductCatalog::class)->syncAll();
    }

    public function test_public_services_use_allowlisted_sources_and_respect_indexing(): void
    {
        config()->set('app.public_indexing', false);
        $this->get('/digital-services?source[]=search')->assertOk()
            ->assertSee('noindex,nofollow')
            ->assertSee('source=services')
            ->assertSee('id="checker"', false);
        config()->set('app.public_indexing', true);
        $this->get('/digital-services?source=referral')->assertOk()
            ->assertDontSee('noindex,nofollow')
            ->assertSee('source=referral')
            ->assertSee('intent=search_review')
            ->assertSee('intent=search_fixes')
            ->assertSee('intent=lead_workflow')
            ->assertSee('intent=search_monitor')
            ->assertSee('source=checker');
    }

    public function test_discovery_covers_the_current_catalog_and_omits_old_shortcut(): void
    {
        config()->set('app.public_indexing', true);
        $xml = $this->get('/sitemap.xml')->assertOk()->getContent();
        $guide = $this->get('/llms.txt')->assertOk()->getContent();
        foreach (app(PublicProductCatalog::class)->all() as $product) {
            $path = '/products/'.$product['slug'];
            self::assertSame(1, substr_count($xml, $path.'</loc>'));
            self::assertStringContainsString($path, $guide);
        }
        self::assertStringNotContainsString('/omnidesk</loc>', $xml);
        self::assertStringNotContainsString('kmjtechno.com/omnidesk', $guide);
    }

    public function test_legacy_urls_use_permanent_equivalent_destinations(): void
    {
        foreach ([
            'omnidesk' => '/products/kmj-omnidesk',
            'resources' => '/projects',
            'solutions' => '/capabilities',
            'industries' => '/#industries',
            'support' => '/#contact',
        ] as $path => $target) {
            $this->get('/'.$path)->assertStatus(301)->assertRedirect($target);
            $this->call('HEAD', '/'.$path)->assertStatus(301)->assertRedirect($target);
            $this->post('/'.$path)->assertStatus(405);
        }
    }
}
