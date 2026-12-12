<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AiModelEvidence;
use App\Models\AiModelRequest;
use App\Models\AiModelToken;
use App\Models\AiProvider;
use App\Services\AiProviders\EndpointGuard;
use App\Services\AiProviders\NativeCodingAdmissionTicket;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

final class ModelFabricApiTest extends TestCase
{
    use RefreshDatabase;

    private string $org;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->org = (string) Str::uuid();
        DB::table('organizations')->insert(['id' => $this->org, 'name' => 'Org', 'created_at' => now(), 'updated_at' => now()]);
        $this->app->instance(EndpointGuard::class, new EndpointGuard(fn (): array => ['93.184.216.34']));
    }

    public function test_requests_without_a_valid_token_are_rejected_and_nothing_is_sent(): void
    {
        Http::fake();
        $body = ['messages' => [['role' => 'user', 'content' => 'hi']]];

        $this->postJson('/api/modelfabric/v1/chat/completions', $body)->assertStatus(401);
        $this->postJson('/api/modelfabric/v1/chat/completions', $body, ['Authorization' => 'Bearer nope'])->assertStatus(401);
        $this->postJson('/api/modelfabric/v1/chat/completions', $body, ['Authorization' => 'Bearer '.AiModelToken::PREFIX.'unknown'])->assertStatus(401);
        Http::assertNothingSent();
    }

    public function test_expired_and_revoked_tokens_stop_working(): void
    {
        $expired = $this->token(['expires_at' => now()->subMinute()]);
        $revoked = $this->token(['revoked_at' => now()]);
        $body = ['messages' => [['role' => 'user', 'content' => 'hi']]];

        $this->postJson('/api/modelfabric/v1/chat/completions', $body, ['Authorization' => 'Bearer '.$expired])->assertStatus(401);
        $this->postJson('/api/modelfabric/v1/chat/completions', $body, ['Authorization' => 'Bearer '.$revoked])->assertStatus(401);
    }

    public function test_no_evidence_means_503_no_free_route_and_no_provider_call(): void
    {
        Http::fake();
        $plain = $this->token(['private_source' => false]);
        AiProvider::query()->create($this->providerRow());

        $this->postJson('/api/modelfabric/v1/chat/completions', ['messages' => [['role' => 'user', 'content' => 'hi']]], ['Authorization' => 'Bearer '.$plain])
            ->assertStatus(503)
            ->assertJsonPath('error.code', 'NO_FREE_ROUTE_AVAILABLE');
        Http::assertNothingSent();
    }

    public function test_verified_route_answers_in_openai_shape_and_ignores_requested_model(): void
    {
        $plain = $this->token(['private_source' => false]);
        $this->evidenced('llama-free');
        Http::fake(['api.groq.com/*' => Http::response(['choices' => [['message' => ['content' => 'pong']]]], 200)]);

        $response = $this->postJson('/api/modelfabric/v1/chat/completions', [
            'model' => 'gpt-5-paid-premium',
            'messages' => [['role' => 'user', 'content' => 'ping']],
        ], ['Authorization' => 'Bearer '.$plain]);

        $response->assertOk()
            ->assertJsonPath('object', 'chat.completion')
            ->assertJsonPath('model', 'llama-free')
            ->assertJsonPath('choices.0.message.content', 'pong');
        Http::assertSent(fn ($request): bool => ! str_contains((string) json_encode($request->data()), 'gpt-5-paid-premium'));
    }

    public function test_private_source_token_needs_no_training_evidence(): void
    {
        $plain = $this->token(['private_source' => true]);
        $this->evidenced('llama-free', 'unknown');
        Http::fake();

        $this->getJson('/api/modelfabric/v1/models', [
            'Authorization' => 'Bearer '.$plain, 'X-ModelFabric-Policy' => 'strict-free-cloud',
        ])->assertOk()->assertJsonPath('modelfabric.status', 'NO_FREE_ROUTE_AVAILABLE');
        $this->postJson('/api/modelfabric/v1/chat/completions', ['messages' => [['role' => 'user', 'content' => 'secret code']]], ['Authorization' => 'Bearer '.$plain])
            ->assertStatus(403)->assertJsonPath('error.code', 'native_admission_required');
        Http::assertNothingSent();
    }

    public function test_private_source_never_posts_even_to_evidenced_provider_without_request_bound_ticket(): void
    {
        $this->evidenced('vendor/model:free', 'no-training-documented', [
            'name' => 'OpenRouter', 'preset' => 'openrouter', 'base_url' => 'https://openrouter.ai/api/v1', 'models_cache' => ['vendor/model:free'],
        ]);
        $plain = $this->token();
        $body = ['messages' => [['role' => 'user', 'content' => 'confidential source code']]];
        Http::fake();

        $this->postJson('/api/modelfabric/v1/chat/completions', $body, [
            'Authorization' => 'Bearer '.$plain,
        ])->assertStatus(403)->assertJsonPath('error.code', 'native_admission_required');
        $this->postJson('/api/modelfabric/v1/chat/completions', $body, [
            'Authorization' => 'Bearer '.$plain, 'X-ModelFabric-Policy' => 'strict-free-cloud',
        ])->assertStatus(403)->assertJsonPath('error.code', 'native_admission_required');
        Http::assertNothingSent();
    }

    public function test_streaming_replays_the_verified_answer_as_sse_and_errors_stay_json(): void
    {
        $plain = $this->token(['private_source' => false]);
        $headers = ['Authorization' => 'Bearer '.$plain];
        $this->evidenced('llama-free');
        Http::fake(['api.groq.com/*' => Http::response(['choices' => [['message' => ['content' => str_repeat('pong ', 30)]]]], 200)]);

        $response = $this->postJson('/api/modelfabric/v1/chat/completions', ['stream' => true, 'model' => 'gpt-5-paid-premium', 'messages' => [['role' => 'user', 'content' => 'ping']]], $headers);
        $response->assertOk();
        $this->assertStringStartsWith('text/event-stream', (string) $response->headers->get('Content-Type'));
        $body = $response->streamedContent();
        $this->assertStringContainsString('"object":"chat.completion.chunk"', $body);
        $this->assertStringContainsString('"finish_reason":"stop"', $body);
        $this->assertStringEndsWith("data: [DONE]\n\n", $body);
        $text = '';
        foreach (explode("\n\n", trim($body)) as $event) {
            $json = json_decode(substr($event, 6), true);
            $text .= is_array($json) ? (string) ($json['choices'][0]['delta']['content'] ?? '') : '';
        }
        $this->assertSame(str_repeat('pong ', 30), $text);
        Http::assertSentCount(1);
        Http::assertSent(fn ($request): bool => ! str_contains((string) json_encode($request->data()), 'gpt-5-paid-premium'));

        Cache::flush();
        DB::table('ai_model_evidence')->delete();
        Http::fake();
        $this->postJson('/api/modelfabric/v1/chat/completions', ['stream' => true, 'messages' => [['role' => 'user', 'content' => 'x']]], $headers)
            ->assertStatus(503)->assertJsonPath('error.code', 'NO_FREE_ROUTE_AVAILABLE');
    }

    public function test_sticky_session_prefers_the_last_answering_route_but_never_admits_anything(): void
    {
        $plain = $this->token(['private_source' => false]);
        $headers = ['Authorization' => 'Bearer '.$plain, 'X-ModelFabric-Session' => 'conv-1'];
        $this->evidenced('llama-free');
        Http::fake(['api.groq.com/*' => Http::response(['choices' => [['message' => ['content' => 'pong']]]], 200)]);
        $body = ['messages' => [['role' => 'user', 'content' => 'ping']]];

        $this->postJson('/api/modelfabric/v1/chat/completions', $body, $headers)->assertOk();
        $this->assertNotNull(Cache::get('modelfabric:sticky:'.hash('sha256', $this->org.'|conv-1')));
        $this->postJson('/api/modelfabric/v1/chat/completions', $body, ['Authorization' => 'Bearer '.$plain, 'X-ModelFabric-Session' => 'bad session!'])->assertOk();
        $this->assertNull(Cache::get('modelfabric:sticky:'.hash('sha256', $this->org.'|bad session!')));

        DB::table('ai_model_evidence')->delete();
        Http::fake();
        $this->postJson('/api/modelfabric/v1/chat/completions', $body, $headers)->assertStatus(503)->assertJsonPath('error.code', 'NO_FREE_ROUTE_AVAILABLE');
        Http::assertNothingSent();
    }

    public function test_unsupported_protocol_controls_never_send_a_provider_request(): void
    {
        $headers = ['Authorization' => 'Bearer '.$this->token(['private_source' => false])];
        $this->evidenced('llama-free');
        Http::fake();
        $body = ['messages' => [['role' => 'user', 'content' => 'ping']]];

        foreach (['tools' => [], 'max_tokens' => 10, 'response_format' => ['type' => 'json_object'], 'n' => 2] as $field => $value) {
            $this->postJson('/api/modelfabric/v1/chat/completions', [...$body, $field => $value], $headers)
                ->assertStatus(400)->assertJsonPath('error.code', 'unsupported_parameter');
        }
        $this->postJson('/api/modelfabric/v1/chat/completions', ['messages' => [['role' => 'assistant', 'content' => 'x', 'tool_calls' => []]]], $headers)
            ->assertStatus(422);
        Http::assertNothingSent();
    }

    public function test_private_source_model_preflight_requires_coding_capability(): void
    {
        $this->evidenced('llama-free');
        AiModelEvidence::query()->firstOrFail()->update(['capabilities' => ['chat']]);
        Http::fake();

        $this->getJson('/api/modelfabric/v1/models', ['Authorization' => 'Bearer '.$this->token()])
            ->assertOk()->assertJsonPath('modelfabric.status', 'NO_FREE_ROUTE_AVAILABLE')->assertJsonPath('modelfabric.routes', 0);
        $this->getJson('/api/modelfabric/v1/models', ['Authorization' => 'Bearer '.$this->token(['private_source' => false])])
            ->assertOk()->assertJsonPath('modelfabric.status', 'ROUTE_AVAILABLE')->assertJsonPath('modelfabric.routes', 1);
        Http::assertNothingSent();
    }

    public function test_models_exposes_authenticated_scope_without_inference(): void
    {
        $this->evidenced('llama-free');
        Http::fake();

        $this->getJson('/api/modelfabric/v1/models', ['Authorization' => 'Bearer '.$this->token()])
            ->assertOk()->assertJsonPath('modelfabric.scope', 'private-source-coding')->assertJsonPath('modelfabric.free_routes', 1);
        $this->getJson('/api/modelfabric/v1/models', ['Authorization' => 'Bearer '.$this->token(['private_source' => false])])
            ->assertOk()->assertJsonPath('modelfabric.scope', 'general-chat')->assertJsonPath('modelfabric.free_routes', 1);
        Http::assertNothingSent();
    }

    public function test_strict_free_cloud_rejects_credit_routes_without_outbound_request(): void
    {
        $this->evidenced('llama-free');
        AiModelEvidence::query()->firstOrFail()->update(['cost_class' => 'credit-limited', 'credit_daily_cap' => 20]);
        Http::fake();
        $headers = ['Authorization' => 'Bearer '.$this->token(), 'X-ModelFabric-Policy' => 'strict-free-cloud'];

        $this->getJson('/api/modelfabric/v1/models', $headers)->assertOk()
            ->assertJsonPath('modelfabric.policy', 'strict-free-cloud')
            ->assertJsonPath('modelfabric.routes', 0);
        $this->postJson('/api/modelfabric/v1/chat/completions', ['messages' => [['role' => 'user', 'content' => 'ping']]], $headers)
            ->assertStatus(403)->assertJsonPath('error.code', 'native_admission_required');
        Http::assertNothingSent();
    }

    public function test_strict_free_cloud_requires_private_token_and_admitted_free_route(): void
    {
        $this->evidenced('vendor/model:free', 'no-training-documented', [
            'name' => 'OpenRouter', 'preset' => 'openrouter', 'base_url' => 'https://openrouter.ai/api/v1', 'models_cache' => ['vendor/model:free'],
        ]);
        $this->fakeNativeOpenRouter('pong');
        $body = ['messages' => [['role' => 'user', 'content' => 'ping']]];
        $plain = $this->token();
        $headers = ['Authorization' => 'Bearer '.$plain, 'X-ModelFabric-Policy' => 'strict-free-cloud'];

        $this->getJson('/api/modelfabric/v1/models', $headers)->assertOk()
            ->assertJsonPath('modelfabric.free_routes', 1);
        $this->postJson('/api/modelfabric/v1/chat/completions', $body, [...$headers, 'Authorization' => 'Bearer '.$this->token(['private_source' => false])])
            ->assertStatus(403);
        $this->postJson('/api/modelfabric/v1/chat/completions', $body, [...$headers, 'X-ModelFabric-Policy' => 'unknown'])
            ->assertStatus(400);
        $this->postJson('/api/modelfabric/v1/chat/completions', $body, $headers)
            ->assertStatus(403)->assertJsonPath('error.code', 'native_admission_required');
        Http::assertNothingSent();
        $ticket = $this->nativeTicket($plain, $body);
        $this->postJson('/api/modelfabric/v1/chat/completions', $body, [...$headers, 'X-ModelFabric-Admission-Ticket' => $ticket])->assertOk()
            ->assertJsonPath('modelfabric.policy', 'strict-free-cloud')
            ->assertJsonPath('choices.0.message.content', 'pong');
        Http::assertSentCount(5);
        Http::assertSent(fn ($request): bool => $request->method() === 'POST'
            && $request['provider']['max_price']['prompt'] === 0
            && $request['provider']['max_price']['completion'] === 0
            && $request['provider']['allow_fallbacks'] === false
            && $request['provider']['data_collection'] === 'deny'
            && $request['provider']['zdr'] === true
            && $request['usage']['include'] === true);
    }

    public function test_strict_coding_rejects_incomplete_provider_output(): void
    {
        $this->evidenced('vendor/model:free', 'no-training-documented', [
            'name' => 'OpenRouter', 'preset' => 'openrouter', 'base_url' => 'https://openrouter.ai/api/v1', 'models_cache' => ['vendor/model:free'],
        ]);
        $plain = $this->token();
        $headers = ['Authorization' => 'Bearer '.$plain, 'X-ModelFabric-Policy' => 'strict-free-cloud'];
        $body = ['messages' => [['role' => 'user', 'content' => 'patch']], 'max_tokens' => 4096];
        $this->fakeNativeOpenRouter('partial patch', 'length');

        $this->postJson('/api/modelfabric/v1/chat/completions', [...$body, 'stream' => true], $headers)->assertStatus(400);
        $this->postJson('/api/modelfabric/v1/chat/completions', [...$body, 'max_tokens' => 4097], $headers)->assertStatus(422);
        Http::assertNothingSent();
        $ticket = $this->nativeTicket($plain, $body);
        $this->postJson('/api/modelfabric/v1/chat/completions', $body, [...$headers, 'X-ModelFabric-Admission-Ticket' => $ticket])
            ->assertStatus(502)->assertJsonPath('error.code', 'incomplete_coding_output');
        Http::assertSentCount(5);
        Http::assertSent(fn ($request): bool => $request->method() === 'POST' && $request['max_tokens'] === 4096);
    }

    public function test_strict_coding_does_not_silently_clip_a_complete_patch(): void
    {
        $this->evidenced('vendor/model:free', 'no-training-documented', [
            'name' => 'OpenRouter', 'preset' => 'openrouter', 'base_url' => 'https://openrouter.ai/api/v1', 'models_cache' => ['vendor/model:free'],
        ]);
        $plain = $this->token();
        $headers = ['Authorization' => 'Bearer '.$plain, 'X-ModelFabric-Policy' => 'strict-free-cloud'];
        $content = str_repeat('x', 9000);
        $this->fakeNativeOpenRouter($content);
        $body = ['messages' => [['role' => 'user', 'content' => 'patch']], 'max_tokens' => 4096];
        $ticket = $this->nativeTicket($plain, $body);

        $this->postJson('/api/modelfabric/v1/chat/completions', $body, [...$headers, 'X-ModelFabric-Admission-Ticket' => $ticket])
            ->assertOk()->assertJsonPath('choices.0.message.content', $content);
        Http::assertSentCount(5);
    }

    public function test_native_coding_rejects_nonzero_reported_charge_after_upstream_completion(): void
    {
        $this->evidenced('vendor/model:free', 'no-training-documented', [
            'name' => 'OpenRouter', 'preset' => 'openrouter',
            'base_url' => 'https://openrouter.ai/api/v1', 'models_cache' => ['vendor/model:free'],
        ]);
        // Even an underflow-shaped amount must not be accepted as exact zero.
        $this->fakeNativeOpenRouter('do not apply patch', 'stop', 5, '1e-9999');
        $plain = $this->token();
        $body = ['messages' => [['role' => 'user', 'content' => 'synthetic patch']], 'max_tokens' => 1024];
        $ticket = $this->nativeTicket($plain, $body);
        $this->postJson('/api/modelfabric/v1/chat/completions', $body, [
            'Authorization' => 'Bearer '.$plain,
            'X-ModelFabric-Policy' => 'strict-free-cloud',
            'X-ModelFabric-Admission-Ticket' => $ticket,
        ])->assertStatus(502)->assertJsonPath('error.code', 'RESPONSE_COST_REPORTED_NONZERO');
        Http::assertSentCount(5);
    }

    public function test_native_coding_requires_a_provider_cost_receipt_or_denies_completion(): void
    {
        $this->evidenced('vendor/model:free', 'no-training-documented', [
            'name' => 'OpenRouter', 'preset' => 'openrouter',
            'base_url' => 'https://openrouter.ai/api/v1', 'models_cache' => ['vendor/model:free'],
        ]);
        $this->fakeNativeOpenRouter('do not apply unknown-cost patch', 'stop', 5, null);
        $plain = $this->token();
        $body = ['messages' => [['role' => 'user', 'content' => 'synthetic patch']], 'max_tokens' => 1024];
        $ticket = $this->nativeTicket($plain, $body);
        $this->postJson('/api/modelfabric/v1/chat/completions', $body, [
            'Authorization' => 'Bearer '.$plain,
            'X-ModelFabric-Policy' => 'strict-free-cloud',
            'X-ModelFabric-Admission-Ticket' => $ticket,
        ])->assertStatus(502)->assertJsonPath('error.code', 'RESPONSE_COST_NOT_VERIFIED_ZERO');
        Http::assertSentCount(5);
    }

    public function test_invalid_roles_fail_validation(): void
    {
        $headers = ['Authorization' => 'Bearer '.$this->token()];

        $this->postJson('/api/modelfabric/v1/chat/completions', ['messages' => [['role' => 'tool', 'content' => 'x']]], $headers)->assertStatus(422);
    }

    public function test_openrouter_general_chat_enforces_zero_price_ceiling_even_with_owner_evidence(): void
    {
        $plain = $this->token(['private_source' => false]);
        $this->evidenced('vendor/model:free', 'unknown', [
            'name' => 'OpenRouter',
            'preset' => 'openrouter',
            'base_url' => 'https://openrouter.ai/api/v1',
            'models_cache' => ['vendor/model:free'],
        ]);
        Http::fake([
            'openrouter.ai/*' => Http::response(['choices' => [['message' => ['content' => 'public reply']]]], 200),
        ]);

        $this->postJson('/api/modelfabric/v1/chat/completions', [
            'messages' => [['role' => 'user', 'content' => 'public synthetic prompt']],
        ], ['Authorization' => 'Bearer '.$plain])
            ->assertOk()->assertJsonPath('choices.0.message.content', 'public reply');

        Http::assertSentCount(1);
        Http::assertSent(fn ($request): bool => (string) $request['model'] === 'vendor/model:free'
            && $request['provider']['allow_fallbacks'] === false
            && $request['provider']['max_price'] === [
                'prompt' => 0, 'completion' => 0, 'request' => 0, 'image' => 0,
            ]);
    }

    public function test_explicit_truncated_chat_reply_fails_over_to_another_verified_free_model(): void
    {
        $plain = $this->token(['private_source' => false]);
        $this->evidenced('model-a', 'unknown', [
            'name' => 'A Groq',
            'preset' => 'groq',
            'base_url' => 'https://api.groq.com/openai/v1',
            'models_cache' => ['model-a'],
        ]);
        $this->evidenced('model-b', 'unknown', [
            'name' => 'B Gemini',
            'preset' => 'gemini',
            'base_url' => 'https://generativelanguage.googleapis.com/v1beta/openai',
            'models_cache' => ['model-b'],
        ]);
        Http::fake([
            'api.groq.com/*' => Http::response([
                'choices' => [['message' => ['content' => 'INCOMPLETE PRIVATE TAIL'], 'finish_reason' => 'length']],
            ], 200),
            'generativelanguage.googleapis.com/*' => Http::response([
                'choices' => [['message' => ['content' => 'complete verified-free reply'], 'finish_reason' => 'stop']],
            ], 200),
        ]);

        $this->postJson('/api/modelfabric/v1/chat/completions', [
            'messages' => [['role' => 'user', 'content' => 'public synthetic prompt']],
        ], ['Authorization' => 'Bearer '.$plain])
            ->assertOk()
            ->assertJsonPath('choices.0.message.content', 'complete verified-free reply')
            ->assertJsonPath('modelfabric.attempts', 2)
            ->assertJsonPath('modelfabric.provider', 'B Gemini');
        Http::assertSentCount(2);
    }

    public function test_overlong_general_chat_reply_returns_error_instead_of_silent_truncation(): void
    {
        $plain = $this->token(['private_source' => false]);
        $this->evidenced('llama-free');
        Http::fake([
            'api.groq.com/*' => Http::response([
                'choices' => [['message' => ['content' => str_repeat('x', 8001)], 'finish_reason' => 'stop']],
            ], 200),
        ]);

        $this->postJson('/api/modelfabric/v1/chat/completions', [
            'messages' => [['role' => 'user', 'content' => 'public synthetic prompt']],
        ], ['Authorization' => 'Bearer '.$plain])
            ->assertStatus(502)
            ->assertJsonPath('error.code', 'response_too_large');
        Http::assertSentCount(1);
    }

    public function test_shared_api_automatically_fails_over_from_429_to_another_verified_free_provider(): void
    {
        $plain = $this->token(['private_source' => false]);
        $this->evidenced('model-a', 'unknown', [
            'name' => 'A Groq',
            'preset' => 'groq',
            'base_url' => 'https://api.groq.com/openai/v1',
            'models_cache' => ['model-a'],
        ]);
        $this->evidenced('model-b', 'unknown', [
            'name' => 'B Gemini',
            'preset' => 'gemini',
            'base_url' => 'https://generativelanguage.googleapis.com/v1beta/openai',
            'models_cache' => ['model-b'],
        ]);
        Http::fake([
            'api.groq.com/*' => Http::response(['error' => 'rate-limited'], 429, ['Retry-After' => '600']),
            'generativelanguage.googleapis.com/*' => Http::response([
                'choices' => [['message' => ['content' => 'free fallback succeeded']]],
            ], 200),
        ]);

        $this->postJson('/api/modelfabric/v1/chat/completions', [
            'messages' => [['role' => 'user', 'content' => 'public synthetic prompt']],
        ], ['Authorization' => 'Bearer '.$plain])
            ->assertOk()
            ->assertJsonPath('choices.0.message.content', 'free fallback succeeded')
            ->assertJsonPath('modelfabric.attempts', 2)
            ->assertJsonPath('modelfabric.provider', 'B Gemini');
        Http::assertSentCount(2);
        Http::assertNotSent(fn ($request): bool => ! str_contains((string) $request->url(), 'api.groq.com')
            && ! str_contains((string) $request->url(), 'generativelanguage.googleapis.com'));
    }

    public function test_all_free_routes_rate_limited_returns_429_without_paid_fallback_and_resumes_after_reset(): void
    {
        $plain = $this->token(['private_source' => false]);
        $this->evidenced('llama-free');
        Http::fake([
            'api.groq.com/*' => Http::sequence()
                ->push(['error' => 'quota'], 429, ['Retry-After' => '900'])
                ->push(['choices' => [['message' => ['content' => 'resumed']]]], 200),
        ]);
        $headers = ['Authorization' => 'Bearer '.$plain];
        $body = ['messages' => [['role' => 'user', 'content' => 'public smoke']]];

        $this->postJson('/api/modelfabric/v1/chat/completions', $body, $headers)
            ->assertStatus(429)->assertJsonPath('error.code', 'rate_limited')
            ->assertHeader('Retry-After')
            ->assertHeader('Content-Type', 'application/json');
        $this->postJson('/api/modelfabric/v1/chat/completions', $body, $headers)
            ->assertStatus(429)->assertJsonPath('error.code', 'all_routes_cooling_down')
            ->assertHeader('Retry-After');
        Http::assertSentCount(1);

        $this->travel(901)->seconds();
        $this->postJson('/api/modelfabric/v1/chat/completions', $body, $headers)
            ->assertOk()->assertJsonPath('choices.0.message.content', 'resumed');
        Http::assertSentCount(2);
    }

    public function test_owner_daily_request_cap_reports_429_without_an_extra_provider_call(): void
    {
        $plain = $this->token(['private_source' => false]);
        $this->evidenced('llama-free');
        $provider = AiProvider::query()->firstOrFail();
        $provider->daily_request_cap = 1;
        $provider->save();
        Http::fake([
            'api.groq.com/*' => Http::response(['choices' => [['message' => ['content' => 'ok']]]], 200),
        ]);
        $headers = ['Authorization' => 'Bearer '.$plain];
        $body = ['messages' => [['role' => 'user', 'content' => 'public smoke']]];

        $this->postJson('/api/modelfabric/v1/chat/completions', $body, $headers)->assertOk();
        $this->postJson('/api/modelfabric/v1/chat/completions', $body, $headers)
            ->assertStatus(429)->assertJsonPath('error.code', 'daily_cap_reached');
        Http::assertSentCount(1);
    }

    public function test_token_is_rate_limited_per_minute(): void
    {
        $plain = $this->token();
        $headers = ['Authorization' => 'Bearer '.$plain];

        for ($i = 0; $i < 60; $i++) {
            $this->getJson('/api/modelfabric/v1/models', $headers)->assertOk();
        }
        $this->getJson('/api/modelfabric/v1/models', $headers)->assertStatus(429)->assertHeader('Retry-After');
    }

    public function test_only_the_hash_of_the_token_is_stored(): void
    {
        $plain = $this->token();

        $row = (string) json_encode(DB::table('ai_model_tokens')->get()->all());
        $this->assertStringNotContainsString($plain, $row);
        $this->assertSame(AiModelToken::hash($plain), AiModelToken::query()->firstOrFail()->token_hash);
    }

    public function test_native_coding_never_posts_to_an_unverified_provider(): void
    {
        $this->evidenced('llama-free');
        Http::fake();
        $headers = ['Authorization' => 'Bearer '.$this->token(), 'X-ModelFabric-Policy' => 'strict-free-cloud'];
        $this->postJson('/api/modelfabric/v1/chat/completions', ['messages' => [['role' => 'user', 'content' => 'private source']]], $headers)
            ->assertStatus(403)->assertJsonPath('error.code', 'native_admission_required');
        Http::assertNothingSent();
    }

    public function test_native_coding_exhausted_quota_never_posts_source(): void
    {
        $this->evidenced('vendor/model:free', 'no-training-documented', [
            'name' => 'OpenRouter', 'preset' => 'openrouter', 'base_url' => 'https://openrouter.ai/api/v1', 'models_cache' => ['vendor/model:free'],
        ]);
        $this->fakeNativeOpenRouter('unused', 'stop', 0);
        $headers = ['Authorization' => 'Bearer '.$this->token(), 'X-ModelFabric-Policy' => 'strict-free-cloud'];
        $this->getJson('/api/modelfabric/v1/models', [
            ...$headers, 'X-ModelFabric-Request-Digest' => str_repeat('a', 64),
        ])->assertOk()->assertJsonPath('modelfabric.native_admission', null);
        $this->postJson('/api/modelfabric/v1/chat/completions', ['messages' => [['role' => 'user', 'content' => 'private source']]], $headers)
            ->assertStatus(403)->assertJsonPath('error.code', 'native_admission_required');
        Http::assertSentCount(1);
        Http::assertNotSent(fn ($request): bool => $request->method() === 'POST');
    }

    public function test_native_ticket_reserves_last_five_percent_of_account_quota(): void
    {
        $this->evidenced('vendor/model:free', 'no-training-documented', [
            'name' => 'OpenRouter', 'preset' => 'openrouter', 'base_url' => 'https://openrouter.ai/api/v1', 'models_cache' => ['vendor/model:free'],
        ]);
        $this->fakeNativeOpenRouter('unused', 'stop', 2);
        $this->getJson('/api/modelfabric/v1/models', [
            'Authorization' => 'Bearer '.$this->token(),
            'X-ModelFabric-Policy' => 'strict-free-cloud',
            'X-ModelFabric-Request-Digest' => str_repeat('a', 64),
        ])->assertOk()->assertJsonPath('modelfabric.native_admission', null);
        Http::assertSentCount(2);
        Http::assertNotSent(fn ($request): bool => $request->method() === 'POST');
    }

    public function test_native_ticket_prefers_connection_with_more_account_headroom(): void
    {
        foreach (['A OpenRouter' => 'key-a', 'B OpenRouter' => 'key-b'] as $name => $key) {
            $this->evidenced('vendor/model:free', 'no-training-documented', [
                'name' => $name, 'preset' => 'openrouter', 'base_url' => 'https://openrouter.ai/api/v1',
                'models_cache' => ['vendor/model:free'], 'api_key' => $key,
            ]);
        }
        $account = array_fill_keys(['usage', 'usage_daily', 'usage_weekly', 'usage_monthly', 'byok_usage', 'byok_usage_daily', 'byok_usage_weekly', 'byok_usage_monthly'], 0);
        Http::fake([
            'https://openrouter.ai/api/v1/key' => function ($request) use ($account) {
                $remaining = $request->hasHeader('Authorization', 'Bearer key-a') ? 5 : 40;

                return Http::response(['data' => $account + [
                    'is_free_tier' => true,
                    'is_management_key' => false,
                    'is_provisioning_key' => false,
                    'free_model_daily_requests' => ['limit' => 50, 'used' => 50 - $remaining, 'remaining' => $remaining],
                ]]);
            },
            'https://openrouter.ai/api/v1/models*' => Http::response(['data' => [['id' => 'vendor/model:free', 'pricing' => ['prompt' => '0', 'completion' => '0']]]]),
        ]);
        $plain = $this->token();
        $digest = str_repeat('a', 64);
        $response = $this->getJson('/api/modelfabric/v1/models', [
            'Authorization' => 'Bearer '.$plain,
            'X-ModelFabric-Policy' => 'strict-free-cloud',
            'X-ModelFabric-Request-Digest' => $digest,
        ])->assertOk()->assertJsonPath('modelfabric.native_admission.requests_remaining', 40);
        $ticket = $response->json('modelfabric.native_admission.ticket');
        $this->assertIsString($ticket);
        $route = app(NativeCodingAdmissionTicket::class)->consume(AiModelToken::query()->firstOrFail(), $ticket, $digest);
        $this->assertSame(AiProvider::query()->where('name', 'B OpenRouter')->sole()->id, $route['provider_id'] ?? null);
        Http::assertSentCount(4);
        Http::assertNotSent(fn ($request): bool => $request->method() === 'POST');
    }

    public function test_native_ticket_is_bound_to_request_token_and_consumed_once(): void
    {
        $this->evidenced('vendor/model:free', 'no-training-documented', [
            'name' => 'OpenRouter', 'preset' => 'openrouter', 'base_url' => 'https://openrouter.ai/api/v1', 'models_cache' => ['vendor/model:free'],
        ]);
        $this->fakeNativeOpenRouter('complete patch');
        $token = $this->token();
        $headers = ['Authorization' => 'Bearer '.$token, 'X-ModelFabric-Policy' => 'strict-free-cloud'];
        $body = ['model' => 'modelfabric-auto', 'messages' => [['role' => 'user', 'content' => 'synthetic patch']], 'max_tokens' => 1024, 'stream' => false];
        $digest = hash('sha256', "https://kmjtechno.com/api/modelfabric/v1/chat/completions\n".$token."\n".json_encode($body, JSON_THROW_ON_ERROR));
        $response = $this->getJson('/api/modelfabric/v1/models', [...$headers, 'X-ModelFabric-Request-Digest' => $digest])->assertOk()
            ->assertJsonPath('modelfabric.native_admission.source', 'kmj_native_provider_admission')
            ->assertJsonPath('modelfabric.native_admission.route_model', 'modelfabric-auto')
            ->assertJsonPath('modelfabric.native_admission.route_kind', 'verified-free-cloud')
            ->assertJsonPath('modelfabric.native_admission.account_no_charge_verified', true)
            ->assertJsonPath('modelfabric.native_admission.exact_route_binding_verified', true)
            ->assertJsonPath('modelfabric.native_admission.no_paid_fallback', true)
            ->assertJsonPath('modelfabric.native_admission.private_source_approved', true)
            ->assertJsonPath('modelfabric.native_admission.input_price_usd_per_token', 0)
            ->assertJsonPath('modelfabric.native_admission.output_price_usd_per_token', 0)
            ->assertJsonPath('modelfabric.native_admission.request_digest', $digest)
            ->assertJsonPath('modelfabric.native_admission.requests_remaining', 5);
        $ticket = $response->json('modelfabric.native_admission.ticket');
        $this->assertIsString($ticket);
        $ticketHeaders = [...$headers, 'X-ModelFabric-Admission-Ticket' => $ticket];
        Http::assertSentCount(2);
        $this->postJson('/api/modelfabric/v1/chat/completions', [...$body, 'max_tokens' => 512], $ticketHeaders)->assertStatus(403);
        $this->postJson('/api/modelfabric/v1/chat/completions', $body, [...$ticketHeaders, 'Authorization' => 'Bearer '.$this->token()])->assertStatus(403);
        Http::assertSentCount(2);
        $this->postJson('/api/modelfabric/v1/chat/completions', $body, $ticketHeaders)->assertOk()->assertJsonPath('choices.0.message.content', 'complete patch');
        Http::assertSentCount(5);
        $this->postJson('/api/modelfabric/v1/chat/completions', $body, $ticketHeaders)->assertStatus(403);
        Http::assertSentCount(5);
    }

    public function test_owner_revocation_after_ticket_issue_rejects_stale_token_before_dispatch(): void
    {
        $this->evidenced('vendor/model:free', 'no-training-documented', [
            'name' => 'OpenRouter', 'preset' => 'openrouter',
            'base_url' => 'https://openrouter.ai/api/v1',
            'models_cache' => ['vendor/model:free'],
        ]);
        $this->fakeNativeOpenRouter('must never be returned');
        $plain = $this->token();
        $body = [
            'model' => 'modelfabric-auto',
            'messages' => [['role' => 'user', 'content' => 'private synthetic code']],
            'max_tokens' => 1024,
            'stream' => false,
        ];
        $stale = AiModelToken::query()->firstOrFail();
        $digest = hash('sha256', "https://kmjtechno.com/api/modelfabric/v1/chat/completions\n".$plain."\n".json_encode($body, JSON_THROW_ON_ERROR));
        $response = $this->getJson('/api/modelfabric/v1/models', [
            'Authorization' => 'Bearer '.$plain,
            'X-ModelFabric-Policy' => 'strict-free-cloud',
            'X-ModelFabric-Request-Digest' => $digest,
        ])->assertOk()->assertJsonPath('modelfabric.native_admission.request_digest', $digest);
        $ticket = $response->json('modelfabric.native_admission.ticket');
        $this->assertIsString($ticket);
        Http::assertSentCount(2);

        AiModelToken::query()->whereKey($stale->id)->update(['revoked_at' => now()]);
        // The in-memory object remains pre-revocation. Ticket consumption must
        // fetch the new persisted state and deny without provider dispatch.
        $this->assertNull($stale->revoked_at);
        $this->assertNull(app(NativeCodingAdmissionTicket::class)->consume($stale, $ticket, $digest));
        $this->postJson('/api/modelfabric/v1/chat/completions', $body, [
            'Authorization' => 'Bearer '.$plain,
            'X-ModelFabric-Policy' => 'strict-free-cloud',
            'X-ModelFabric-Admission-Ticket' => $ticket,
        ])->assertStatus(401);
        Http::assertSentCount(2);
        Http::assertNotSent(fn ($request): bool => $request->method() === 'POST');
    }

    public function test_native_admission_does_not_probe_a_cooling_provider_or_model(): void
    {
        $this->evidenced('vendor/model:free', 'no-training-documented', [
            'name' => 'OpenRouter', 'preset' => 'openrouter',
            'base_url' => 'https://openrouter.ai/api/v1',
            'models_cache' => ['vendor/model:free'],
        ]);
        $provider = AiProvider::query()->firstOrFail();
        $headers = [
            'Authorization' => 'Bearer '.$this->token(),
            'X-ModelFabric-Policy' => 'strict-free-cloud',
            'X-ModelFabric-Request-Digest' => str_repeat('a', 64),
        ];
        Http::fake();
        Cache::put('modelfabric:cooldown:'.$provider->id, now()->addMinutes(10)->getTimestamp(), 600);
        $this->getJson('/api/modelfabric/v1/models', $headers)->assertOk()
            ->assertJsonPath('modelfabric.native_admission', null);
        Cache::forget('modelfabric:cooldown:'.$provider->id);

        Cache::put(
            'modelfabric:model-cooldown:'.hash('sha256', $provider->id.'|vendor/model:free'),
            now()->addMinutes(10)->getTimestamp(),
            600,
        );
        $this->getJson('/api/modelfabric/v1/models', $headers)->assertOk()
            ->assertJsonPath('modelfabric.native_admission', null);
        Http::assertNothingSent();
    }

    public function test_native_admission_never_probes_an_owner_capped_route(): void
    {
        $this->evidenced('vendor/model:free', 'no-training-documented', [
            'name' => 'OpenRouter', 'preset' => 'openrouter',
            'base_url' => 'https://openrouter.ai/api/v1',
            'models_cache' => ['vendor/model:free'],
        ]);
        $provider = AiProvider::query()->firstOrFail();
        $provider->daily_request_cap = 1;
        $provider->save();
        AiModelRequest::query()->create([
            'organization_id' => $this->org,
            'ai_provider_id' => $provider->id,
            'model_id' => 'vendor/model:free',
            'outcome' => 'failed',
            'error_code' => 'attempt_reserved',
            'latency_ms' => 0,
        ]);
        Http::fake();
        $this->getJson('/api/modelfabric/v1/models', [
            'Authorization' => 'Bearer '.$this->token(),
            'X-ModelFabric-Policy' => 'strict-free-cloud',
            'X-ModelFabric-Request-Digest' => str_repeat('b', 64),
        ])->assertOk()->assertJsonPath('modelfabric.native_admission', null);
        Http::assertNothingSent();
    }

    public function test_native_ticket_is_not_issued_when_provider_remaining_quota_is_unknown(): void
    {
        $this->evidenced('vendor/model:free', 'no-training-documented', [
            'name' => 'OpenRouter', 'preset' => 'openrouter', 'base_url' => 'https://openrouter.ai/api/v1', 'models_cache' => ['vendor/model:free'],
        ]);
        Http::fake(['https://openrouter.ai/api/v1/key' => Http::response(['data' => ['is_free_tier' => true]])]);
        $headers = ['Authorization' => 'Bearer '.$this->token(), 'X-ModelFabric-Policy' => 'strict-free-cloud', 'X-ModelFabric-Request-Digest' => str_repeat('a', 64)];
        $this->getJson('/api/modelfabric/v1/models', $headers)->assertOk()
            ->assertJsonPath('modelfabric.native_admission', null);
        Http::assertSentCount(1);
        Http::assertNotSent(fn ($request): bool => $request->method() === 'POST');
    }

    public function test_native_admission_cannot_attest_nonzero_catalog_price(): void
    {
        $this->evidenced('vendor/model:free', 'no-training-documented', [
            'name' => 'OpenRouter', 'preset' => 'openrouter', 'base_url' => 'https://openrouter.ai/api/v1', 'models_cache' => ['vendor/model:free'],
        ]);
        $account = array_fill_keys(['usage', 'usage_daily', 'usage_weekly', 'usage_monthly', 'byok_usage', 'byok_usage_daily', 'byok_usage_weekly', 'byok_usage_monthly'], 0);
        Http::fake([
            'https://openrouter.ai/api/v1/key' => Http::response(['data' => $account + [
                'is_free_tier' => true,
                'is_management_key' => false,
                'is_provisioning_key' => false,
                'free_model_daily_requests' => ['limit' => 50, 'used' => 45, 'remaining' => 5],
            ]]),
            'https://openrouter.ai/api/v1/models*' => Http::response(['data' => [
                ['id' => 'vendor/model:free', 'pricing' => ['prompt' => '0', 'completion' => '0.01', 'request' => '0']],
            ]]),
        ]);
        $this->getJson('/api/modelfabric/v1/models', [
            'Authorization' => 'Bearer '.$this->token(),
            'X-ModelFabric-Policy' => 'strict-free-cloud',
            'X-ModelFabric-Request-Digest' => str_repeat('a', 64),
        ])->assertOk()->assertJsonPath('modelfabric.native_admission', null);
        Http::assertSentCount(2);
        Http::assertNotSent(fn ($request): bool => $request->method() === 'POST');
    }

    public function test_native_ticket_requires_current_zdr_catalog_membership(): void
    {
        $this->evidenced('vendor/model:free', 'no-training-documented', [
            'name' => 'OpenRouter', 'preset' => 'openrouter', 'base_url' => 'https://openrouter.ai/api/v1', 'models_cache' => ['vendor/model:free'],
        ]);
        $account = array_fill_keys(['usage', 'usage_daily', 'usage_weekly', 'usage_monthly', 'byok_usage', 'byok_usage_daily', 'byok_usage_weekly', 'byok_usage_monthly'], 0);
        Http::fake([
            'https://openrouter.ai/api/v1/key' => Http::response(['data' => $account + [
                'is_free_tier' => true,
                'is_management_key' => false,
                'is_provisioning_key' => false,
                'free_model_daily_requests' => ['limit' => 50, 'used' => 45, 'remaining' => 5],
            ]]),
            'https://openrouter.ai/api/v1/models*' => function ($request) {
                // The model is free but has no current ZDR endpoint.
                return Http::response(['data' => str_contains($request->url(), 'zdr=true') ? [] : [
                    ['id' => 'vendor/model:free', 'pricing' => ['prompt' => '0', 'completion' => '0', 'request' => '0']],
                ]]);
            },
        ]);

        $this->getJson('/api/modelfabric/v1/models', [
            'Authorization' => 'Bearer '.$this->token(),
            'X-ModelFabric-Policy' => 'strict-free-cloud',
            'X-ModelFabric-Request-Digest' => str_repeat('a', 64),
        ])->assertOk()->assertJsonPath('modelfabric.native_admission', null);
        Http::assertSentCount(2);
        Http::assertSent(fn ($request): bool => $request->method() === 'GET'
            && str_contains($request->url(), '/models?')
            && str_contains($request->url(), 'max_price=0')
            && str_contains($request->url(), 'zdr=true'));
        Http::assertNotSent(fn ($request): bool => $request->method() === 'POST');
    }

    public function test_native_ticket_consume_rechecks_private_source_consent_on_stale_token(): void
    {
        $this->evidenced('vendor/model:free', 'no-training-documented', [
            'name' => 'OpenRouter', 'preset' => 'openrouter', 'base_url' => 'https://openrouter.ai/api/v1', 'models_cache' => ['vendor/model:free'],
        ]);
        $this->fakeNativeOpenRouter('unused');
        $plain = $this->token();
        $stale = AiModelToken::query()->firstOrFail();
        $body = ['model' => 'modelfabric-auto', 'messages' => [['role' => 'user', 'content' => 'synthetic patch']]];
        $ticket = $this->nativeTicket($plain, $body);
        $digest = hash('sha256', "https://kmjtechno.com/api/modelfabric/v1/chat/completions\n".$plain."\n".json_encode($body, JSON_THROW_ON_ERROR));
        AiModelToken::query()->whereKey($stale->id)->update(['private_source' => false]);
        $this->assertTrue($stale->private_source);
        $this->assertNull(app(NativeCodingAdmissionTicket::class)->consume($stale, $ticket, $digest));
        Http::assertSentCount(2);
        Http::assertNotSent(fn ($request): bool => $request->method() === 'POST');
    }

    public function test_native_ticket_is_not_admitted_when_cache_consumption_fails(): void
    {
        $this->evidenced('vendor/model:free', 'no-training-documented', [
            'name' => 'OpenRouter', 'preset' => 'openrouter', 'base_url' => 'https://openrouter.ai/api/v1', 'models_cache' => ['vendor/model:free'],
        ]);
        $this->fakeNativeOpenRouter('unused');
        $plain = $this->token();
        $token = AiModelToken::query()->firstOrFail();
        $body = ['model' => 'modelfabric-auto', 'messages' => [['role' => 'user', 'content' => 'synthetic patch']]];
        $ticket = $this->nativeTicket($plain, $body);
        $digest = hash('sha256', "https://kmjtechno.com/api/modelfabric/v1/chat/completions\n".$plain."\n".json_encode($body, JSON_THROW_ON_ERROR));
        $key = 'modelfabric:native-ticket:'.hash('sha256', $ticket);
        $entry = Cache::get($key);
        $this->assertIsArray($entry);
        $cache = Cache::getFacadeRoot();
        $lock = Mockery::mock(Lock::class);
        $lock->shouldReceive('get')->once()->andReturnUsing(static fn (callable $callback) => $callback());

        try {
            Cache::shouldReceive('lock')->once()->with($key.':lock', 10)->andReturn($lock);
            Cache::shouldReceive('get')->once()->with($key)->andReturn($entry);
            Cache::shouldReceive('forget')->once()->with($key)->andReturn(false);

            $this->assertNull(app(NativeCodingAdmissionTicket::class)->consume($token, $ticket, $digest));
        } finally {
            Cache::swap($cache);
        }

        Http::assertSentCount(2);
        Http::assertNotSent(fn ($request): bool => $request->method() === 'POST');
    }

    /** @param array<string, mixed> $body */
    private function nativeTicket(string $plain, array $body): string
    {
        $digest = hash('sha256', "https://kmjtechno.com/api/modelfabric/v1/chat/completions\n".$plain."\n".json_encode($body, JSON_THROW_ON_ERROR));
        $response = $this->getJson('/api/modelfabric/v1/models', [
            'Authorization' => 'Bearer '.$plain,
            'X-ModelFabric-Policy' => 'strict-free-cloud',
            'X-ModelFabric-Request-Digest' => $digest,
        ])->assertOk()->assertJsonPath('modelfabric.native_admission.request_digest', $digest);
        $ticket = $response->json('modelfabric.native_admission.ticket');
        $this->assertIsString($ticket);

        return $ticket;
    }

    private function fakeNativeOpenRouter(string $content, string $finish = 'stop', int $remaining = 5, int|string|null $reportedCost = 0): void
    {
        $account = array_fill_keys(['usage', 'usage_daily', 'usage_weekly', 'usage_monthly', 'byok_usage', 'byok_usage_daily', 'byok_usage_weekly', 'byok_usage_monthly'], 0);
        Http::fake([
            'https://openrouter.ai/api/v1/key' => Http::response(['data' => $account + [
                'is_free_tier' => true,
                'is_management_key' => false,
                'is_provisioning_key' => false,
                'free_model_daily_requests' => ['limit' => 50, 'used' => 50 - $remaining, 'remaining' => $remaining],
            ]]),
            'https://openrouter.ai/api/v1/models*' => Http::response(['data' => [['id' => 'vendor/model:free', 'pricing' => ['prompt' => '0', 'completion' => '0', 'request' => '0']]]]),
            'https://openrouter.ai/api/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => $content], 'finish_reason' => $finish]],
                'usage' => ['cost' => $reportedCost],
            ]),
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

    /** @param array<string, mixed> $overrides */
    private function evidenced(string $model, string $handling = 'no-training-documented', array $overrides = []): void
    {
        $provider = AiProvider::query()->create($overrides + $this->providerRow());
        AiModelEvidence::query()->create([
            'organization_id' => $this->org,
            'ai_provider_id' => $provider->id,
            'model_id' => $model,
            'price_evidence_url' => 'https://example.com/pricing',
            'price_evidence_note' => 'Pricing page lists this model at zero cost.',
            'verified_at' => now(),
            'expires_at' => now()->addDays(10),
            'data_handling' => $handling,
            'capabilities' => ['chat', 'code'],
        ]);
    }

    /** @return array<string, mixed> */
    private function providerRow(): array
    {
        return [
            'organization_id' => $this->org,
            'name' => 'Groq',
            'preset' => 'groq',
            'kind' => 'openai-compatible',
            'base_url' => 'https://api.groq.com/openai/v1',
            'api_key' => 'sk-test-key-123456',
            'key_last4' => '3456',
            'enabled' => true,
            'free_only' => true,
            'health' => 'ok',
            'health_checked_at' => now(),
            'models_cache' => ['llama-free'],
            'models_checked_at' => now(),
        ];
    }
}
