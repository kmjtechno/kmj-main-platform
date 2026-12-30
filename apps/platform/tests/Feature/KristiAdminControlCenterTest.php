<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AiModelRequest;
use App\Models\AiProvider;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class KristiAdminControlCenterTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_from_operator_kristi(): void
    {
        $this->get('/operator/kristi')
            ->assertRedirect('/login');
    }

    public function test_regular_user_receives_forbidden_on_operator_kristi(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get('/operator/kristi')
            ->assertForbidden();
    }

    public function test_owner_without_password_confirmation_is_redirected_from_operator_kristi(): void
    {
        $owner = $this->platformOwner();

        $this->actingAs($owner)
            ->get('/operator/kristi')
            ->assertRedirect();
    }

    public function test_passkey_owner_can_view_kristi_control_center_with_expanded_pool(): void
    {
        $owner = $this->platformOwner();

        $response = $this->actingAs($owner)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get('/operator/kristi');

        $response
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertInertia(fn (Assert $page) => $page
                ->component('operator-kristi')
                ->where('owner.id', $owner->id)
                ->where('owner.passkeyEnrolled', true)
                ->where('policy.paidFallback', false)
                ->where('policy.noFreeRouteStatus', 'NO_FREE_ROUTE_AVAILABLE')
                ->has('capabilities', 8)
                ->has('freeLlmPool', 13)
                ->where('freeLlmPool.0.id', 'modelfabric')
                ->where('freeLlmPool.1.id', 'groq')
                ->where('freeLlmPool.2.id', 'cloudflare')
                ->where('freeLlmPool.3.id', 'openrouter')
                ->where('freeLlmPool.4.id', 'gemini')
                ->where('freeLlmPool.5.id', 'nvidia')
                ->where('freeLlmPool.6.id', 'sambanova')
                ->where('freeLlmPool.7.id', 'cerebras')
                ->where('freeLlmPool.8.id', 'mistral')
                ->where('freeLlmPool.9.id', 'cohere')
                ->where('freeLlmPool.10.id', 'huggingface')
                ->where('freeLlmPool.11.id', 'kilo-free')
                ->where('freeLlmPool.12.id', 'ollama')
                ->where('freeLlmPool.3.sensitiveAllowed', false)
                ->where('freeLlmPool.4.sensitiveAllowed', false)
                ->where('freeLlmPool.5.sensitiveAllowed', false)
                ->where('freeLlmPool.6.sensitiveAllowed', true)
                ->where('freeLlmPool.8.sensitiveAllowed', false)
                ->where('freeLlmPool.9.sensitiveAllowed', false)
                ->where('supremeOrchestrator.version', 'v4.6')
                ->where('supremeOrchestrator.mode', 'HUMAN_ON_THE_LOOP_L3_L4')
                ->where('supremeOrchestrator.cycleIntervalMinutes', 5)
                ->where('supremeOrchestrator.hourlyAutoRetryCap', 3)
                ->has('supremeOrchestrator.tiers', 4)
                ->has('supremeOrchestrator.ecosystemProducts', 8),
            );
    }

    public function test_kristi_control_center_reflects_connected_modelfabric_providers_and_headroom(): void
    {
        $owner = $this->platformOwner();
        $orgId = (string) Str::uuid();
        DB::table('organizations')->insert([
            'id' => $orgId,
            'name' => 'KMJ Owner Org',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Config::set('ai_providers.free_models.groq', ['llama-3.3-70b-versatile']);
        Config::set('ai_providers.free_models.sambanova', ['Meta-Llama-3.3-70B-Instruct']);

        AiProvider::query()->create([
            'organization_id' => $orgId,
            'name' => 'Groq',
            'preset' => 'groq',
            'kind' => 'openai-compatible',
            'base_url' => 'https://api.groq.com/openai/v1',
            'api_key' => 'gsk-test-token-1234',
            'key_last4' => '1234',
            'free_only' => true,
            'enabled' => true,
            'health' => 'ok',
            'daily_request_cap' => 100,
            'models_cache' => ['llama-3.3-70b-versatile', 'llama-3.1-8b-instant'],
            'models_checked_at' => now(),
            'created_by' => $owner->id,
        ]);

        AiProvider::query()->create([
            'organization_id' => $orgId,
            'name' => 'gemini',
            'preset' => 'gemini',
            'kind' => 'openai-compatible',
            'base_url' => 'https://generativelanguage.googleapis.com/v1beta/openai',
            'api_key' => 'gemini-test-token-5678',
            'key_last4' => '5678',
            'free_only' => true,
            'enabled' => true,
            'health' => 'ok',
            'models_cache' => ['models/gemini-2.5-flash'],
            'models_checked_at' => now(),
            'created_by' => $owner->id,
        ]);

        $sambanova = AiProvider::query()->create([
            'organization_id' => $orgId,
            'name' => 'SambaNova',
            'preset' => 'sambanova',
            'kind' => 'openai-compatible',
            'base_url' => 'https://api.sambanova.ai/v1',
            'api_key' => 'sn-test-token-9999',
            'key_last4' => '9999',
            'free_only' => true,
            'enabled' => true,
            'health' => 'ok',
            'daily_request_cap' => 10,
            'models_cache' => ['Meta-Llama-3.3-70B-Instruct'],
            'models_checked_at' => now(),
            'created_by' => $owner->id,
        ]);

        for ($i = 0; $i < 9; $i++) {
            AiModelRequest::query()->create([
                'organization_id' => $orgId,
                'ai_provider_id' => $sambanova->id,
                'model_id' => 'Meta-Llama-3.3-70B-Instruct',
                'outcome' => 'ok',
                'error_code' => null,
                'latency_ms' => 120,
            ]);
        }

        $this->actingAs($owner)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get('/operator/kristi')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('freeLlmPool.0.configured', true)
                ->where('freeLlmPool.0.admittedModels', 2)
                ->where('freeLlmPool.1.configured', true)
                ->where('freeLlmPool.1.admittedModels', 1)
                ->where('freeLlmPool.1.statusLabel', 'Connected · 1 free · 100% headroom')
                ->where('freeLlmPool.4.configured', true)
                ->where('freeLlmPool.4.admittedModels', 0)
                ->where('freeLlmPool.6.configured', true)
                ->where('freeLlmPool.6.admittedModels', 1)
                ->where('freeLlmPool.6.statusLabel', 'Connected · 1 free · Near cap (shifting)'),
            );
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
            'name' => 'Kristi admin owner passkey',
            'credential_id' => 'kristi-admin-owner-credential',
            'credential' => '{}',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user;
    }
}
