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
        foreach ($specs['sambanova']['patterns'] as $pattern) {
            $this->assertNull(
                ModelFabricRuleApplier::patternError($pattern),
                "SambaNova pattern {$pattern} must pass ModelFabricRuleApplier::patternError()"
            );
        }
        $this->assertContains('MiniMax-M3*', $specs['sambanova']['patterns']);
        $this->assertContains('gemma-4-31B*', $specs['sambanova']['patterns']);
        $this->assertContains('gpt-oss-120*', $specs['sambanova']['patterns']);
        $this->assertSame(900, $specs['cohere']['default_monthly_cap']);
        $this->assertSame(900, $specs['groq']['default_daily_cap']);
        $this->assertSame(1400, $specs['gemini']['default_daily_cap']);
    }
}
