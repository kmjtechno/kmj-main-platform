<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AiModelEvidence;
use App\Models\AiProvider;
use App\Services\AiProviders\ModelFabricAutoSelector;
use App\Services\AiProviders\ModelFabricRouter;
use App\Services\AiProviders\ProviderManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Tests\TestCase;

final class ModelFabricAutomaticRoutingTest extends TestCase
{
    use RefreshDatabase;

    private string $org;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = (string) Str::uuid();
        DB::table('organizations')->insert([
            'id' => $this->org,
            'name' => 'ModelFabric Auto Route',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_first_auto_selection_admits_all_discovered_suffix_free_models_but_never_paid(): void
    {
        $free = array_map(static fn (int $n): string => 'vendor/free-'.$n.':free', range(1, 8));
        $provider = $this->provider('openrouter', [...$free, 'vendor/paid-model']);
        Http::fake();

        $chosen = app(ModelFabricAutoSelector::class)->reconcile($provider);
        $this->assertSame(8, $chosen['admitted']);
        $this->assertTrue($chosen['selected']);
        $this->assertSame($free[0], $provider->fresh()?->default_model);
        $this->assertSame(array_slice($free, 1, 5), $provider->fresh()?->fallback_models);

        $routes = app(ModelFabricRouter::class)->plan($this->org);
        $this->assertSame('ROUTE_AVAILABLE', $routes['status']);
        $this->assertCount(8, $routes['routes']);
        $this->assertNotContains('vendor/paid-model', array_column($routes['routes'], 'model'));
        $this->assertSame(8, count(app(ProviderManager::class)->admittedFreeModels($provider->fresh())));
        Http::assertNothingSent();
    }

    public function test_owner_manual_preference_stays_and_stale_fallback_is_removed(): void
    {
        $provider = $this->provider('openrouter', ['vendor/first:free', 'vendor/second:free']);
        $provider->default_model = 'vendor/second:free';
        $provider->fallback_models = ['vendor/first:free', 'vendor/unverified-paid'];
        $provider->save();

        $first = app(ModelFabricAutoSelector::class)->reconcile($provider);
        $this->assertFalse($first['selected']);
        $this->assertTrue($first['cleared']);
        $this->assertSame('vendor/second:free', $provider->fresh()?->default_model);
        $this->assertSame(['vendor/first:free'], $provider->fresh()?->fallback_models);

        $again = app(ModelFabricAutoSelector::class)->reconcile($provider->fresh());
        $this->assertFalse($again['selected']);
        $this->assertFalse($again['cleared']);
    }

    public function test_explicit_revoke_overrides_a_free_suffix_for_selection_and_dispatch(): void
    {
        $provider = $this->provider('openrouter', ['vendor/first:free', 'vendor/second:free']);
        $this->evidence($provider, 'vendor/first:free', revoked: true);

        $manager = app(ProviderManager::class);
        $this->assertSame(['vendor/second:free'], $manager->admittedFreeModels($provider));
        $this->expectException(InvalidArgumentException::class);
        $manager->assertInferenceAllowed($provider, 'vendor/first:free');
    }

    public function test_revoked_default_is_replaced_with_another_verified_free_model(): void
    {
        $provider = $this->provider('openrouter', ['vendor/first:free', 'vendor/second:free']);
        $provider->default_model = 'vendor/first:free';
        $provider->save();
        $this->evidence($provider, 'vendor/first:free', revoked: true);

        $selector = app(ModelFabricAutoSelector::class);
        $result = $selector->reconcile($provider);
        $this->assertTrue($result['selected']);
        $this->assertTrue($result['cleared']);
        $this->assertSame('vendor/second:free', $provider->fresh()?->default_model);
        $this->assertSame(['vendor/second:free'], array_column(
            app(ModelFabricRouter::class)->plan($this->org)['routes'], 'model',
        ));
    }

    public function test_expired_manual_evidence_does_not_auto_restore_a_suffix_model(): void
    {
        $provider = $this->provider('openrouter', ['vendor/free:free']);
        $this->evidence($provider, 'vendor/free:free', revoked: false, expired: true);
        $this->assertSame([], app(ProviderManager::class)->admittedFreeModels($provider));

        $result = app(ModelFabricAutoSelector::class)->reconcile($provider);
        $this->assertSame(0, $result['admitted']);
        $this->assertNull($provider->fresh()?->default_model);
        $this->assertSame('NO_FREE_ROUTE_AVAILABLE', app(ModelFabricRouter::class)->plan($this->org)['status']);
    }

    public function test_disabled_provider_never_becomes_enabled_or_connects_without_owner(): void
    {
        $provider = $this->provider('openrouter', ['vendor/free:free']);
        $provider->enabled = false;
        $provider->save();
        Http::fake();

        $result = app(ModelFabricAutoSelector::class)->reconcile($provider);
        $this->assertSame(0, $result['admitted']);
        $this->assertFalse($result['selected']);
        $this->assertFalse($provider->fresh()?->enabled);
        $this->assertNull($provider->fresh()?->default_model);
        Http::assertNothingSent();
    }

    private function provider(string $preset, array $models): AiProvider
    {
        return AiProvider::query()->create([
            'organization_id' => $this->org,
            'name' => Str::random(12),
            'preset' => $preset,
            'kind' => 'openai-compatible',
            'base_url' => (string) config("ai_providers.presets.{$preset}.base_url"),
            'api_key' => 'test-only-api-key',
            'key_last4' => '-key',
            'enabled' => true,
            'free_only' => true,
            'health' => 'ok',
            'health_checked_at' => now(),
            'models_cache' => $models,
            'models_checked_at' => now(),
        ]);
    }

    private function evidence(AiProvider $provider, string $model, bool $revoked, bool $expired = false): void
    {
        AiModelEvidence::query()->create([
            'organization_id' => $this->org,
            'ai_provider_id' => $provider->id,
            'model_id' => $model,
            'price_evidence_url' => 'https://example.org/pricing',
            'price_evidence_note' => 'Fixture evidence for isolated automated routing tests',
            'verified_at' => now()->subDay(),
            'expires_at' => $expired ? now()->subMinute() : now()->addDay(),
            'data_handling' => 'unknown',
            'capabilities' => ['chat'],
            'cost_class' => 'free',
            'revoked_at' => $revoked ? now() : null,
        ]);
    }
}
