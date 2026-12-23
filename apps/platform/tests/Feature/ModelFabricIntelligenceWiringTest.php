<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AiModelEvidence;
use App\Models\AiProvider;
use App\Services\AiProviders\CooldownProbeService;
use App\Services\AiProviders\EndpointGuard;
use App\Services\AiProviders\ModelFabricGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

final class ModelFabricIntelligenceWiringTest extends TestCase
{
    use RefreshDatabase;

    private string $org;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->org = (string) Str::uuid();
        DB::table('organizations')->insert([
            'id' => $this->org,
            'name' => 'Org',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->app->instance(EndpointGuard::class, new EndpointGuard(fn (): array => ['93.184.216.34']));
    }

    public function test_retry_hint_tracker_emits_soonest_delay_across_rate_limited_chain(): void
    {
        $this->seedProvider('OpenRouter', 'openrouter', 'https://openrouter.ai/api/v1', 'vendor/alpha:free', 10);
        $this->seedProvider('Groq', 'groq', 'https://api.groq.com/openai/v1', 'openai/gpt-oss-120b', 20);

        Http::fake([
            'https://openrouter.ai/api/v1/chat/completions' => Http::response(['error' => 'rate limited'], 429, ['Retry-After' => '45']),
            'https://api.groq.com/openai/v1/chat/completions' => Http::response(['error' => 'rate limited'], 429, ['Retry-After' => '15']),
        ]);

        $gateway = app(ModelFabricGateway::class);
        $res = $gateway->complete(
            $this->org,
            [['role' => 'user', 'content' => 'Hello']],
            publicPromptsConfirmed: true,
        );

        $this->assertFalse($res['ok']);
        $this->assertSame(15, $res['retry_after_seconds'] ?? null);
    }

    public function test_retry_hint_tracker_omits_retry_after_on_mixed_errors(): void
    {
        $this->seedProvider('OpenRouter', 'openrouter', 'https://openrouter.ai/api/v1', 'vendor/alpha:free', 10);
        $this->seedProvider('Groq', 'groq', 'https://api.groq.com/openai/v1', 'openai/gpt-oss-120b', 20);

        Http::fake([
            'https://openrouter.ai/api/v1/chat/completions' => Http::response(['error' => 'unavailable'], 503),
            'https://api.groq.com/openai/v1/chat/completions' => Http::response(['error' => 'rate limited'], 429, ['Retry-After' => '30']),
        ]);

        $gateway = app(ModelFabricGateway::class);
        $mixed = $gateway->complete(
            $this->org,
            [['role' => 'user', 'content' => 'Hello again']],
            publicPromptsConfirmed: true,
        );

        $this->assertFalse($mixed['ok']);
        $this->assertArrayNotHasKey('retry_after_seconds', $mixed);
    }

    public function test_tool_call_rescue_rescues_xml_dialect_and_fails_over_on_dead_turn(): void
    {
        $this->seedProvider('OpenRouter', 'openrouter', 'https://openrouter.ai/api/v1', 'vendor/alpha:free', 10);
        $this->seedProvider('Groq', 'groq', 'https://api.groq.com/openai/v1', 'openai/gpt-oss-120b', 20);

        // First route emits malformed XML (dead_turn); gateway fails over to second route which emits valid XML.
        Http::fake([
            'https://openrouter.ai/api/v1/chat/completions' => Http::response([
                'choices' => [[
                    'message' => ['content' => '<tool_call>{"name":"unknown_tool","arguments":{}}</tool_call>'],
                    'finish_reason' => 'stop',
                ]],
            ]),
            'https://api.groq.com/openai/v1/chat/completions' => Http::response([
                'choices' => [[
                    'message' => ['content' => '<tool_call>{"name":"read_file","arguments":{"path":"README.md"}}</tool_call>'],
                    'finish_reason' => 'stop',
                ]],
            ]),
        ]);

        $gateway = app(ModelFabricGateway::class);
        $res = $gateway->complete(
            $this->org,
            [['role' => 'user', 'content' => 'Read README.md']],
            publicPromptsConfirmed: true,
            allowedToolNames: ['read_file'],
        );

        $this->assertTrue($res['ok']);
        $this->assertSame('Groq', $res['provider']);
        $this->assertSame(2, $res['attempts']);
        $this->assertSame('xml_tool_call', $res['tool_call_dialect'] ?? null);
        $this->assertCount(1, $res['tool_calls'] ?? []);
        $this->assertSame('read_file', $res['tool_calls'][0]['function']['name'] ?? null);
    }

    public function test_probe_cooldowns_command_recovers_heuristic_cooldown_and_skips_authoritative(): void
    {
        $heuristic = $this->seedProvider('OpenRouter', 'openrouter', 'https://openrouter.ai/api/v1', 'vendor/alpha:free', 10);
        $authoritative = $this->seedProvider('Groq', 'groq', 'https://api.groq.com/openai/v1', 'openai/gpt-oss-120b', 20);

        Http::fake([
            'https://openrouter.ai/api/v1/chat/completions' => Http::response(['error' => 'upstream down'], 503),
            'https://api.groq.com/openai/v1/chat/completions' => Http::response(['error' => 'rate limited'], 429, ['Retry-After' => '120']),
            'https://openrouter.ai/api/v1/models*' => Http::response(['data' => [['id' => 'vendor/alpha:free']]], 200),
            'https://api.groq.com/openai/v1/models*' => Http::response(['data' => [['id' => 'openai/gpt-oss-120b']]], 200),
        ]);

        $gateway = app(ModelFabricGateway::class);
        $gateway->complete($this->org, [['role' => 'user', 'content' => 'Trigger cooldowns']], publicPromptsConfirmed: true);

        $this->assertNotNull(ModelFabricGateway::coolingUntil($heuristic->id));
        $this->assertFalse(CooldownProbeService::isAuthoritativeCooldown($heuristic->id));

        $this->assertNotNull(ModelFabricGateway::coolingUntil($authoritative->id));
        $this->assertTrue(CooldownProbeService::isAuthoritativeCooldown($authoritative->id));

        $exitCode = Artisan::call('modelfabric:probe-cooldowns');
        $this->assertSame(0, $exitCode);

        $this->assertNull(ModelFabricGateway::coolingUntil($heuristic->id));
        $this->assertNotNull(ModelFabricGateway::coolingUntil($authoritative->id));
    }

    public function test_gateway_degradation_status_tracks_sustained_unhealthy_provider_ratio(): void
    {
        $p1 = $this->seedProvider('OpenRouter', 'openrouter', 'https://openrouter.ai/api/v1', 'vendor/alpha:free', 10);
        $p2 = $this->seedProvider('Groq', 'groq', 'https://api.groq.com/openai/v1', 'openai/gpt-oss-120b', 20);
        $this->seedProvider('Cerebras', 'cerebras', 'https://api.cerebras.ai/v1', 'llama-3.3-70b', 30);

        Cache::put('modelfabric:cooldown:'.$p1->id, now()->getTimestamp() + 300, 300);
        Cache::put('modelfabric:cooldown:'.$p2->id, now()->getTimestamp() + 300, 300);

        $gateway = app(ModelFabricGateway::class);
        $t0 = now()->getTimestamp();

        $first = $gateway->degradationStatus($this->org, $t0);
        $this->assertSame('normal', $first['state']);
        $this->assertSame(1, $first['healthy_providers']);
        $this->assertSame(3, $first['total_providers']);

        $afterGrace = $gateway->degradationStatus($this->org, $t0 + 65);
        $this->assertSame('degraded', $afterGrace['state']);
    }

    private function seedProvider(string $name, string $preset, string $baseUrl, string $model, int $priority): AiProvider
    {
        $provider = AiProvider::query()->create([
            'organization_id' => $this->org,
            'name' => $name,
            'preset' => $preset,
            'kind' => 'openai-compatible',
            'base_url' => $baseUrl,
            'api_key' => 'test-key-'.Str::random(8),
            'key_last4' => '1234',
            'priority' => $priority,
            'enabled' => true,
            'free_only' => true,
            'health' => 'ok',
            'health_checked_at' => now(),
            'models_cache' => [$model],
            'models_checked_at' => now(),
        ]);

        AiModelEvidence::query()->create([
            'organization_id' => $this->org,
            'ai_provider_id' => $provider->id,
            'model_id' => $model,
            'cost_class' => 'free',
            'price_evidence_url' => $baseUrl.'/models',
            'price_evidence_note' => 'Verified free tier model.',
            'verified_at' => now(),
            'expires_at' => now()->addDays(10),
            'data_handling' => 'no-training-documented',
            'capabilities' => ['chat', 'code'],
        ]);

        return $provider;
    }
}
