<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AiModelEvidence;
use App\Models\AiModelRequest;
use App\Models\AiProvider;
use App\Services\AiProviders\EndpointGuard;
use App\Services\AiProviders\ModelFabricGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

final class ModelFabricStructuredOutputTest extends TestCase
{
    use RefreshDatabase;

    private string $org;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = (string) Str::uuid();
        DB::table('organizations')->insert([
            'id' => $this->org, 'name' => 'Structured Test',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->app->instance(EndpointGuard::class, new EndpointGuard(fn (): array => ['93.184.216.34']));
    }

    public function test_consent_and_official_provider_are_required_before_any_call(): void
    {
        $this->provider('groq', 'https://api.groq.com/openai/v1', 'groq-free');
        Http::fake();
        $this->assertSame('public_cloud_consent_required', $this->request(false)['error_code']);
        $this->assertSame('NO_FREE_ROUTE_AVAILABLE', $this->request(true)['error_code']);
        Http::assertNothingSent();
        $this->assertDatabaseCount('ai_model_requests', 0);
    }

    public function test_qualified_model_schema_and_pinned_zero_receipt_are_accepted(): void
    {
        $this->provider('openrouter', 'https://openrouter.ai/api/v1', 'vendor/draft:free');
        $this->fakeProvider(['id' => 'gen-abcdefghijklmno', 'choices' => [[
            'finish_reason' => 'stop', 'message' => ['content' => '{"name":"KMJ"}'],
        ]]]);
        $result = $this->request(true);
        $this->assertTrue($result['ok'], (string) ($result['error_code'] ?? ''));
        $this->assertSame('{"name":"KMJ"}', $result['content']);
        Http::assertSentCount(4);
        Http::assertSent(fn ($request): bool => str_ends_with($request->url(), '/chat/completions')
            && ($request->data()['response_format']['type'] ?? null) === 'json_schema'
            && ($request->data()['provider']['allow_fallbacks'] ?? null) === false
            && ($request->data()['provider']['max_price']['prompt'] ?? null) === 0);
        $this->assertSame(1, AiModelRequest::query()->where('outcome', 'ok')->count());
    }

    public function test_nonzero_underflow_cost_is_denied_without_provider_retry(): void
    {
        $this->provider('openrouter', 'https://openrouter.ai/api/v1', 'vendor/draft:free');
        $this->fakeProvider(['usage' => ['cost' => '1e-9999'], 'choices' => [[
            'finish_reason' => 'stop', 'message' => ['content' => '{"name":"Fake"}'],
        ]]]);
        $result = $this->request(true);
        $this->assertFalse($result['ok']);
        $this->assertSame('RESPONSE_COST_REPORTED_NONZERO', $result['error_code']);
        $this->assertSame(1, $result['attempts']);
        Http::assertSentCount(3);
        $this->assertSame(1, AiModelRequest::query()->where('outcome', 'failed')->count());
    }

    /** @return array<string, mixed> */
    private function request(bool $consent): array
    {
        return app(ModelFabricGateway::class)->complete(
            $this->org, [['role' => 'user', 'content' => 'Public product facts']],
            publicPromptsConfirmed: $consent, verifiedPublicCloudOnly: true,
            structuredSchema: ['type' => 'object', 'properties' => [
                'name' => ['type' => 'string'],
            ], 'required' => ['name']],
        );
    }

    /** @param array<string, mixed> $completion */
    private function fakeProvider(array $completion): void
    {
        $account = [
            'is_free_tier' => true, 'is_management_key' => false,
            'is_provisioning_key' => false,
            'free_model_daily_requests' => ['limit' => 50, 'used' => 1, 'remaining' => 49],
        ];
        foreach ([
            'usage', 'usage_daily', 'usage_weekly', 'usage_monthly',
            'byok_usage', 'byok_usage_daily', 'byok_usage_weekly', 'byok_usage_monthly',
        ] as $field) {
            $account[$field] = 0;
        }
        Http::fake([
            'openrouter.ai/api/v1/key' => Http::response(['data' => $account]),
            'openrouter.ai/api/v1/models*' => Http::response(['data' => [[
                'id' => 'vendor/draft:free', 'pricing' => ['prompt' => '0', 'completion' => '0'],
            ]]]),
            'openrouter.ai/api/v1/chat/completions' => Http::response($completion),
            'openrouter.ai/api/v1/generation*' => Http::response(['data' => [
                'id' => 'gen-abcdefghijklmno', 'total_cost' => '0',
                'usage' => '0', 'is_byok' => false,
            ]]),
        ]);
    }

    private function provider(string $preset, string $baseUrl, string $model): AiProvider
    {
        $provider = AiProvider::query()->create([
            'organization_id' => $this->org, 'name' => 'Free Cloud',
            'preset' => $preset, 'kind' => 'openai-compatible',
            'base_url' => $baseUrl, 'api_key' => 'test-only',
            'key_last4' => 'only', 'enabled' => true, 'free_only' => true,
            'health' => 'ok', 'models_checked_at' => now(),
            'models_cache' => [$model],
        ]);
        AiModelEvidence::query()->create([
            'organization_id' => $this->org,
            'ai_provider_id' => $provider->id, 'model_id' => $model,
            'price_evidence_url' => 'https://example.com/price',
            'price_evidence_note' => 'Verified free tier',
            'verified_at' => now(), 'expires_at' => now()->addDay(),
            'data_handling' => 'unknown', 'capabilities' => ['chat'],
            'cost_class' => 'free',
        ]);

        return $provider;
    }
}
