<?php

declare(strict_types=1);

namespace App\Services\AiProviders;

use Illuminate\Support\Facades\Cache;

/**
 * Hysteresis-guarded degraded-mode state machine for ModelFabric providers.
 *
 * Design adopted from the MIT-licensed FreeLLMAPI project (server/src/services/degradation.ts):
 * flips an organization's gateway into degraded mode only when the healthy-provider ratio
 * stays below the threshold for a sustained entry grace window, and exits only after a
 * longer sustained recovery window so transient blips never flap the state.
 */
final class DegradationTracker
{
    private const CACHE_TTL_SECONDS = 3600;

    public function __construct(
        private readonly float $healthyRatioThreshold = 0.5,
        private readonly int $minProviders = 3,
        private readonly int $entryGraceSeconds = 60,
        private readonly int $exitGraceSeconds = 120,
    ) {}

    /**
     * Evaluate provider health counts and return the updated degradation status.
     *
     * @return array{
     *     state: 'normal'|'degraded',
     *     healthy_providers: int,
     *     total_providers: int,
     *     ratio: float,
     *     degraded_at: ?int
     * }
     */
    public function evaluate(string $organizationId, int $healthyProviders, int $totalProviders, ?int $nowTimestamp = null): array
    {
        $now = $nowTimestamp ?? time();
        $safeTotal = max(0, $totalProviders);
        $safeHealthy = max(0, min($healthyProviders, $safeTotal));
        $ratio = $safeTotal === 0 ? 1.0 : $safeHealthy / $safeTotal;

        $key = $this->cacheKey($organizationId);
        $state = $this->readState($key);

        if ($safeTotal < $this->minProviders) {
            $next = [
                'state' => 'normal',
                'degraded_at' => null,
                'below_since' => null,
                'recovered_since' => null,
            ];
            Cache::put($key, $next, self::CACHE_TTL_SECONDS);

            return [
                'state' => 'normal',
                'healthy_providers' => $safeHealthy,
                'total_providers' => $safeTotal,
                'ratio' => $ratio,
                'degraded_at' => null,
            ];
        }

        $below = $ratio < $this->healthyRatioThreshold;

        if ($state['state'] === 'normal') {
            if ($below) {
                $belowSince = $state['below_since'] ?? $now;
                if (($now - $belowSince) >= $this->entryGraceSeconds) {
                    $state = [
                        'state' => 'degraded',
                        'degraded_at' => $now,
                        'below_since' => $belowSince,
                        'recovered_since' => null,
                    ];
                } else {
                    $state['below_since'] = $belowSince;
                    $state['recovered_since'] = null;
                }
            } else {
                $state['below_since'] = null;
            }
        } else {
            if (! $below) {
                $recoveredSince = $state['recovered_since'] ?? $now;
                if (($now - $recoveredSince) >= $this->exitGraceSeconds) {
                    $state = [
                        'state' => 'normal',
                        'degraded_at' => null,
                        'below_since' => null,
                        'recovered_since' => null,
                    ];
                } else {
                    $state['recovered_since'] = $recoveredSince;
                }
            } else {
                $state['recovered_since'] = null;
            }
        }

        Cache::put($key, $state, self::CACHE_TTL_SECONDS);

        return [
            'state' => $state['state'],
            'healthy_providers' => $safeHealthy,
            'total_providers' => $safeTotal,
            'ratio' => $ratio,
            'degraded_at' => $state['degraded_at'],
        ];
    }

    public function isDegraded(string $organizationId): bool
    {
        return $this->readState($this->cacheKey($organizationId))['state'] === 'degraded';
    }

    /**
     * @return array{state: 'normal'|'degraded', degraded_at: ?int, below_since: ?int, recovered_since: ?int}
     */
    private function readState(string $key): array
    {
        $raw = Cache::get($key);
        if (! is_array($raw)) {
            return [
                'state' => 'normal',
                'degraded_at' => null,
                'below_since' => null,
                'recovered_since' => null,
            ];
        }

        return [
            'state' => ($raw['state'] ?? null) === 'degraded' ? 'degraded' : 'normal',
            'degraded_at' => is_int($raw['degraded_at'] ?? null) ? $raw['degraded_at'] : null,
            'below_since' => is_int($raw['below_since'] ?? null) ? $raw['below_since'] : null,
            'recovered_since' => is_int($raw['recovered_since'] ?? null) ? $raw['recovered_since'] : null,
        ];
    }

    private function cacheKey(string $organizationId): string
    {
        return 'modelfabric:degradation:'.$organizationId;
    }
}
