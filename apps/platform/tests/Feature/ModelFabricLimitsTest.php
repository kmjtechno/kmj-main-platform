<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AiModelEvidence;
use App\Models\AiModelRequest;
use App\Models\AiProvider;
use App\Models\User;
use App\Services\AiProviders\EndpointGuard;
use App\Services\AiProviders\ModelFabricGateway;
use App\Services\AiProviders\ModelFabricOwnerQuota;
use App\Services\AiProviders\OpenAiCompatibleAdapter;
use App\Services\AiProviders\OpenRouterThrottle;
use App\Services\AiProviders\ResolvesAiProviderScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Support\FakeAiProviderScope;
use Tests\TestCase;

final class ModelFabricLimitsTest extends TestCase
{
    use RefreshDatabase;

    private string $org;

    private User $owner;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->org = (string) Str::uuid();
        DB::table('organizations')->insert(['id' => $this->org, 'name' => 'Org', 'created_at' => now(), 'updated_at' => now()]);
        $this->app->instance(EndpointGuard::class, new EndpointGuard(fn (): array => ['93.184.216.34']));
        $this->owner = $this->platformOwner();
        $this->member = $this->platformOwner();
        $this->app->instance(ResolvesAiProviderScope::class, new FakeAiProviderScope([
            $this->owner->id => ['organization_id' => $this->org, 'can_manage' => true],
            $this->member->id => ['organization_id' => $this->org, 'can_manage' => false],
        ]));
    }

    public function test_provider_at_its_daily_cap_is_skipped_and_work_shifts_to_the_next_provider(): void
    {
        $groq = $this->provider('groq', 'A Groq', 'https://api.groq.com/openai/v1', 'llama-free');
        $this->provider('gemini', 'B Gemini', 'https://generativelanguage.googleapis.com/v1beta/openai', 'gemini-free');
        $groq->daily_request_cap = 2;
        $groq->save();
        foreach ([1, 2] as $_) {
            AiModelRequest::query()->create(['organization_id' => $this->org, 'ai_provider_id' => $groq->id, 'model_id' => 'llama-free', 'outcome' => 'ok', 'latency_ms' => 5]);
        }
        Http::fake([
            'api.groq.com/*' => Http::response(['choices' => [['message' => ['content' => 'groq']]]], 200),
            'generativelanguage.googleapis.com/*' => Http::response(['choices' => [['message' => ['content' => 'gemini']]]], 200),
        ]);

        $result = app(ModelFabricGateway::class)->complete($this->org, [['role' => 'user', 'content' => 'hi']]);

        $this->assertSame('gemini', $result['content']);
        Http::assertNotSent(fn ($request): bool => str_contains((string) $request->url(), 'api.groq.com'));
    }

    public function test_recent_burst_shifts_new_work_before_eighty_percent_without_blocking_the_provider(): void
    {
        $groq = $this->provider('groq', 'A Groq', 'https://api.groq.com/openai/v1', 'llama-free');
        $this->provider('gemini', 'B Gemini', 'https://generativelanguage.googleapis.com/v1beta/openai', 'gemini-free');
        $groq->monthly_request_cap = 10;
        $groq->save();
        foreach ([1, 2, 3, 4] as $_) {
            AiModelRequest::query()->create(['organization_id' => $this->org, 'ai_provider_id' => $groq->id, 'model_id' => 'llama-free', 'outcome' => 'ok', 'latency_ms' => 5]);
        }
        $usage = ModelFabricOwnerQuota::usage($this->org, $groq->id);
        $pressure = ModelFabricOwnerQuota::pressure($groq, $usage[$groq->id]);
        $this->assertTrue($pressure['near']);
        $this->assertNull($pressure['exhausted']);
        Http::fake([
            'api.groq.com/*' => Http::response(['choices' => [['message' => ['content' => 'groq']]]], 200),
            'generativelanguage.googleapis.com/*' => Http::response(['choices' => [['message' => ['content' => 'gemini']]]], 200),
        ]);

        $result = app(ModelFabricGateway::class)->complete($this->org, [['role' => 'user', 'content' => 'hi']]);

        $this->assertSame('gemini', $result['content']);
        Http::assertNotSent(fn ($request): bool => str_contains((string) $request->url(), 'api.groq.com'));
        $this->travel(6)->minutes();
        $usage = ModelFabricOwnerQuota::usage($this->org, $groq->id);
        $this->assertFalse(ModelFabricOwnerQuota::pressure($groq, $usage[$groq->id])['near']);
    }

    public function test_token_headroom_moves_a_large_request_off_the_sticky_route(): void
    {
        $first = $this->provider('groq', 'A Groq', 'https://api.groq.com/openai/v1', 'same-model');
        $this->provider('gemini', 'B Gemini', 'https://generativelanguage.googleapis.com/v1beta/openai', 'same-model');
        $first->priority = 1;
        $first->save();
        Http::fake([
            'api.groq.com/*' => Http::response(['choices' => [['message' => ['content' => 'first']]]], 200, ['x-ratelimit-remaining-tokens' => '3000']),
            'generativelanguage.googleapis.com/*' => Http::response(['choices' => [['message' => ['content' => 'second']]]], 200),
        ]);
        $gateway = app(ModelFabricGateway::class);
        $small = [['role' => 'user', 'content' => 'Hi']];
        $large = [['role' => 'user', 'content' => str_repeat('a', 3500)]];
        $this->assertSame('first', $gateway->complete($this->org, $small, sessionKey: 'burst')['content']);
        $this->assertSame('second', $gateway->complete($this->org, $large, sessionKey: 'burst')['content']);
        Http::assertSentCount(2);
    }

    public function test_only_capped_provider_left_means_daily_cap_reached_and_no_call(): void
    {
        $groq = $this->provider('groq', 'Groq', 'https://api.groq.com/openai/v1', 'llama-free');
        $groq->daily_request_cap = 1;
        $groq->save();
        AiModelRequest::query()->create(['organization_id' => $this->org, 'ai_provider_id' => $groq->id, 'model_id' => 'llama-free', 'outcome' => 'ok', 'latency_ms' => 5]);
        Http::fake();

        $result = app(ModelFabricGateway::class)->complete($this->org, [['role' => 'user', 'content' => 'hi']]);

        $this->assertFalse($result['ok']);
        $this->assertSame('daily_cap_reached', $result['error_code']);
        Http::assertNothingSent();
    }

    public function test_lower_priority_number_is_preferred_when_task_fit_is_equal(): void
    {
        $a = $this->provider('groq', 'A Groq', 'https://api.groq.com/openai/v1', 'same-model');
        $b = $this->provider('gemini', 'B Gemini', 'https://generativelanguage.googleapis.com/v1beta/openai', 'same-model');
        $b->priority = 10;
        $b->save();
        $a->priority = 200;
        $a->save();
        Http::fake([
            'api.groq.com/*' => Http::response(['choices' => [['message' => ['content' => 'groq']]]], 200),
            'generativelanguage.googleapis.com/*' => Http::response(['choices' => [['message' => ['content' => 'gemini']]]], 200),
        ]);

        $result = app(ModelFabricGateway::class)->complete($this->org, [['role' => 'user', 'content' => 'hi']]);

        $this->assertSame('B Gemini', $result['provider']);
    }

    public function test_owner_can_explicitly_verify_one_public_inference_without_bypassing_quota(): void
    {
        $provider = $this->provider('groq', 'Groq', 'https://api.groq.com/openai/v1', 'llama-free');
        $url = '/operator/modelfabric/providers/'.$provider->id.'/inference-check';
        Http::fake(['api.groq.com/*' => Http::response(['choices' => [['message' => ['content' => 'KMJ-OK']]]], 200)]);

        $this->confirmed($this->owner)->post($url)->assertSessionHasErrors('public_prompts_confirmed');
        $this->confirmed($this->member)->post($url, ['public_prompts_confirmed' => true])->assertForbidden();
        Http::assertNothingSent();

        $this->confirmed($this->owner)->post($url, ['public_prompts_confirmed' => true])
            ->assertSessionHasNoErrors()->assertSessionHas('status');
        Http::assertSentCount(1);
        Http::assertSent(fn ($request): bool => str_contains((string) $request->body(), 'Reply with KMJ-OK.')
            && ! str_contains((string) $request->body(), 'private-source'));
        $this->assertSame(1, AiModelRequest::query()->where('outcome', 'ok')->count());

        $provider->daily_request_cap = 1;
        $provider->save();
        $this->confirmed($this->owner)->post($url, ['public_prompts_confirmed' => true])
            ->assertSessionHasErrors('provider');
        Http::assertSentCount(1);
    }

    public function test_synthetic_inference_does_not_claim_success_for_unrelated_provider_output(): void
    {
        $provider = $this->provider('groq', 'Groq', 'https://api.groq.com/openai/v1', 'llama-free');
        Http::fake(['api.groq.com/*' => Http::response([
            'choices' => [['message' => ['content' => 'I will think through the prompt instead of giving the sentinel'], 'finish_reason' => 'stop']],
        ], 200)]);

        $this->confirmed($this->owner)->post('/operator/modelfabric/providers/'.$provider->id.'/inference-check', [
            'public_prompts_confirmed' => true,
        ])->assertSessionHasErrors('provider');
        Http::assertSentCount(1);
        $this->assertSame(1, AiModelRequest::query()->where('outcome', 'ok')->count());
    }

    public function test_owner_manager_can_save_limits_and_members_cannot(): void
    {
        $provider = $this->provider('groq', 'Groq', 'https://api.groq.com/openai/v1', 'llama-free');

        $this->confirmed($this->member)->patch('/operator/modelfabric/providers/'.$provider->id, ['priority' => 50, 'daily_request_cap' => 100])->assertForbidden();
        $this->confirmed($this->owner)->patch('/operator/modelfabric/providers/'.$provider->id, ['priority' => 50, 'daily_request_cap' => 100])->assertSessionHasNoErrors();

        $fresh = $provider->fresh();
        $this->assertSame(50, (int) $fresh?->priority);
        $this->assertSame(100, (int) $fresh?->daily_request_cap);
        $this->confirmed($this->owner)->patch('/operator/modelfabric/providers/'.$provider->id, ['priority' => 0])->assertSessionHasErrors('priority');
    }

    public function test_hourly_pressure_overrides_sticky_route_and_preserves_every_message(): void
    {
        $this->freezeTime();
        $first = $this->provider('groq', 'A Groq', 'https://api.groq.com/openai/v1', 'same-model');
        $second = $this->provider('gemini', 'B Gemini', 'https://generativelanguage.googleapis.com/v1beta/openai', 'same-model');
        $first->hourly_request_cap = 5;
        $first->priority = 1;
        $first->save();
        $messages = [
            ['role' => 'system', 'content' => 'Preserve the selected task.'],
            ['role' => 'user', 'content' => 'Earlier requirement'],
            ['role' => 'assistant', 'content' => 'Understood'],
            ['role' => 'user', 'content' => 'Continue with the same context'],
        ];
        Http::fake([
            'api.groq.com/*' => Http::response(['choices' => [['message' => ['content' => 'first']]]], 200),
            'generativelanguage.googleapis.com/*' => Http::response(['choices' => [['message' => ['content' => 'second']]]], 200),
        ]);
        $gateway = app(ModelFabricGateway::class);
        $this->assertSame('first', $gateway->complete($this->org, $messages, sessionKey: 'same-session')['content']);
        for ($i = 0; $i < 3; $i++) {
            AiModelRequest::query()->create(['organization_id' => $this->org, 'ai_provider_id' => $first->id, 'model_id' => 'same-model', 'outcome' => 'failed', 'latency_ms' => 0]);
        }

        $result = $gateway->complete($this->org, $messages, sessionKey: 'same-session');

        $this->assertSame($second->name, $result['provider']);
        Http::assertSent(fn ($request): bool => str_contains((string) $request->url(), 'generativelanguage.googleapis.com') && $request['messages'] === $messages);
        Http::assertSentCount(2);
    }

    public function test_monthly_cap_counts_failed_attempts_and_native_preflight_denies_exhausted_route(): void
    {
        $provider = $this->provider('groq', 'Groq', 'https://api.groq.com/openai/v1', 'llama-free');
        $provider->monthly_request_cap = 1;
        $provider->save();
        AiModelRequest::query()->create(['organization_id' => $this->org, 'ai_provider_id' => $provider->id, 'model_id' => 'llama-free', 'outcome' => 'failed', 'latency_ms' => 0]);
        Http::fake();

        $gateway = app(ModelFabricGateway::class);
        $this->assertFalse($gateway->nativePreflightAllowed($provider, 'llama-free'));
        $result = $gateway->complete($this->org, [['role' => 'user', 'content' => 'hi']]);
        $this->assertSame('monthly_cap_reached', $result['error_code']);
        Http::assertNothingSent();
    }

    public function test_rolling_hour_and_utc_month_budgets_expire_independently(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 00:30:00', 'UTC'));
        $provider = $this->provider('groq', 'Groq', 'https://api.groq.com/openai/v1', 'llama-free');
        $provider->hourly_request_cap = 1;
        $provider->monthly_request_cap = 1;
        $provider->save();
        AiModelRequest::query()->create([
            'organization_id' => $this->org,
            'ai_provider_id' => $provider->id,
            'model_id' => 'llama-free',
            'outcome' => 'failed',
            'latency_ms' => 0,
            'created_at' => now()->subMinutes(45),
        ]);
        $gateway = app(ModelFabricGateway::class);
        $this->assertFalse($gateway->nativePreflightAllowed($provider, 'llama-free'));

        $this->travel(16)->minutes();
        $this->assertTrue($gateway->nativePreflightAllowed($provider, 'llama-free'));
        Http::fake(['api.groq.com/*' => Http::response(['choices' => [['message' => ['content' => 'ok']]]], 200)]);
        $this->assertTrue($gateway->complete($this->org, [['role' => 'user', 'content' => 'hi']])['ok']);
        $this->travel(61)->minutes();
        $this->assertFalse($gateway->nativePreflightAllowed($provider, 'llama-free'));
        Http::assertSentCount(1);
    }

    public function test_owner_can_set_hour_and_month_caps_without_older_clients_erasing_them(): void
    {
        $provider = $this->provider('groq', 'Groq', 'https://api.groq.com/openai/v1', 'llama-free');
        $url = '/operator/modelfabric/providers/'.$provider->id;
        $limits = ['priority' => 50, 'daily_request_cap' => 100, 'hourly_request_cap' => 10, 'monthly_request_cap' => 1000];
        $this->confirmed($this->member)->patch($url, $limits)->assertForbidden();
        $this->confirmed($this->owner)->patch($url, $limits)->assertSessionHasNoErrors();
        $this->confirmed($this->owner)->patch($url, ['priority' => 60, 'daily_request_cap' => 90])->assertSessionHasNoErrors();
        $this->assertSame(10, $provider->fresh()?->hourly_request_cap);
        $this->assertSame(1000, $provider->fresh()?->monthly_request_cap);
        $this->confirmed($this->owner)->patch($url, ['priority' => 60, 'hourly_request_cap' => 0])->assertSessionHasErrors('hourly_request_cap');
        $this->confirmed($this->owner)->patch($url, ['priority' => 60, 'monthly_request_cap' => 1000001])->assertSessionHasErrors('monthly_request_cap');
    }

    private function provider(string $preset, string $name, string $baseUrl, string $model): AiProvider
    {
        $provider = AiProvider::query()->create([
            'organization_id' => $this->org,
            'name' => $name,
            'preset' => $preset,
            'kind' => 'openai-compatible',
            'base_url' => $baseUrl,
            'api_key' => 'sk-test-key-123456',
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
            'price_evidence_url' => 'https://example.com/pricing',
            'price_evidence_note' => 'Pricing page lists this model at zero cost.',
            'verified_at' => now(),
            'expires_at' => now()->addDays(10),
            'data_handling' => 'unknown',
            'capabilities' => ['chat'],
        ]);

        return $provider;
    }

    private function confirmed(User $user): static
    {
        return $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
    }

    private function platformOwner(): User
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
            'is_platform_owner' => true,
            'platform_owner_granted_at' => now(),
        ]);
        DB::table('passkeys')->insert([
            'user_id' => $user->id,
            'name' => 'ModelFabric test passkey',
            'credential_id' => 'mf-'.Str::random(12),
            'credential' => '{}',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user;
    }

    public function test_retry_after_date_and_late_429_preserve_the_longer_pause(): void
    {
        $this->freezeTime(function (): void {
            $adapter = $this->app->make(OpenAiCompatibleAdapter::class);
            $parse = new \ReflectionMethod($adapter, 'retryAfter');
            $reset = gmdate(DATE_RFC7231, now()->getTimestamp() + 1800);
            $this->assertSame(1800, $parse->invoke($adapter, $reset));
            $this->assertSame(5, $parse->invoke($adapter, '5'));
            $this->assertNull($parse->invoke($adapter, 'next Tuesday'));
            $this->assertNull($parse->invoke($adapter, gmdate(DATE_RFC7231, now()->getTimestamp() - 1)));

            $provider = new AiProvider;
            $provider->id = (string) Str::uuid();
            $provider->preset = 'openrouter';
            $gateway = $this->app->make(ModelFabricGateway::class);
            $penalize = new \ReflectionMethod($gateway, 'penalize');
            foreach ([1800, 5, 2400] as $delay) {
                $penalize->invoke($gateway, $provider, 'test/model:free', 'rate_limited', ['retry_after' => $delay]);
                $this->assertSame(now()->getTimestamp() + max(1800, $delay), ModelFabricGateway::coolingUntil($provider->id));
            }
            $this->assertNull(ModelFabricGateway::coolingUntil((string) Str::uuid()));
        });
    }

    public function test_openrouter_429_classifies_allowlisted_limit_source_without_caching_raw_body(): void
    {
        $provider = $this->provider('openrouter', 'OpenRouter', 'https://openrouter.ai/api/v1', 'z-ai/glm-5.3:free');
        $gateway = app(ModelFabricGateway::class);

        Http::fakeSequence()
            ->push([
                'error' => [
                    'message' => 'Rate limit exceeded for secret-token-value',
                    'metadata' => ['limit_source' => 'account'],
                ],
            ], 429, ['Retry-After' => '60'])
            ->push([
                'error' => [
                    'message' => 'Upstream temporarily rate-limited',
                    'metadata' => ['limit_source' => 'upstream'],
                ],
            ], 429, ['Retry-After' => '60'])
            ->push([
                'error' => [
                    'message' => 'Raw provider dump',
                    'metadata' => ['limit_source' => 'Bearer sk-or-v1-never-cache'],
                ],
            ], 429, ['Retry-After' => '60'])
            ->push([
                'choices' => [['message' => ['content' => 'ok'], 'finish_reason' => 'stop']],
            ], 200);

        $cases = [
            OpenRouterThrottle::SOURCE_ACCOUNT_MINUTE,
            OpenRouterThrottle::SOURCE_UPSTREAM_POOL,
            OpenRouterThrottle::SOURCE_UNKNOWN,
        ];
        foreach ($cases as $expectedSource) {
            Cache::forget('modelfabric:cooldown:'.$provider->id);
            $result = $gateway->complete($this->org, [['role' => 'user', 'content' => 'hi']]);
            $this->assertFalse($result['ok']);
            $this->assertSame('rate_limited', $result['error_code']);
            $this->assertSame($expectedSource, Cache::get(OpenRouterThrottle::sourceKey($provider->id)));
            $observations = $gateway->quotaObservations($provider, ['z-ai/glm-5.3:free']);
            $this->assertCount(1, $observations);
            $this->assertSame($expectedSource, $observations[0]['rate_limit_source']);
        }

        // Poisoned cache value must never pass through quotaObservations.
        Cache::put(OpenRouterThrottle::sourceKey($provider->id), 'sk-or-poisoned-raw', 300);
        $this->assertNull($gateway->quotaObservations($provider, ['z-ai/glm-5.3:free'])[0]['rate_limit_source']);

        // Successful completion clears the cached 429 source diagnostic.
        Cache::forget('modelfabric:cooldown:'.$provider->id);
        Cache::put(OpenRouterThrottle::sourceKey($provider->id), OpenRouterThrottle::SOURCE_UPSTREAM_POOL, 300);
        $ok = $gateway->complete($this->org, [['role' => 'user', 'content' => 'hi']]);
        $this->assertTrue($ok['ok']);
        $this->assertNull(Cache::get(OpenRouterThrottle::sourceKey($provider->id)));
    }
}
