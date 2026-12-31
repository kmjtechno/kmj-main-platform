<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\AiProviders\ModelCatalog;
use App\Services\AiProviders\ModelFabricOwnerQuota;
use App\Services\AiProviders\ModelFabricPresetRules;
use App\Services\AiProviders\ModelFabricQuotaRadar;
use App\Services\AiProviders\ModelFabricRuleApplier;
use PHPUnit\Framework\TestCase;

final class ModelFabricV3Sprint4Test extends TestCase
{
    public function test_sprint4_expanded_free_patterns_are_present_and_pass_rule_applier_guards(): void
    {
        $specs = ModelFabricPresetRules::PRESET_SPECS;

        $expected = [
            'gemini' => ['models/gemini-flash-lite-latest*'],
            'nvidia' => [
                'meta/llama-4-*',
                'qwen/qwen3.*',
                'mistralai/devstral-*',
                'mistralai/codestral-*',
                'mistralai/mistral-*',
                'mistralai/magistral-*',
                'minimaxai/minimax-m*',
            ],
            'huggingface' => [
                'Qwen/Qwen3.5-*',
                'Qwen/Qwen3-Next-*',
                'meta-llama/Llama-4-*',
                'mistralai/Devstral-*',
                'mistralai/Mistral-Small-*',
                'mistralai/Magistral-*',
                'MiniMaxAI/MiniMax-M*',
                'nvidia/Llama-3.3-*',
                'nvidia/NVIDIA-Nemotron-*',
            ],
            'groq' => ['moonshotai/kimi-k2*'],
            'mistral' => ['devstral-2*', 'magistral-medium-*', 'mistral-large-*'],
            'cohere' => ['command-a-reasoning-*', 'command-a-vision-*', 'c4ai-aya-expanse-*'],
            'cerebras' => ['gpt-oss-120b*', 'zai-glm-4.*'],
        ];

        foreach ($expected as $preset => $patterns) {
            $this->assertArrayHasKey($preset, $specs);
            foreach ($patterns as $pattern) {
                $this->assertContains($pattern, $specs[$preset]['patterns']);
                $this->assertNull(
                    ModelFabricRuleApplier::patternError($pattern),
                    "Sprint 4 pattern {$pattern} for {$preset} must pass ModelFabricRuleApplier::patternError()"
                );
            }
        }
    }

    public function test_sprint4_frontier_patterns_receive_chat_and_code_capabilities(): void
    {
        foreach ([
            'mistralai/devstral-*',
            'mistral-large-*',
            'magistral-medium-*',
            'nvidia/NVIDIA-Nemotron-3-Ultra',
            'Qwen/Qwen3.5-*',
            'MiniMaxAI/MiniMax-M2*',
            'moonshotai/kimi-k2*',
        ] as $pattern) {
            $this->assertSame(['chat', 'code'], ModelFabricPresetRules::capabilitiesForPattern($pattern));
        }
    }

    public function test_model_catalog_tiers_and_coding_hints_align_with_sprint4_frontier_models(): void
    {
        $catalog = new ModelCatalog;

        $this->assertSame(['tier' => 3, 'coding' => true], $catalog->info('magistral-medium-2506'));
        $this->assertSame(['tier' => 3, 'coding' => true], $catalog->info('mistral-large-latest'));
        $this->assertSame(['tier' => 3, 'coding' => false], $catalog->info('command-a-reasoning-08-2025'));
        $this->assertSame(['tier' => 2, 'coding' => true], $catalog->info('Qwen/Qwen3.5-72B-Instruct'));
        $this->assertSame(['tier' => 2, 'coding' => false], $catalog->info('models/gemini-flash-latest'));
        $this->assertSame(['tier' => 2, 'coding' => false], $catalog->info('mistralai/mistral-small-3.1-24b-instruct'));
    }

    public function test_sprint6_per_model_daily_caps_trigger_proactive_shift_at_75_percent(): void
    {
        $cap = ModelFabricPresetRules::modelDailyCap('sambanova', 'DeepSeek-R1-0528');
        $this->assertSame(18, $cap);

        $under = ModelFabricOwnerQuota::modelPressure(['daily' => 13], $cap);
        $this->assertFalse($under['near']);
        $this->assertNull($under['exhausted']);

        $at75 = ModelFabricOwnerQuota::modelPressure(['daily' => 14], $cap);
        $this->assertTrue($at75['near']);
        $this->assertNull($at75['exhausted']);

        $exhausted = ModelFabricOwnerQuota::modelPressure(['daily' => 18], $cap);
        $this->assertTrue($exhausted['near']);
        $this->assertSame('model_daily_cap_reached', $exhausted['exhausted']);

        $forecast = ModelFabricQuotaRadar::forecast(null, null, modelCap: $cap, modelUsed: 14);
        $this->assertTrue($forecast['near_limit']);
        $this->assertSame('near_limit', $forecast['status']);
    }
}
