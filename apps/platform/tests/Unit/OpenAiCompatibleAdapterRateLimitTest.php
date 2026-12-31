<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\AiProviders\EndpointGuard;
use App\Services\AiProviders\ModelFabricPresetRules;
use App\Services\AiProviders\ModelFabricRuleApplier;
use App\Services\AiProviders\OpenAiCompatibleAdapter;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

final class OpenAiCompatibleAdapterRateLimitTest extends TestCase
{
    public function test_parses_groq_daily_reset_duration_strings(): void
    {
        $adapter = new OpenAiCompatibleAdapter(new EndpointGuard);
        $method = new ReflectionMethod(OpenAiCompatibleAdapter::class, 'dailyResetSeconds');
        $method->setAccessible(true);

        $this->assertSame(180, $method->invoke($adapter, '2m59.56s'));
        $this->assertSame(3910, $method->invoke($adapter, '1h5m10s'));
        $this->assertSame(45, $method->invoke($adapter, '45s'));
        $this->assertNull($method->invoke($adapter, ''));
        $this->assertNull($method->invoke($adapter, 'invalid'));
        $this->assertNull($method->invoke($adapter, '25h0m0s'));
    }

    public function test_preset_specs_include_sambanova_and_default_daily_monthly_caps(): void
    {
        $specs = ModelFabricPresetRules::PRESET_SPECS;

        $this->assertArrayHasKey('sambanova', $specs);
        $this->assertSame(18, $specs['sambanova']['default_daily_cap']);
        foreach ($specs as $preset => $spec) {
            foreach ($spec['patterns'] as $pattern) {
                $this->assertNull(
                    ModelFabricRuleApplier::patternError($pattern),
                    "Preset {$preset} pattern {$pattern} must pass ModelFabricRuleApplier::patternError()"
                );
            }
        }
        $this->assertContains('MiniMax-M3*', $specs['sambanova']['patterns']);
        $this->assertContains('gemma-4-31B*', $specs['sambanova']['patterns']);
        $this->assertContains('gpt-oss-120*', $specs['sambanova']['patterns']);
        $this->assertContains('GLM-5.3', $specs['sambanova']['exact_models']);
        $this->assertSame(900, $specs['cohere']['default_monthly_cap']);
        $this->assertSame(900, $specs['groq']['default_daily_cap']);
        $this->assertSame('no-training-documented', $specs['groq']['data_handling']);
        $this->assertSame(1400, $specs['gemini']['default_daily_cap']);
    }

    public function test_per_model_daily_caps_protect_limited_free_models(): void
    {
        $this->assertSame(18, ModelFabricPresetRules::modelDailyCap('sambanova', 'GLM-5.3'));
        $this->assertSame(45, ModelFabricPresetRules::modelDailyCap('openrouter', 'meta-llama/llama-3.3-70b-instruct:free'));
        $this->assertNull(ModelFabricPresetRules::modelDailyCap('openrouter', 'openai/gpt-4o'));
        $this->assertSame(200, ModelFabricPresetRules::modelDailyCap('gemini', 'models/gemini-2.5-flash'));
        $this->assertSame(1000, ModelFabricPresetRules::modelDailyCap('gemini', 'models/gemma-4-31b-it'));
        $this->assertSame(900, ModelFabricPresetRules::modelDailyCap('groq', 'llama-3.3-70b-versatile'));
        $this->assertSame(10000, ModelFabricPresetRules::modelDailyCap('groq', 'llama-3.1-8b-instant'));
    }
}
