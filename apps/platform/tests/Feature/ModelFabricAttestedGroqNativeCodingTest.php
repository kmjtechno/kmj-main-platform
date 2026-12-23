<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AiModelEvidence;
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
        Config::set('ai_providers.native_coding_attested_groq_enabled', false);
        $this->org = (string) Str::uuid();
        DB::table('organizations')->insert([
            'id' => $this->org,
            'name' => 'Org',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->app->instance(EndpointGuard::class, new EndpointGuard(fn (): array => ['93.184.216.34']));
    }

    public function test_attested_groq_native_coding_is_disabled_by_default_and_makes_no_outbound_call(): void
    {
        $this->evidencedGroq('openai/gpt-oss-120b');
        Http::fake();
        $plain = $this->token();
        $body = ['messages' => [['role' => 'user', 'content' => 'patch']], 'max_tokens' => 1024];
        $digest = $this->requestDigest($plain, $body);

        $this->getJson('/api/modelfabric/v1/models', [
            'Authorization' => 'Bearer '.$plain,
            'X-ModelFabric-Policy' => 'strict-free-cloud',
            'X-ModelFabric-Request-Digest' => $digest,
        ])->assertOk()
            ->assertJsonPath('modelfabric.native_admission.admitted', false)
            ->assertJsonPath('modelfabric.native_admission.reason', 'NO_ADMITTED_FREE_NATIVE_CODING_ROUTE');

        Http::assertNothingSent();
    }

    public function test_opt_in_attested_free_groq_native_coding_succeeds_end_to_end(): void
    {
        Config::set('ai_providers.native_coding_attested_groq_enabled', true);
        $this->evidencedGroq('openai/gpt-oss-120b');
        $this->fakeGroq('openai/gpt-oss-120b', 'applied patch');
        $plain = $this->token();
        $body = ['messages' => [['role' => 'user', 'content' => 'patch']], 'max_tokens' => 1024];
        $digest = $this->requestDigest($plain, $body);

        $admission = $this->getJson('/api/modelfabric/v1/models', [
            'Authorization' => 'Bearer '.$plain,
            'X-ModelFabric-Policy' => 'strict-free-cloud',
            'X-ModelFabric-Request-Digest' => $digest,
        ])->assertOk()
            ->assertJsonPath('modelfabric.native_admission.admitted', true)
            ->assertJsonPath('modelfabric.native_admission.model', 'openai/gpt-oss-120b')
            ->assertJsonPath('modelfabric.native_admission.zero_cost_verification', 'owner_attested_free_tier_groq');

        $ticket = $admission->json('modelfabric.native_admission.ticket');
        $this->assertIsString($ticket);

        $this->postJson('/api/modelfabric/v1/chat/completions', $body, [
            'Authorization' => 'Bearer '.$plain,
            'X-ModelFabric-Policy' => 'strict-free-cloud',
            'X-ModelFabric-Admission-Ticket' => $ticket,
        ])->assertOk()
            ->assertJsonPath('model', 'openai/gpt-oss-120b')
            ->assertJsonPath('modelfabric.policy', 'strict-free-cloud')
            ->assertJsonPath('choices.0.message.content', 'applied patch');

        Http::assertSent(fn ($request): bool => $request->method() === 'POST'
            && $request->url() === 'https://api.groq.com/openai/v1/chat/completions'
            && $request['model'] === 'openai/gpt-oss-120b'
            && ! array_key_exists('provider', $request->data())
            && ! array_key_exists('usage', $request->data()));
    }

    public function test_openrouter_stays_primary_when_healthy_and_automatically_fails_over_to_attested_groq_when_unavailable(): void
    {
        Config::set('ai_providers.native_coding_attested_groq_enabled', true);
        $this->evidencedOpenRouter('vendor/model:free');
        $this->evidencedGroq('openai/gpt-oss-120b');
        $plain = $this->token();
        $body = ['messages' => [['role' => 'user', 'content' => 'patch']], 'max_tokens' => 1024];
        $digest = $this->requestDigest($plain, $body);

        // 1. OpenRouter healthy -> OpenRouter stays primary.
        $account = array_fill_keys(['usage', 'usage_daily', 'usage_weekly', 'usage_monthly', 'byok_usage', 'byok_usage_daily', 'byok_usage_weekly', 'byok_usage_monthly'], 0);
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
            'https://api.groq.com/openai/v1/models' => Http::response(['data' => [[
                'id' => 'openai/gpt-oss-120b',
                'active' => true,
            ]]], 200, ['x-ratelimit-remaining-requests' => '25']),
        ]);

        $this->getJson('/api/modelfabric/v1/models', [
            'Authorization' => 'Bearer '.$plain,
            'X-ModelFabric-Policy' => 'strict-free-cloud',
            'X-ModelFabric-Request-Digest' => $digest,
        ])->assertOk()
            ->assertJsonPath('modelfabric.native_admission.admitted', true)
            ->assertJsonPath('modelfabric.native_admission.model', 'vendor/model:free')
            ->assertJsonPath('modelfabric.native_admission.zero_cost_verification', 'openrouter_exact_zero_receipt');

        // 2. OpenRouter exhausted/rate-limited -> automatic failover to attested free Groq.
        Http::fake([
            'https://openrouter.ai/api/v1/key' => Http::response(['error' => 'rate_limited'], 429),
            'https://api.groq.com/openai/v1/models' => Http::response(['data' => [[
                'id' => 'openai/gpt-oss-120b',
                'active' => true,
            ]]], 200, ['x-ratelimit-remaining-requests' => '25']),
            'https://api.groq.com/openai/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => 'groq failover ok'], 'finish_reason' => 'stop']],
            ]),
        ]);

        $failover = $this->getJson('/api/modelfabric/v1/models', [
            'Authorization' => 'Bearer '.$plain,
            'X-ModelFabric-Policy' => 'strict-free-cloud',
            'X-ModelFabric-Request-Digest' => $digest,
        ])->assertOk()
            ->assertJsonPath('modelfabric.native_admission.admitted', true)
            ->assertJsonPath('modelfabric.native_admission.model', 'openai/gpt-oss-120b')
            ->assertJsonPath('modelfabric.native_admission.zero_cost_verification', 'owner_attested_free_tier_groq');

        $ticket = $failover->json('modelfabric.native_admission.ticket');
        $this->assertIsString($ticket);

        $this->postJson('/api/modelfabric/v1/chat/completions', $body, [
            'Authorization' => 'Bearer '.$plain,
            'X-ModelFabric-Policy' => 'strict-free-cloud',
            'X-ModelFabric-Admission-Ticket' => $ticket,
        ])->assertOk()
            ->assertJsonPath('model', 'openai/gpt-oss-120b')
            ->assertJsonPath('choices.0.message.content', 'groq failover ok');
    }

    public function test_attested_groq_fails_closed_when_model_is_inactive_or_quota_is_exhausted(): void
    {
        Config::set('ai_providers.native_coding_attested_groq_enabled', true);
        $this->evidencedGroq('openai/gpt-oss-120b');
        $plain = $this->token();
        $body = ['messages' => [['role' => 'user', 'content' => 'patch']], 'max_tokens' => 1024];
        $digest = $this->requestDigest($plain, $body);

        Http::fake([
            'https://api.groq.com/openai/v1/models' => Http::response(['data' => [[
                'id' => 'openai/gpt-oss-120b',
                'active' => false,
            ]]], 200, ['x-ratelimit-remaining-requests' => '25']),
        ]);

        $this->getJson('/api/modelfabric/v1/models', [
            'Authorization' => 'Bearer '.$plain,
            'X-ModelFabric-Policy' => 'strict-free-cloud',
            'X-ModelFabric-Request-Digest' => $digest,
        ])->assertOk()
            ->assertJsonPath('modelfabric.native_admission.admitted', false);

        Http::fake([
            'https://api.groq.com/openai/v1/models' => Http::response(['data' => [[
                'id' => 'openai/gpt-oss-120b',
                'active' => true,
            ]]], 200, ['x-ratelimit-remaining-requests' => '0']),
        ]);

        $this->getJson('/api/modelfabric/v1/models', [
            'Authorization' => 'Bearer '.$plain,
            'X-ModelFabric-Policy' => 'strict-free-cloud',
            'X-ModelFabric-Request-Digest' => $digest,
        ])->assertOk()
            ->assertJsonPath('modelfabric.native_admission.admitted', false);
    }

    public function test_attested_groq_rejects_missing_no_training_or_credit_limited_evidence_without_outbound_call(): void
    {
        Config::set('ai_providers.native_coding_attested_groq_enabled', true);
        $this->evidencedGroq('openai/gpt-oss-120b', 'unknown', 'free');
        Http::fake();
        $plain = $this->token();
        $body = ['messages' => [['role' => 'user', 'content' => 'patch']], 'max_tokens' => 1024];
        $digest = $this->requestDigest($plain, $body);

        $this->getJson('/api/modelfabric/v1/models', [
            'Authorization' => 'Bearer '.$plain,
            'X-ModelFabric-Policy' => 'strict-free-cloud',
            'X-ModelFabric-Request-Digest' => $digest,
        ])->assertOk()
            ->assertJsonPath('modelfabric.native_admission.admitted', false);

        AiModelEvidence::query()->firstOrFail()->update([
            'data_handling' => 'no-training-documented',
            'cost_class' => 'credit-limited',
            'credit_daily_cap' => 10,
        ]);

        $this->getJson('/api/modelfabric/v1/models', [
            'Authorization' => 'Bearer '.$plain,
            'X-ModelFabric-Policy' => 'strict-free-cloud',
            'X-ModelFabric-Request-Digest' => $digest,
        ])->assertOk()
            ->assertJsonPath('modelfabric.native_admission.admitted', false);

        Http::assertNothingSent();
    }

    public function test_attested_groq_rejects_incomplete_output_and_nonzero_reported_cost(): void
    {
        Config::set('ai_providers.native_coding_attested_groq_enabled', true);
        $this->evidencedGroq('openai/gpt-oss-120b');
        $plain = $this->token();
        $body = ['messages' => [['role' => 'user', 'content' => 'patch']], 'max_tokens' => 1024];
        $digest = $this->requestDigest($plain, $body);

        // Incomplete finish_reason => length must fail closed.
        $this->fakeGroq('openai/gpt-oss-120b', 'partial', 'length');
        $ticket = (string) $this->getJson('/api/modelfabric/v1/models', [
            'Authorization' => 'Bearer '.$plain,
            'X-ModelFabric-Policy' => 'strict-free-cloud',
            'X-ModelFabric-Request-Digest' => $digest,
        ])->assertOk()->json('modelfabric.native_admission.ticket');

        $this->postJson('/api/modelfabric/v1/chat/completions', $body, [
            'Authorization' => 'Bearer '.$plain,
            'X-ModelFabric-Policy' => 'strict-free-cloud',
            'X-ModelFabric-Admission-Ticket' => $ticket,
        ])->assertStatus(502)
            ->assertJsonPath('error.code', 'incomplete_coding_output');

        // Any nonzero usage.cost must fail closed.
        $this->fakeGroq('openai/gpt-oss-120b', 'do not apply', 'stop', '0.0001');
        $ticket2 = (string) $this->getJson('/api/modelfabric/v1/models', [
            'Authorization' => 'Bearer '.$plain,
            'X-ModelFabric-Policy' => 'strict-free-cloud',
            'X-ModelFabric-Request-Digest' => $digest,
        ])->assertOk()->json('modelfabric.native_admission.ticket');

        $this->postJson('/api/modelfabric/v1/chat/completions', $body, [
            'Authorization' => 'Bearer '.$plain,
            'X-ModelFabric-Policy' => 'strict-free-cloud',
            'X-ModelFabric-Admission-Ticket' => $ticket2,
        ])->assertStatus(502)
            ->assertJsonPath('error.code', 'RESPONSE_COST_REPORTED_NONZERO');
    }

    /** @param array<string, mixed> $body */
    private function requestDigest(string $plain, array $body): string
    {
        return hash('sha256', "https://kmjtechno.com/api/modelfabric/v1/chat/completions\n".$plain."\n".json_encode($body, JSON_THROW_ON_ERROR));
    }

    private function fakeGroq(string $model, string $content, string $finish = 'stop', string|int|null $reportedCost = null): void
    {
        $chatBody = [
            'choices' => [['message' => ['content' => $content], 'finish_reason' => $finish]],
        ];
        if ($reportedCost !== null) {
            $chatBody['usage'] = ['cost' => $reportedCost];
        }
        Http::fake([
            'https://api.groq.com/openai/v1/models' => Http::response(['data' => [[
                'id' => $model,
                'active' => true,
            ]]], 200, ['x-ratelimit-remaining-requests' => '25']),
            'https://api.groq.com/openai/v1/chat/completions' => Http::response($chatBody),
        ]);
    }

    /** @param array<string, mixed> $overrides */
    private function token(array $overrides = []): string
    {
        $plain = AiModelToken::PREFIX.Str::random(48);
        AiModelToken::query()->create($overrides + [
            'organization_id' => $this->org,
            'name' => 'worker',
            'token_hash' => AiModelToken::hash($plain),
            'token_prefix' => substr($plain, 0, 12),
            'private_source' => true,
            'expires_at' => now()->addDays(5),
        ]);

        return $plain;
    }

    private function evidencedGroq(string $model, string $handling = 'no-training-documented', string $costClass = 'free'): void
    {
        $provider = AiProvider::query()->create([
            'organization_id' => $this->org,
            'name' => 'Groq',
            'preset' => 'groq',
            'kind' => 'openai-compatible',
            'base_url' => 'https://api.groq.com/openai/v1',
            'api_key' => 'gsk-test-key-123456',
            'key_last4' => '3456',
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
            'cost_class' => $costClass,
            'price_evidence_url' => 'https://groq.com/pricing',
            'price_evidence_note' => 'Free tier attested by owner with no-training policy.',
            'verified_at' => now(),
            'expires_at' => now()->addDays(10),
            'data_handling' => $handling,
            'capabilities' => ['chat', 'code'],
        ]);
    }

    private function evidencedOpenRouter(string $model): void
    {
        $provider = AiProvider::query()->create([
            'organization_id' => $this->org,
            'name' => 'OpenRouter',
            'preset' => 'openrouter',
            'kind' => 'openai-compatible',
            'base_url' => 'https://openrouter.ai/api/v1',
            'api_key' => 'sk-or-test-key-123456',
            'key_last4' => '3456',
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
            'price_evidence_url' => 'https://openrouter.ai/pricing',
            'price_evidence_note' => 'Zero-cost free route with ZDR.',
            'verified_at' => now(),
            'expires_at' => now()->addDays(10),
            'data_handling' => 'no-training-documented',
            'capabilities' => ['chat', 'code'],
        ]);
    }
}
