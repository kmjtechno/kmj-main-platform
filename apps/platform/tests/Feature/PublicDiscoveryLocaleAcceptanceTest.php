<?php

namespace Tests\Feature;

use App\Services\Commerce\KmjProductCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class PublicDiscoveryLocaleAcceptanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_language_switch_preserves_canonical_identity_and_owner_approved_offer_boundaries(): void
    {
        $this->withoutVite();
        Http::preventStrayRequests();
        Mail::fake();
        app(KmjProductCatalog::class)->syncAll();

        config()->set('app.url', 'https://kmjtechno.example');
        config()->set('app.public_indexing', true);
        config()->set('services.kmj_signup_trial.enabled', true);

        $pricebook = resource_path('pricing/published-prices.json');
        $pricebookDigest = hash_file('sha256', $pricebook);

        foreach (['hi' => 'hi', 'en' => 'en-IN'] as $locale => $documentLocale) {
            $switchLocale = $locale === 'hi' ? 'en' : 'hi';

            foreach ([
                ['kmj-cloudos', 'trial', true, 0, 'Professional', 49900, '₹499 + GST per organization per month'],
                ['kmj-codebridge', 'preregister', false, 1, 'Pro', 29900, 'Planned prices, not on sale yet'],
            ] as [$slug, $access, $purchaseEnabled, $planIndex, $planName, $monthlyMinor, $publicCopy]) {
                $path = '/products/'.$slug;
                $canonical = 'https://kmjtechno.example'.$path;

                $this->get($path.'?lang='.$locale)
                    ->assertOk()
                    ->assertInertia(fn (Assert $page) => $page
                        ->component('products/show')
                        ->where('localization.locale', $locale)
                        ->where('localization.switch_locale', $switchLocale)
                        ->where('localization.switch_url', $path.'?lang='.$switchLocale)
                        ->where('auth.user', null)
                        ->where('product.slug', $slug)
                        ->where('product.purchase_enabled', $purchaseEnabled)
                        ->where('access', $access)
                        ->where('pricing.pricebook_sha256', $pricebookDigest)
                        ->where('pricing.plans.'.$planIndex.'.name', $planName)
                        ->where('pricing.plans.'.$planIndex.'.monthly_minor', $monthlyMinor))
                    ->assertSee('<html lang="'.$documentLocale.'"', false)
                    ->assertSee('<link rel="canonical" href="'.$canonical.'">', false)
                    ->assertSee('<meta property="og:url" content="'.$canonical.'">', false)
                    ->assertSee($publicCopy)
                    ->assertSee('"@type":"SoftwareApplication"', false)
                    ->assertDontSee('"@type":"Offer"', false)
                    ->assertDontSee('<meta name="robots" content="noindex,nofollow">', false);
            }
        }

        $this->assertDatabaseCount('commerce_orders', 0);
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
    }
}
