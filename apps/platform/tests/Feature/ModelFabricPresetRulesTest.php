<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AiModelEvidence;
use App\Models\AiModelRule;
use App\Models\AiProvider;
use App\Models\User;
use App\Services\AiProviders\EndpointGuard;
use App\Services\AiProviders\ModelFabricPresetRules;
use App\Services\AiProviders\ModelFabricRuleApplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

final class ModelFabricPresetRulesTest extends TestCase
{
    use RefreshDatabase;

    private string $org;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = (string) Str::uuid();
        DB::table('organizations')->insert([
            'id' => $this->org,
            'name' => 'KMJ Test Org',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->owner = User::factory()->create(['email_verified_at' => now()]);
        $this->app->instance(EndpointGuard::class, new EndpointGuard(fn (): array => ['93.184.216.34']));
    }

    public function test_all_curated_preset_patterns_pass_rule_safety_validation(): void
    {
        foreach (ModelFabricPresetRules::catalog() as $preset => $config) {
            $this->assertNotEmpty($config['patterns'], "Preset {$preset} must define patterns.");
            foreach ($config['patterns'] as $pattern) {
                $this->assertNull(
                    ModelFabricRuleApplier::patternError($pattern),
                    "Preset {$preset} pattern {$pattern} failed safety check.",
                );
            }
        }
    }

    public function test_sync_provider_creates_rules_and_skips_non_chat_and_unmatched_models(): void
    {
        $provider = $this->provider('gemini', 'https://generativelanguage.googleapis.com/v1beta/openai', [
            'models/gemini-2.5-flash',
            'models/gemini-2.5-flash-preview-tts',
            'models/gemini-2.5-flash-image',
            'models/gemini-2.5-pro',
        ]);

        $summary = $this->app->make(ModelFabricPresetRules::class)->syncProvider($provider);

        $this->assertSame(1, $summary['created']);
        $this->assertSame(1, $summary['skipped_no_match']);
        $this->assertSame(1, $summary['approved']);
        $this->assertSame(
            ['models/gemini-2.5-flash'],
            AiModelEvidence::query()->where('ai_provider_id', $provider->id)->pluck('model_id')->all(),
        );
        $this->assertSame('free', AiModelEvidence::query()->firstOrFail()->cost_class);
    }

    public function test_revoked_rule_is_never_revived_by_preset_sync(): void
    {
        $provider = $this->provider('groq', 'https://api.groq.com/openai/v1', ['llama-3.3-70b-versatile']);
        AiModelRule::query()->create([
            'organization_id' => $this->org,
            'ai_provider_id' => $provider->id,
            'model_pattern' => 'llama-3.3-70b*',
            'price_evidence_url' => 'https://console.groq.com/docs/rate-limits',
            'price_evidence_note' => 'Explicitly revoked by owner.',
            'data_handling' => 'no_training',
            'capabilities' => ['chat'],
            'attested_by' => $this->owner->id,
            'attested_at' => now()->subDays(5),
            'expires_at' => now()->addDays(25),
            'revoked_at' => now(),
        ]);

        $summary = $this->app->make(ModelFabricPresetRules::class)->syncProvider($provider);

        $this->assertSame(0, $summary['created']);
        $this->assertSame(1, $summary['skipped_revoked']);
        $this->assertSame(0, AiModelEvidence::query()->where('ai_provider_id', $provider->id)->count());
    }

    public function test_expiring_non_revoked_rule_is_auto_renewed_within_threshold(): void
    {
        $provider = $this->provider('nvidia', 'https://integrate.api.nvidia.com/v1', ['meta/llama-3.3-70b-instruct']);
        $rule = AiModelRule::query()->create([
            'organization_id' => $this->org,
            'ai_provider_id' => $provider->id,
            'model_pattern' => 'meta/llama-3.3-70b*',
            'price_evidence_url' => 'https://build.nvidia.com/explore/discover',
            'price_evidence_note' => 'Official NVIDIA NIM free prototyping chat models.',
            'data_handling' => 'may_train',
            'capabilities' => ['chat'],
            'attested_by' => $this->owner->id,
            'attested_at' => now()->subDays(26),
            'expires_at' => now()->addDays(4),
        ]);

        $summary = $this->app->make(ModelFabricPresetRules::class)->syncProvider($provider);

        $this->assertSame(1, $summary['renewed']);
        $this->assertTrue($rule->refresh()->expires_at->greaterThan(now()->addDays(28)));
        $this->assertTrue($rule->expires_at->lessThanOrEqualTo(now()->addDays(30)->addMinute()));
    }

    public function test_non_allowlist_and_stale_providers_are_ignored(): void
    {
        $custom = $this->provider('custom', 'https://example.com/v1', ['llama-3.3-70b-versatile']);
        $stale = $this->provider('cohere', 'https://api.cohere.ai/compatibility/v1', ['command-r-plus-08-2024']);
        $stale->models_checked_at = now()->subHours(25);
        $stale->save();

        $service = $this->app->make(ModelFabricPresetRules::class);
        $this->assertSame(0, $service->syncProvider($custom)['created']);
        $this->assertSame(0, $service->syncProvider($stale)['created']);
        $this->assertSame(0, AiModelRule::query()->count());
    }

    public function test_auth_failure_alerts_never_expose_secrets(): void
    {
        $provider = $this->provider('mistral', 'https://api.mistral.ai/v1', []);
        $provider->health = 'auth_failed';
        $provider->last_error_code = 'http_401';
        $provider->save();

        $alerts = $this->app->make(ModelFabricPresetRules::class)->authFailureAlerts();

        $this->assertCount(1, $alerts);
        $this->assertSame('mistral', $alerts[0]['preset']);
        $this->assertSame('http_401', $alerts[0]['error_code']);
        $this->assertArrayNotHasKey('api_key', $alerts[0]);
    }

    public function test_refresh_command_auto_admit_flag_creates_rules_and_evidence(): void
    {
        $this->provider('groq', 'https://api.groq.com/openai/v1', ['llama-3.3-70b-versatile']);
        Http::fake([
            'api.groq.com/*' => Http::response(['data' => [
                ['id' => 'llama-3.3-70b-versatile'],
                ['id' => 'whisper-large-v3'],
            ]]),
        ]);

        $this->artisan('modelfabric:refresh', ['--auto-admit' => true])->assertSuccessful();

        $this->assertSame(1, AiModelRule::query()->count());
        $this->assertSame(
            ['llama-3.3-70b-versatile'],
            AiModelEvidence::query()->whereNull('revoked_at')->pluck('model_id')->all(),
        );
    }

    /** @param list<string> $models */
    private function provider(string $preset, string $baseUrl, array $models): AiProvider
    {
        return AiProvider::query()->create([
            'organization_id' => $this->org,
            'name' => ucfirst($preset).' Test',
            'preset' => $preset,
            'kind' => 'openai-compatible',
            'base_url' => $baseUrl,
            'api_key' => 'sk-test-secret-9876',
            'key_last4' => '9876',
            'enabled' => true,
            'free_only' => true,
            'health' => 'ok',
            'health_checked_at' => now(),
            'models_cache' => $models,
            'models_checked_at' => now(),
            'created_by' => $this->owner->id,
        ]);
    }
}
