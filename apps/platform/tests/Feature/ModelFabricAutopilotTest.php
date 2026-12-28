<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AiModelEvidence;
use App\Models\AiModelRule;
use App\Models\AiProvider;
use App\Models\User;
use App\Services\AiProviders\ModelFabricPresetRules;
use App\Services\AiProviders\ModelFabricRuleApplier;
use App\Services\AiProviders\ProviderManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class ModelFabricAutopilotTest extends TestCase
{
    use RefreshDatabase;

    public function test_auto_admits_official_free_chat_models_and_excludes_non_chat(): void
    {
        $owner = $this->platformOwner();
        $orgId = $this->organization();

        $gemini = $this->provider($orgId, $owner->id, 'gemini', 'gemini', [
            'models/gemini-2.5-flash',
            'models/gemini-2.5-flash-tts',
            'models/gemini-2.5-flash-image',
            'models/gemini-2.0-flash',
        ]);
        $nvidia = $this->provider($orgId, $owner->id, 'kmjtechno', 'nvidia', [
            'meta/llama-3.3-70b-instruct',
            'qwen/qwen2.5-coder-32b-instruct',
        ]);
        $cohere = $this->provider($orgId, $owner->id, 'Cohre', 'cohere', [
            'command-a-03-2025',
            'command-r-plus-08-2024',
        ]);

        $presetRules = app(ModelFabricPresetRules::class);
        $applier = app(ModelFabricRuleApplier::class);
        $manager = app(ProviderManager::class);

        $gRes = $presetRules->ensureForProvider($gemini, $owner->id);
        $this->assertSame(2, $gRes['created']);
        $applier->apply($gemini);
        $geminiAdmitted = $manager->admittedFreeModels($gemini->fresh());
        $this->assertEqualsCanonicalizing(['models/gemini-2.5-flash', 'models/gemini-2.0-flash'], $geminiAdmitted);

        $nRes = $presetRules->ensureForProvider($nvidia, $owner->id);
        $this->assertSame(2, $nRes['created']);
        $applier->apply($nvidia);
        $this->assertCount(2, $manager->admittedFreeModels($nvidia->fresh()));

        $cRes = $presetRules->ensureForProvider($cohere, $owner->id);
        $this->assertSame(2, $cRes['created']);
        $applier->apply($cohere);
        $this->assertCount(2, $manager->admittedFreeModels($cohere->fresh()));
    }

    public function test_never_overrides_revoked_rule_or_revoked_evidence(): void
    {
        $owner = $this->platformOwner();
        $orgId = $this->organization();
        $gemini = $this->provider($orgId, $owner->id, 'gemini', 'gemini', ['models/gemini-2.5-flash']);

        AiModelRule::query()->create([
            'organization_id' => $orgId,
            'ai_provider_id' => $gemini->id,
            'model_pattern' => 'models/gemini-2.5-flash*',
            'price_evidence_url' => 'https://ai.google.dev/gemini-api/docs/pricing',
            'price_evidence_note' => 'Explicitly revoked by owner',
            'data_handling' => 'may_train',
            'capabilities' => ['chat'],
            'attested_by' => $owner->id,
            'attested_at' => now()->subDays(5),
            'expires_at' => now()->addDays(20),
            'revoked_at' => now(),
        ]);

        AiModelEvidence::query()->create([
            'organization_id' => $orgId,
            'ai_provider_id' => $gemini->id,
            'model_id' => 'models/gemini-2.5-flash',
            'price_evidence_url' => 'https://ai.google.dev/gemini-api/docs/pricing',
            'price_evidence_note' => 'Revoked evidence',
            'verified_at' => now()->subDays(5),
            'expires_at' => now()->addDays(20),
            'data_handling' => 'may_train',
            'capabilities' => ['chat'],
            'verified_by' => $owner->id,
            'cost_class' => 'free',
            'revoked_at' => now(),
        ]);

        $res = app(ModelFabricPresetRules::class)->ensureForProvider($gemini, $owner->id);
        $this->assertSame(0, $res['created']);
        $this->assertSame(0, $res['renewed']);
        app(ModelFabricRuleApplier::class)->apply($gemini);
        $this->assertSame([], app(ProviderManager::class)->admittedFreeModels($gemini->fresh()));
    }

    public function test_renews_expiring_preset_rule_within_seven_days(): void
    {
        $owner = $this->platformOwner();
        $orgId = $this->organization();
        $gemini = $this->provider($orgId, $owner->id, 'gemini', 'gemini', ['models/gemini-2.5-flash']);

        $rule = AiModelRule::query()->create([
            'organization_id' => $orgId,
            'ai_provider_id' => $gemini->id,
            'model_pattern' => 'models/gemini-2.5-flash*',
            'price_evidence_url' => 'https://ai.google.dev/gemini-api/docs/pricing',
            'price_evidence_note' => 'Expiring soon',
            'data_handling' => 'may_train',
            'capabilities' => ['chat'],
            'attested_by' => $owner->id,
            'attested_at' => now()->subDays(25),
            'expires_at' => now()->addDays(3),
            'revoked_at' => null,
        ]);

        $res = app(ModelFabricPresetRules::class)->ensureForProvider($gemini, $owner->id);
        $this->assertSame(0, $res['created']);
        $this->assertSame(1, $res['renewed']);
        $this->assertTrue($rule->fresh()->expires_at->greaterThan(now()->addDays(20)));
    }

    public function test_reports_secret_free_health_alerts_for_auth_failed_providers(): void
    {
        $owner = $this->platformOwner();
        $orgId = $this->organization();
        $this->provider($orgId, $owner->id, 'Hugging Face', 'huggingface', ['meta-llama/test'], 'auth_failed', 'auth_failed');

        $alerts = app(ModelFabricPresetRules::class)->healthAlerts();
        $this->assertCount(1, $alerts);
        $this->assertSame('Hugging Face', $alerts[0]['name']);
        $this->assertSame('auth_failed', $alerts[0]['health']);
        $this->assertArrayNotHasKey('api_key', $alerts[0]);
    }

    private function organization(): string
    {
        $id = (string) Str::uuid();
        DB::table('organizations')->insert([
            'id' => $id,
            'name' => 'KMJ Autopilot Org',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }

    /** @param list<string> $models */
    private function provider(
        string $orgId,
        int $ownerId,
        string $name,
        string $preset,
        array $models,
        string $health = 'ok',
        ?string $errorCode = null,
    ): AiProvider {
        return AiProvider::query()->create([
            'organization_id' => $orgId,
            'name' => $name,
            'preset' => $preset,
            'kind' => 'openai-compatible',
            'base_url' => (string) config("ai_providers.presets.{$preset}.base_url"),
            'api_key' => 'test-secret-key-'.$preset,
            'key_last4' => 'test',
            'free_only' => true,
            'enabled' => true,
            'health' => $health,
            'last_error_code' => $errorCode,
            'models_cache' => $models,
            'models_checked_at' => now(),
            'created_by' => $ownerId,
        ]);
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
            'name' => 'Autopilot owner passkey',
            'credential_id' => 'autopilot-owner-credential-'.Str::random(6),
            'credential' => '{}',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user;
    }
}
