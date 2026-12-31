<?php

declare(strict_types=1);

namespace App\Services\AiProviders;

/**
 * Orders ALREADY ELIGIBLE routes for a task. It cannot add a route, so it can never reach a model
 * that the verified-zero planner did not admit. Easy work goes to lighter models so strong-model
 * quota is kept for hard work; routes that are about to hit their limit or keep failing sink
 * before they actually run out.
 */
final class RouteScorer
{
    public function __construct(private readonly ModelCatalog $catalog) {}

    /**
     * @param  list<array<string, mixed>>  $routes
     * @param  callable(string, string): array{low: bool, fails: int, priority?: int, samples?: int, success_pct?: int, p95_latency_ms?: int, headroom_pct?: ?int}  $signals  per provider and model
     * @return list<array<string, mixed>>
     */
    public function order(array $routes, string $profile, callable $signals): array
    {
        $desired = match ($profile) {
            TaskProfiler::COMPLEX => 3,
            TaskProfiler::CODING => 2,
            default => 1,
        };

        $scored = [];
        foreach ($routes as $index => $route) {
            $info = $this->catalog->info((string) $route['model']);
            $signal = $signals((string) $route['provider_id'], (string) $route['model']);
            $score = 10 - abs($info['tier'] - $desired) * 3;
            // A stronger model is never worse than a weaker one for hard work.
            if ($info['tier'] > $desired && $desired >= 2) {
                $score += 2;
            }
            if ($info['coding'] && $profile !== TaskProfiler::SIMPLE) {
                $score += 2;
            }
            if ($signal['low']) {
                $score -= 8;
            }
            $headroomPct = $signal['headroom_pct'] ?? null;
            if (is_int($headroomPct) && $headroomPct >= 0 && $headroomPct <= 100) {
                // Smoothly spread traffic across fresh models and shift away BEFORE exhaustion.
                $score += match (true) {
                    $headroomPct >= 80 => 3,
                    $headroomPct >= 50 => 2,
                    $headroomPct >= 25 => 1,
                    $headroomPct < 10 => -6,
                    $headroomPct < 20 => -4,
                    default => -2,
                };
            }
            $score -= min(6, $signal['fails'] * 2);
            // Transport reliability comes only from this organization's actual
            // bounded request receipts, never from model names or paid probes.
            // Small samples never change the deterministic baseline. Success
            // here is a completed transport, NOT independently solved code.
            $samples = $signal['samples'] ?? 0;
            $successPct = $signal['success_pct'] ?? null;
            $p95 = $signal['p95_latency_ms'] ?? null;
            if ($samples >= 12 && is_int($successPct) && $successPct >= 0 && $successPct <= 100) {
                $score += match (true) {
                    $successPct >= 95 => 2,
                    $successPct < 50 => -5,
                    $successPct < 75 => -3,
                    default => 0,
                };
                if (is_int($p95) && $p95 >= 0) {
                    $score += $p95 <= 2500 ? 1 : ($p95 >= 15000 ? -2 : 0);
                }
            }
            // Owner priority (lower = preferred) is a small nudge: it breaks ties and never overrides task fit.
            $score += max(-3, min(3, intdiv(100 - ($signal['priority'] ?? 100), 10)));
            $scored[] = ['score' => $score, 'index' => $index, 'route' => $route];
        }

        usort($scored, static fn (array $a, array $b): int => [$b['score'], $a['index']] <=> [$a['score'], $b['index']]);

        return array_map(static fn (array $row): array => $row['route'], $scored);
    }
}
