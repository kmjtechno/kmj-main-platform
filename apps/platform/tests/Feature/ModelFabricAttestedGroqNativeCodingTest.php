<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AiModelEvidence;
use App\Models\AiModelRequest;
use App\Models\AiModelToken;
use App\Models\AiProvider;
use App\Services\AiProviders\EndpointGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

final class ModelFabricAttestedGroqNativeCodingTest extends TestCase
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

    public function test_groq_native_coding_remains_disabled_by_default(): void
    {
        $this->assertFalse((bool) Config::get('ai_providers.native_coding_attested_groq_enabled'));
        $this->seedAttestedGroq();
        Http::fake();

        $plain = $this->token();
        $body = $this->codingBody();
        $digest = $this->requestDigest($plain, $body);

        $this->getJson('/api/modelfabric/v1/models', [
            'Authorization' => 'Bearer '.$plain,
            'X-ModelFabric-Policy' => 'strict-free-cloud',
            'X-ModelFabric-Request-Digest' => $digest,
        ])->assertOk()->assertJsonPath('modelfabric.native_admission', null);

        Http::assertNothingSent();
    }

    public function test_openrouter_stays_primary_when_healthy_even_when_groq_is_enabled(): void
    {
        Config::set('ai_providers.native_coding_attested_groq_enabled', true);
        $this->seedOpenRouter(priority: 10);
        $this->seedAttestedGroq(priority: 20);

        $account = array_fill_keys([
            'usage', 'usage_daily', 'usage_weekly', 'usage_monthly',
            'byok_usage', 'byok_usage_daily', 'byok_usage_weekly', 'byok_usage_monthly',
        ], 0);

        Http::fake([
            'https://openrouter.ai/api/v1/key' => Http::response(['data' => $account + [
                'is_free_tier' => true,
                'is_management_key' => false,
                'is_provisioning_key' => false,
                'free_model_daily_requests' => ['limit' => 50, 'used' => 10, 'remaining' => 40],
            ]]),
            'https://openrouter.ai/api/v1/models*' => Http::response(['data' => [[
                'id' => 'vendor/model:free',
                'pricing' => ['prompt' => '0', 'completion' => '0', 'request' => '0'],
            ]]]),
            'https://openrouter.ai/api/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => 'FROM_OPENROUTER'], 'finish_reason' => 'stop']],
                'usage' => ['cost' => 0],
            ]),
            'https://api.groq.com/openai/v1/models/*' => Http::response([
                'id' => 'openai/gpt-oss-120b',
                'active' => true,
            ], 200, ['x-ratelimit-remaining-requests' => '120']),
            'https://api.groq.com/openai/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => 'FROM_GROQ'], 'finish_reason' => 'stop']],
            ]),
        ]);

        $plain = $this->token();
        $body = $this->codingBody();
        $ticket = $this->requestNativeTicket($plain, $body);

        $this->postJson('/api/modelfabric/v1/chat/completions', $body, [
            'Authorization' => 'Bearer '.$plain,
            'X-ModelFabric-Policy' => 'strict-free-cloud',
            'X-ModelFabric-Native-Ticket' => $ticket,
        ])->assertOk()->assertJsonPath('choices.0.message.content', 'FROM_OPENROUTER');

        Http::assertNotSent(fn ($request): bool => str_starts_with($request->url(), 'https://api.groq.com/'));
    }

    public function test_automatically_fails_over_to_attested_groq_when_openrouter_is_rate_limited(): void
    {
        Config::set('ai_providers.native_coding_attested_groq_enabled', true);
        $this->seedOpenRouter(priority: 10, overrides: ['cooldown_until' => now()->addMinutes(10)]);
        $this->seedAttestedGroq(priority: 20);

        Http::fake([
            'https://api.groq.com/openai/v1/models/*' => Http::response([
                'id' => 'openai/gpt-oss-120b',
                'active' => true,
            ], 200, ['x-ratelimit-remaining-requests' => '120']),
            'https://api.groq.com/openai/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => 'FROM_ATTESTED_GROQ'], 'finish_reason' => 'stop']],
            ]),
        ]);

        $plain = $this->token();
        $body = $this->codingBody();
        $digest = $this->requestDigest($plain, $body);

        $modelsResponse = $this->getJson('/api/modelfabric/v1/models', [
            'Authorization' => 'Bearer '.$plain,
            'X-ModelFabric-Policy' => 'strict-free-cloud',
            'X-ModelFabric-Request-Digest' => $digest,
        ])->assertOk()
            ->assertJsonPath('modelfabric.native_admission.source', 'kmj_native_provider_admission')
            ->assertJsonPath('modelfabric.native_admission.route_kind', 'verified-free-cloud')
            ->assertJsonPath('modelfabric.native_admission.account_no_charge_verified', true)
            ->assertJsonPath('modelfabric.native_admission.exact_route_binding_verified', true)
            ->assertJsonPath('modelfabric.native_admission.no_paid_fallback', true)
            ->assertJsonPath('modelfabric.native_admission.request_digest', $digest)
            ->assertJsonPath('modelfabric.native_admission.requests_remaining', 120);

        $ticket = $modelsResponse->json('modelfabric.native_admission.ticket');
        $this->assertIsString($ticket);

        $this->postJson('/api/modelfabric/v1/chat/completions', $body, [
            'Authorization' => 'Bearer '.$plain,
            'X-ModelFabric-Policy' => 'strict-free-cloud',
            'X-ModelFabric-Native-Ticket' => $ticket,
        ])->assertOk()->assertJsonPath('choices.0.message.content', 'FROM_ATTESTED_GROQ');

        Http::assertNotSent(fn ($request): bool => str_starts_with($request->url(), 'https://openrouter.ai/'));
    }

    public function test_attested_groq_fails_closed_when_model_is_inactive(): void
    {
        Config::set('ai_providers.native_coding_attested_groq_enabled', true);
        $this->seedAttestedGroq();

        Http::fake([
            'https://api.groq.com/openai/v1/models/*' => Http::response([
                'id' => 'openai/gpt-oss-120b',
                'active' => false,
            ], 200, ['x-ratelimit-remaining-requests' => '120']),
        ]);

        $plain = $this->token();
        $body = $this->codingBody();
        $digest = $this->requestDigest($plain, $body);

        $this->getJson('/api/modelfabric/v1/models', [
            'Authorization' => 'Bearer '.$plain,
            'X-ModelFabric-Policy' => 'strict-free-cloud',
            'X-ModelFabric-Request-Digest' => $digest,
        ])->assertOk()->assertJsonPath('modelfabric.native_admission', null);
    }

    public function test_attested_groq_fails_closed_when_quota_is_exhausted(): void
    {
        Config::set('ai_providers.native_coding_attested_groq_enabled', true);
        $this->seedAttestedGroq();

        Http::fake([
            'https://api.groq.com/openai/v1/models/*' => Http::response([
                'id' => 'openai/gpt-oss-120b',
                'active' => true,
            ], 200, ['x-ratelimit-remaining-requests' => '0']),
        ]);

        $plain = $this->token();
        $body = $this->codingBody();
        $digest = $this->requestDigest($plain, $body);

        $this->getJson('/api/modelfabric/v1/models', [
            'Authorization' => 'Bearer '.$plain,
            'X-ModelFabric-Policy' => 'strict-free-cloud',
            'X-ModelFabric-Request-Digest' => $digest,
        ])->assertOk()->assertJsonPath('modelfabric.native_admission', null);
    }

    public function test_attested_groq_rejects_incomplete_output(): void
    {
        Config::set('ai_providers.native_coding_attested_groq_enabled', true);
        $this->seedAttestedGroq();

        Http::fake([
            'https://api.groq.com/openai/v1/models/*' => Http::response([
                'id' => 'openai/gpt-oss-120b',
                'active' => true,
            ], 200, ['x-ratelimit-remaining-requests' => '50']),
            'https://api.groq.com/openai/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => 'partial'], 'finish_reason' => 'length']],
            ]),
        ]);

        $plain = $this->token();
        $body = $this->codingBody();
        $ticket = $this->requestNativeTicket($plain, $body);

        $this->postJson('/api/modelfabric/v1/chat/completions', $body, [
            'Authorization' => 'Bearer '.$plain,
            'X-ModelFabric-Policy' => 'strict-free-cloud',
            'X-ModelFabric-Native-Ticket' => $ticket,
        ])->assertStatus(503);

        $logged = AiModelRequest::query()->latest('id')->first();
        $this->assertNotNull($logged);
        $this->assertSame('incomplete_coding_output', $logged->error_code);
    }

    public function test_attested_groq_rejects_nonzero_reported_cost(): void
    {
        Config::set('ai_providers.native_coding_attested_groq_enabled', true);
        $this->seedAttestedGroq();

        Http::fake([
            'https://api.groq.com/openai/v1/models/*' => Http::response([
                'id' => 'openai/gpt-oss-120b',
                'active' => true,
            ], 200, ['x-ratelimit-remaining-requests' => '50']),
            'https://api.groq.com/openai/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => 'OK'], 'finish_reason' => 'stop']],
                'usage' => ['cost' => 0.002],
            ]),
        ]);

        $plain = $this->token();
        $body = $this->codingBody();
        $ticket = $this->requestNativeTicket($plain, $body);

        $this->postJson('/api/modelfabric/v1/chat/completions', $body, [
            'Authorization' => 'Bearer '.$plain,
            'X-ModelFabric-Policy' => 'strict-free-cloud',
            'X-ModelFabric-Native-Ticket' => $ticket,
        ])->assertStatus(503);

        $logged = AiModelRequest::query()->latest('id')->first();
        $this->assertNotNull($logged);
        $this->assertSame('RESPONSE_COST_REPORTED_NONZERO', $logged->error_code);
    }

    /** @return array<string, mixed> */
    private function codingBody(): array
    {
        return [
            'model' => 'modelfabric-auto',
            'messages' => [['role' => 'user', 'content' => 'Reply OK']],
            'max_tokens' => 64,
        ];
    }

    /** @param array<string, mixed> $body */
    private function requestDigest(string $plain, array $body): string
    {
        return hash(
            'sha256',
            "https://kmjtechno.com/api/modelfabric/v1/chat/completions\n".$plain."\n".json_encode($body, JSON_THROW_ON_ERROR),
        );
    }

    /** @param array<string, mixed> $body */
    private function requestNativeTicket(string $plain, array $body): string
    {
        $digest = $this->requestDigest($plain, $body);
        $response = $this->getJson('/api/modelfabric/v1/models', [
            'Authorization' => 'Bearer '.$plain,
            'X-ModelFabric-Policy' => 'strict-free-cloud',
            'X-ModelFabric-Request-Digest' => $digest,
        ])->assertOk()->assertJsonPath('modelfabric.native_admission.request_digest', $digest);

        $ticket = $response->json('modelfabric.native_admission.ticket');
        $this->assertIsString($ticket);

        return $ticket;
    }

    private function token(): string
    {
        $plain = AiModelToken::PREFIX.Str::random(48);
        AiModelToken::query()->create([
            'organization_id' => $this->org,
            'name' => 'worker',
            'token_hash' => AiModelToken::hash($plain),
            'token_prefix' => substr($plain, 0, 12),
            'private_source' => true,
            'expires_at' => now()->addDays(5),
        ]);

        return $plain;
    }

    /** @param array<string, mixed> $overrides */
    private function seedOpenRouter(int $priority = 10, array $overrides = []): void
    {
        $provider = AiProvider::query()->create($overrides + [
            'organization_id' => $this->org,
            'name' => 'OpenRouter',
            'preset' => 'openrouter',
            'kind' => 'openai-compatible',
            'base_url' => 'https://openrouter.ai/api/v1',
            'api_key' => 'sk-or-v1-test-key-1234',
            'key_last4' => '1234',
            'enabled' => true,
            'free_only' => true,
            'cost_class' => 'free',
            'priority' => $priority,
            'health' => 'ok',
            'health_checked_at' => now(),
            'models_cache' => ['vendor/model:free'],
            'models_checked_at' => now(),
        ]);

        AiModelEvidence::query()->create([
            'organization_id' => $this->org,
            'ai_provider_id' => $provider->id,
            'model_id' => 'vendor/model:free',
            'price_evidence_url' => 'https://openrouter.ai/models',
            'price_evidence_note' => 'Free tier OpenRouter coding model.',
            'verified_at' => now(),
            'expires_at' => now()->addDays(10),
            'data_handling' => 'no-training-documented',
            'capabilities' => ['chat', 'code'],
        ]);
    }

    /** @param array<string, mixed> $overrides */
    private function seedAttestedGroq(int $priority = 20, array $overrides = []): void
    {
        $provider = AiProvider::query()->create($overrides + [
            'organization_id' => $this->org,
            'name' => 'Groq',
            'preset' => 'groq',
            'kind' => 'openai-compatible',
            'base_url' => 'https://api.groq.com/openai/v1',
            'api_key' => 'gsk-test-key-5678',
            'key_last4' => '5678',
            'enabled' => true,
            'free_only' => true,
            'cost_class' => 'free',
            'priority' => $priority,
            'health' => 'ok',
            'health_checked_at' => now(),
            'models_cache' => ['openai/gpt-oss-120b'],
            'models_checked_at' => now(),
        ]);

        AiModelEvidence::query()->create([
            'organization_id' => $this->org,
            'ai_provider_id' => $provider->id,
            'model_id' => 'openai/gpt-oss-120b',
            'price_evidence_url' => 'https://groq.com/pricing',
            'price_evidence_note' => 'Owner attested free-tier Groq coding model.',
            'verified_at' => now(),
            'expires_at' => now()->addDays(10),
            'data_handling' => 'no-training-documented',
            'capabilities' => ['chat', 'code'],
        ]);
    }
}
