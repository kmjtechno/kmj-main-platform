<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AiModelRequest;
use App\Models\AiProvider;
use App\Models\User;
use App\Services\AiProviders\ModelFabricGateway;
use App\Services\AiProviders\ModelFabricPresetRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class ModelFabricV2GatewayTest extends TestCase
{
    use RefreshDatabase;

    public function test_preset_rules_auto_seed_conservative_daily_and_monthly_caps_without_overwriting_owner_caps(): void
    {
        [$orgId, $owner] = $this->seedOrgAndOwner();

        $sambanova = AiProvider::query()->create([
            'organization_id' => $orgId,
            'name' => 'SambaNova',
            'preset' => 'sambanova',
            'kind' => 'openai-compatible',
            'base_url' => 'https://api.sambanova.ai/v1',
            'api_key' => 'sn-test-key-1111',
            'key_last4' => '1111',
            'free_only' => true,
            'enabled' => true,
            'health' => 'ok',
            'models_cache' => ['Meta-Llama-3.3-70B-Instruct'],
            'models_checked_at' => now(),
            'created_by' => $owner->id,
        ]);

        $cohere = AiProvider::query()->create([
            'organization_id' => $orgId,
            'name' => 'Cohere',
            'preset' => 'cohere',
            'kind' => 'openai-compatible',
            'base_url' => 'https://api.cohere.ai/compatibility/v1',
            'api_key' => 'co-test-key-2222',
            'key_last4' => '2222',
            'free_only' => true,
            'enabled' => true,
            'health' => 'ok',
            'models_cache' => ['command-a-03-2025'],
            'models_checked_at' => now(),
            'created_by' => $owner->id,
        ]);

        $groq = AiProvider::query()->create([
            'organization_id' => $orgId,
            'name' => 'Groq',
            'preset' => 'groq',
            'kind' => 'openai-compatible',
            'base_url' => 'https://api.groq.com/openai/v1',
            'api_key' => 'gsk-test-key-3333',
            'key_last4' => '3333',
            'free_only' => true,
            'enabled' => true,
            'health' => 'ok',
            'daily_request_cap' => 250,
            'models_cache' => ['llama-3.3-70b-versatile'],
            'models_checked_at' => now(),
            'created_by' => $owner->id,
        ]);

        $presetRules = app(ModelFabricPresetRules::class);
        $presetRules->ensureForProvider($sambanova, $owner->id);
        $presetRules->ensureForProvider($cohere, $owner->id);
        $presetRules->ensureForProvider($groq, $owner->id);

        $this->assertSame(90, $sambanova->fresh()->daily_request_cap);
        $this->assertSame(900, $cohere->fresh()->monthly_request_cap);
        $this->assertSame(250, $groq->fresh()->daily_request_cap);
    }

    public function test_gateway_is_degraded_tracks_healthy_and_cooling_providers_with_hysteresis(): void
    {
        [$orgId, $owner] = $this->seedOrgAndOwner();

        $providerA = AiProvider::query()->create([
            'organization_id' => $orgId,
            'name' => 'Groq',
            'preset' => 'groq',
            'kind' => 'openai-compatible',
            'base_url' => 'https://api.groq.com/openai/v1',
            'api_key' => 'gsk-test-key-4444',
            'key_last4' => '4444',
            'free_only' => true,
            'enabled' => true,
            'health' => 'ok',
            'created_by' => $owner->id,
        ]);

        $providerB = AiProvider::query()->create([
            'organization_id' => $orgId,
            'name' => 'SambaNova',
            'preset' => 'sambanova',
            'kind' => 'openai-compatible',
            'base_url' => 'https://api.sambanova.ai/v1',
            'api_key' => 'sn-test-key-5555',
            'key_last4' => '5555',
            'free_only' => true,
            'enabled' => true,
            'health' => 'ok',
            'created_by' => $owner->id,
        ]);

        AiProvider::query()->create([
            'organization_id' => $orgId,
            'name' => 'Cerebras',
            'preset' => 'cerebras',
            'kind' => 'openai-compatible',
            'base_url' => 'https://api.cerebras.ai/v1',
            'api_key' => 'cb-test-key-7777',
            'key_last4' => '7777',
            'free_only' => true,
            'enabled' => true,
            'health' => 'ok',
            'created_by' => $owner->id,
        ]);

        $gateway = app(ModelFabricGateway::class);
        $now = now()->getTimestamp();
        $this->assertFalse($gateway->isDegraded($orgId, $now));

        $until = $now + 300;
        Cache::put('modelfabric:cooldown:'.$providerA->id, $until, 300);
        Cache::put('modelfabric:cooldown:'.$providerB->id, $until, 300);

        // First observation starts the 60s hysteresis entry grace window.
        $this->assertFalse($gateway->isDegraded($orgId, $now));
        // Sustained below-threshold health flips the gateway into degraded mode.
        $this->assertTrue($gateway->isDegraded($orgId, $now + 61));
    }

    public function test_gateway_zero_token_response_cache_serves_opt_in_public_chat_and_bypasses_private_traffic(): void
    {
        [$orgId, $owner] = $this->seedOrgAndOwner();

        Config::set('ai_providers.free_models.groq', ['llama-3.3-70b-versatile']);

        AiProvider::query()->create([
            'organization_id' => $orgId,
            'name' => 'Groq',
            'preset' => 'groq',
            'kind' => 'openai-compatible',
            'base_url' => 'https://api.groq.com/openai/v1',
            'api_key' => 'gsk-test-key-6666',
            'key_last4' => '6666',
            'free_only' => true,
            'enabled' => true,
            'health' => 'ok',
            'models_cache' => ['llama-3.3-70b-versatile'],
            'models_checked_at' => now(),
            'created_by' => $owner->id,
        ]);

        $messages = [['role' => 'user', 'content' => 'What is KMJ OmniDesk?']];
        $cacheKey = 'modelfabric:resp-cache:'.hash('sha256', $orgId.'|chat|'.(json_encode($messages) ?: ''));
        Cache::put($cacheKey, [
            'content' => 'KMJ OmniDesk is a Rust remote desktop suite.',
            'provider' => 'Groq',
            'model' => 'llama-3.3-70b-versatile',
        ], 120);

        $gateway = app(ModelFabricGateway::class);

        $cachedResult = $gateway->complete(
            $orgId,
            $messages,
            capability: 'chat',
            publicPromptsConfirmed: true,
            allowResponseCache: true,
        );

        $this->assertTrue($cachedResult['ok']);
        $this->assertSame(0, $cachedResult['attempts']);
        $this->assertTrue($cachedResult['cache_hit'] ?? false);
        $this->assertSame('KMJ OmniDesk is a Rust remote desktop suite.', $cachedResult['content']);
        $this->assertSame(0, AiModelRequest::query()->count());

        $privateResult = $gateway->complete(
            $orgId,
            $messages,
            capability: 'chat',
            privateSource: true,
            allowResponseCache: true,
        );

        $this->assertFalse($privateResult['ok']);
        $this->assertSame('native_admission_required', $privateResult['error_code']);
    }

    /**
     * @return array{0: string, 1: User}
     */
    private function seedOrgAndOwner(): array
    {
        $owner = User::factory()->create([
            'email_verified_at' => now(),
            'is_platform_owner' => true,
            'platform_owner_granted_at' => now(),
        ]);

        $orgId = (string) Str::uuid();
        DB::table('organizations')->insert([
            'id' => $orgId,
            'name' => 'KMJ Owner Org',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$orgId, $owner];
    }
}
