<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\AiProviders\ModelCatalog;
use App\Services\AiProviders\ModelFabricOwnerQuota;
use App\Services\AiProviders\ModelFabricQuotaRadar;
use App\Services\AiProviders\RouteScorer;
use App\Services\AiProviders\TaskProfiler;
use PHPUnit\Framework\TestCase;

final class ModelFabricV2IntelligenceTest extends TestCase
{
    public function test_task_profiler_handles_utf8_and_hinglish_intents(): void
    {
        $profiler = new TaskProfiler;

        $this->assertSame(
            TaskProfiler::SIMPLE,
            $profiler->classify([['role' => 'user', 'content' => 'नमस्ते, आज का मौसम कैसा है?']])
        );

        $this->assertSame(
            TaskProfiler::CODING,
            $profiler->classify([[
                'role' => 'user',
                'content' => 'Laravel controller me endpoint bug fix karo aur unit test likho',
            ]])
        );

        $this->assertSame(
            TaskProfiler::COMPLEX,
            $profiler->classify([[
                'role' => 'user',
                'content' => 'ModelFabric ka full audit karo aur pura system roadmap design karo',
            ]])
        );
    }

    public function test_route_scorer_shifts_away_from_low_headroom_routes_before_exhaustion(): void
    {
        $scorer = new RouteScorer(new ModelCatalog);

        $routes = [
            ['provider_id' => 'p-nearly-full', 'model' => 'llama-3.3-70b-versatile'],
            ['provider_id' => 'p-half-used', 'model' => 'llama-3.3-70b-versatile'],
            ['provider_id' => 'p-fresh-headroom', 'model' => 'llama-3.3-70b-versatile'],
        ];

        $ordered = $scorer->order($routes, TaskProfiler::CODING, static fn (string $id): array => [
            'low' => false,
            'fails' => 0,
            'priority' => 100,
            'headroom_pct' => match ($id) {
                'p-nearly-full' => 15,
                'p-half-used' => 60,
                default => 95,
            },
        ]);

        $this->assertSame('p-fresh-headroom', $ordered[0]['provider_id']);
        $this->assertSame('p-half-used', $ordered[1]['provider_id']);
        $this->assertSame('p-nearly-full', $ordered[2]['provider_id']);
    }

    public function test_model_catalog_classifies_2026_frontier_coding_models(): void
    {
        $catalog = new ModelCatalog;

        foreach (['GLM-5.3', 'MiniMax-M3', 'gpt-oss-120b', 'deepseek-ai/DeepSeek-V3', 'moonshotai/Kimi-K2'] as $model) {
            $info = $catalog->info($model);
            $this->assertSame(3, $info['tier'], "{$model} should be tier 3");
            $this->assertTrue($info['coding'], "{$model} should be coding-capable");
        }

        $small = $catalog->info('llama-3.1-8b-instant');
        $this->assertFalse($small['coding']);
    }

    public function test_per_model_owner_quota_shifts_proactively_before_exhaustion(): void
    {
        $healthy = ModelFabricOwnerQuota::modelPressure(['daily' => 10, 'recent' => 0], 18);
        $this->assertFalse($healthy['near']);
        $this->assertNull($healthy['exhausted']);
        $this->assertSame(44, $healthy['headroom_pct']);

        // At 75%+ of the model's daily limit, proactively mark near so traffic shifts BEFORE hitting 18.
        $shifting = ModelFabricOwnerQuota::modelPressure(['daily' => 14, 'recent' => 0], 18);
        $this->assertTrue($shifting['near']);
        $this->assertNull($shifting['exhausted']);
        $this->assertSame(22, $shifting['headroom_pct']);

        // At 100%, hard-skip this model while allowing sibling models to serve traffic.
        $exhausted = ModelFabricOwnerQuota::modelPressure(['daily' => 18, 'recent' => 1], 18);
        $this->assertTrue($exhausted['near']);
        $this->assertSame('model_daily_cap_reached', $exhausted['exhausted']);
        $this->assertSame(0, $exhausted['headroom_pct']);

        // Short burst protection: 2 recent calls with only 3 remaining triggers early shift.
        $burst = ModelFabricOwnerQuota::modelPressure(['daily' => 15, 'recent' => 2], 18);
        $this->assertTrue($burst['near']);
        $this->assertNull($burst['exhausted']);
    }

    public function test_quota_radar_forecasts_per_model_daily_cap_pressure(): void
    {
        $ok = ModelFabricQuotaRadar::forecast(null, null, modelCap: 18, modelUsed: 5);
        $this->assertSame('headroom_observed', $ok['status']);
        $this->assertFalse($ok['near_limit']);
        $this->assertSame(13, $ok['request_headroom']);

        $near = ModelFabricQuotaRadar::forecast(null, null, modelCap: 18, modelUsed: 14);
        $this->assertSame('near_limit', $near['status']);
        $this->assertTrue($near['near_limit']);
        $this->assertFalse($near['hard_exhausted']);
        $this->assertContains('model_daily_cap_near', $near['reasons']);

        $exhausted = ModelFabricQuotaRadar::forecast(null, null, modelCap: 18, modelUsed: 18);
        $this->assertSame('exhausted', $exhausted['status']);
        $this->assertTrue($exhausted['hard_exhausted']);
        $this->assertSame(0, $exhausted['request_headroom']);
        $this->assertContains('model_daily_cap_exhausted', $exhausted['reasons']);
    }
}
