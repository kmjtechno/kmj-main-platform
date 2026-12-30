<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\AiProviders\ModelCatalog;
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
            ['provider_id' => 'p-fresh-headroom', 'model' => 'llama-3.3-70b-versatile'],
        ];

        $ordered = $scorer->order($routes, TaskProfiler::CODING, static fn (string $id): array => [
            'low' => false,
            'fails' => 0,
            'priority' => 100,
            'headroom_pct' => $id === 'p-nearly-full' ? 15 : 85,
        ]);

        $this->assertSame('p-fresh-headroom', $ordered[0]['provider_id']);
        $this->assertSame('p-nearly-full', $ordered[1]['provider_id']);
    }
}
