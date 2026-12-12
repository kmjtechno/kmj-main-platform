<?php

declare(strict_types=1);

namespace App\Services\AiProviders;

use App\Models\AiModelRequest;

/**
 * Tenant-scoped, metadata-only observed transport reliability for already
 * admitted routes. This is NOT coding-task quality or provider billing proof.
 * Never calls a model, accesses prompts, or adds routes to the eligibility set.
 */
final class ModelFabricReliability
{
    private const MAX_ROWS = 500;

    private const MIN_SAMPLES = 12;

    /**
     * @param  list<array<string, mixed>>  $eligibleRoutes
     * @return array<string, array{samples: int, success_pct: int, p95_latency_ms: int}>
     */
    public function recent(string $organizationId, array $eligibleRoutes): array
    {
        $allowed = [];
        $providers = [];
        foreach ($eligibleRoutes as $route) {
            $provider = (string) ($route['provider_id'] ?? '');
            $model = (string) ($route['model'] ?? '');
            if ($provider === '' || $model === '') {
                continue;
            }
            $providers[$provider] = true;
            $allowed[$provider.'|'.$model] = true;
        }
        if ($providers === []) {
            return [];
        }

        // One bounded, tenant-scoped query regardless of number of routes.
        $rows = AiModelRequest::query()
            ->where('organization_id', $organizationId)
            ->whereIn('ai_provider_id', array_keys($providers))
            ->where('created_at', '>=', now()->subDay())
            ->orderByDesc('created_at')
            ->limit(self::MAX_ROWS)
            ->get(['ai_provider_id', 'model_id', 'outcome', 'latency_ms']);

        $counts = [];
        foreach ($rows as $row) {
            $key = $row->ai_provider_id.'|'.$row->model_id;
            if (! isset($allowed[$key])) {
                continue;
            }
            if (! isset($counts[$key])) {
                $counts[$key] = ['samples' => 0, 'ok' => 0, 'latencies' => []];
            }
            $counts[$key]['samples']++;
            if ($row->outcome === 'ok') {
                $counts[$key]['ok']++;
                // Only successful completions measure successful-route latency.
                $counts[$key]['latencies'][] = max(0, (int) $row->latency_ms);
            }
        }

        $result = [];
        foreach ($counts as $key => $observed) {
            $samples = $observed['samples'];
            if ($samples < self::MIN_SAMPLES || $observed['latencies'] === []) {
                continue;
            }
            $latencies = $observed['latencies'];
            sort($latencies, SORT_NUMERIC);
            $index = max(0, (int) ceil(count($latencies) * 0.95) - 1);
            $result[$key] = [
                'samples' => $samples,
                'success_pct' => (int) floor($observed['ok'] * 100 / $samples),
                'p95_latency_ms' => $latencies[$index],
            ];
        }

        return $result;
    }
}
