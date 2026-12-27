<?php

namespace Tests\Feature;

use App\Services\Commerce\KmjProductCatalog;
use App\Services\Commerce\PublicProductCatalog;
use App\Services\Seo\BuyerGuide;
use App\Services\Seo\PublicInitialMetadata;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class ProductDiscoveryContentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        app(KmjProductCatalog::class)->syncAll();
        config()->set('app.url', 'https://kmjtechno.example');
    }

    public function test_design_previews_are_bound_to_the_correct_product(): void
    {
        $path = '/assets/products/kmj-omnidesk-design-v7.webp';
        $this->assertFileExists(public_path(ltrim($path, '/')));
        $this->get('/products/kmj-omnidesk')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('product.design_preview', $path));
        $this->assertNull(PublicInitialMetadata::designPreview('unknown'));
        $this->assertNotSame(
            PublicInitialMetadata::designPreview('kmj-calibration-studio'),
            PublicInitialMetadata::designPreview('kmj-calibration-pro')
        );
    }

    public function test_project_guides_follow_public_visibility_and_have_a_canonical_page(): void
    {
        config()->set('app.public_indexing', true);
        $expected = array_column(app(PublicProductCatalog::class)->all(), 'slug');
        $this->get('/projects')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('projects')
                ->where('products', fn ($items) => collect($items)->pluck('slug')->all() === $expected))
            ->assertSee('https://kmjtechno.example/projects', false)
            ->assertSee('Plan your project');
        $this->get('/sitemap.xml')->assertSee('https://kmjtechno.example/projects', false);
        $this->get('/llms.txt')->assertSee('https://kmjtechno.com/projects', false);
    }

    public function test_available_product_publishes_visible_answers_prices_and_breadcrumbs(): void
    {
        config()->set('services.kmj_signup_trial.enabled', true);

        $this->get('/products/kmj-cloudos')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('access', 'trial')
                ->where('answers.0.question', 'What is KMJ CloudOS?')
                ->where('answers.2.question', 'How much does KMJ CloudOS cost?'))
            ->assertSee('<noscript>', false)
            ->assertSee('₹499 + GST per organization per month')
            ->assertSee('"@type":"FAQPage"', false)
            ->assertSee('"@type":"BreadcrumbList"', false)
            ->assertDontSee('"@type":"Offer"', false);
    }

    public function test_trial_is_not_promised_when_it_is_switched_off(): void
    {
        config()->set('services.kmj_signup_trial.enabled', false);

        $this->get('/products/kmj-cloudos')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('access', 'request'))
            ->assertDontSee('30-day free trial');
    }

    public function test_unreleased_product_never_reads_as_on_sale(): void
    {
        $this->get('/products/kmj-codebridge')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('access', 'preregister'))
            ->assertSee('KMJ CodeBridge v5.0.0 developer preview is available on GitHub and at /connect. Paid access is not on sale.')
            ->assertSee('Planned prices, not on sale yet')
            ->assertSee('is not on sale');

        $this->get('/llms.txt')
            ->assertOk()
            ->assertSee('Planned prices (not on sale), GST extra')
            ->assertSee('Summary: ');
    }

    public function test_product_list_publishes_every_public_product_with_prices(): void
    {
        $this->get('/products')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('products/index')
                ->where('pricing.kmj-cloudos.plans.0.name', 'Professional'))
            ->assertSee('"@type":"ItemList"', false)
            ->assertSee('https://kmjtechno.example/products/kmj-omnidesk', false)
            ->assertSee('<noscript>', false);
    }

    public function test_product_pages_explain_the_audience_and_share_the_catalog_summary(): void
    {
        $products = app(PublicProductCatalog::class)->all();
        $this->assertCount(15, $products);
        $this->assertCount(15, array_unique(array_column($products, 'summary')));

        foreach ($products as $product) {
            $guide = BuyerGuide::forProduct($product);
            $this->assertNotNull($guide);
            $this->assertCount(3, $guide['steps']);
            $this->assertNotEmpty($product['use_case']['audience']);
            $this->assertNotEmpty($product['use_case']['example']);
            $this->assertNotSame('KMJ TECHNO product catalog', $product['eyebrow']);
            $this->get('/products/'.$product['slug'])
                ->assertOk()
                ->assertSee($guide['question'])
                ->assertSee('Who is '.$product['name'].' designed for?')
                ->assertSee($product['use_case']['example'])
                ->assertSee('<meta name="description" content="'.e($product['summary']).'">', false);
        }
    }

    public function test_discovery_schema_follows_the_catalog_without_promising_a_sale(): void
    {
        $this->get('/products/kmj-cloudos')->assertOk()
            ->assertSee('"@type":"SoftwareApplication"', false)
            ->assertDontSee('"@type":["SoftwareApplication","Product"]', false)
            ->assertSee('"@id":"https://kmjtechno.example/#organization"', false)
            ->assertDontSee('"@type":"Offer"', false);

        $this->get('/products/kmj-omnidesk')->assertOk()
            ->assertSee('"@type":"SoftwareApplication"', false)
            ->assertDontSee('"@type":["SoftwareApplication","Product"]', false)
            ->assertSee('Who is KMJ OmniDesk designed for?');

        $this->get('/llms.txt')->assertOk()
            ->assertSee('Audience: IT support teams')
            ->assertSee('Example: Plan remote assistance');
    }

    public function test_catalog_wording_stays_short_and_free_of_internal_terms(): void
    {
        $products = app(PublicProductCatalog::class)->all();
        $this->assertNotEmpty($products);

        foreach ($products as $product) {
            $text = $product['headline'].' '.$product['summary'].' '.$product['truth']['status'].' '.json_encode($product['proof']);
            $this->assertDoesNotMatchRegularExpression('/canonical|fail-closed behavior|governed|authority/i', (string) preg_replace('/"state":"[^"]*"/', '', $text), $product['slug']);
            $this->assertLessThanOrEqual(170, mb_strlen($product['summary']), $product['slug']);
        }
    }
}
