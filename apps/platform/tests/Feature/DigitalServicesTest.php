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

    public function test_digital_services_publishes_truthful_json_ld_and_social_metadata(): void
    {
        config()->set('app.public_indexing', true);
        $html = $this->get('/digital-services')->assertOk()->getContent();
        self::assertIsString($html);
        self::assertStringContainsString('<meta name="twitter:card" content="summary_large_image">', $html);
        self::assertStringContainsString('<meta name="twitter:title" content="Search visibility and lead automation | KMJ TECHNO">', $html);

        $matched = preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $captures);
        self::assertSame(1, $matched);

        $nodes = json_decode($captures[1], true, 16, JSON_THROW_ON_ERROR);
        self::assertIsArray($nodes);
        self::assertCount(3, $nodes);
        self::assertSame('WebPage', $nodes[0]['@type']);
        self::assertSame('ItemList', $nodes[1]['@type']);
        self::assertCount(4, $nodes[1]['itemListElement']);
        self::assertSame('Service', $nodes[1]['itemListElement'][0]['item']['@type']);
        self::assertSame('Search visibility audit', $nodes[1]['itemListElement'][0]['item']['name']);
        self::assertSame('KMJ TECHNO', $nodes[1]['itemListElement'][0]['item']['provider']['name']);
        self::assertArrayNotHasKey('offers', $nodes[1]['itemListElement'][0]['item']);
        self::assertArrayNotHasKey('aggregateRating', $nodes[1]['itemListElement'][0]['item']);
        self::assertSame('BreadcrumbList', $nodes[2]['@type']);
        self::assertSame('Digital services', $nodes[2]['itemListElement'][1]['name']);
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
