<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\AiProviders\ModelFabricPresetRules;
use PHPUnit\Framework\TestCase;

final class ModelFabricV3Sprint3Test extends TestCase
{
    public function test_preset_rules_assign_chat_and_code_capabilities_to_coding_models(): void
    {
        foreach ([
            'qwen/qwen2.5-coder-*',
            'Qwen/Qwen3-Coder-*',
            'codestral-*',
            'devstral-small*',
            'deepseek-ai/DeepSeek-V3*',
            'llama-3.3-70b-*',
            'GLM-5.3',
            'MiniMax-M3*',
            'models/gemini-2.5-flash*',
            'command-a-03-*',
        ] as $codingPattern) {
            $this->assertSame(
                ['chat', 'code'],
                ModelFabricPresetRules::capabilitiesForPattern($codingPattern),
                "{$codingPattern} should be tagged for both chat and code",
            );
        }

        foreach ([
            'llama-3.1-8b-*',
            'models/gemma-3-*',
            'ministral-*',
            'LiquidAI/LFM*',
        ] as $chatOnlyPattern) {
            $this->assertSame(
                ['chat'],
                ModelFabricPresetRules::capabilitiesForPattern($chatOnlyPattern),
                "{$chatOnlyPattern} should remain chat-only",
            );
        }
    }

    public function test_sambanova_provider_cap_allows_five_sibling_models_while_per_model_cap_stays_18(): void
    {
        $this->assertSame(90, ModelFabricPresetRules::PRESET_SPECS['sambanova']['default_daily_cap']);
        $this->assertSame(18, ModelFabricPresetRules::modelDailyCap('sambanova', 'GLM-5.3'));
        $this->assertSame(18, ModelFabricPresetRules::modelDailyCap('sambanova', 'MiniMax-M3'));
        $this->assertSame(18, ModelFabricPresetRules::modelDailyCap('sambanova', 'gemma-4-31B-it'));
    }
}
