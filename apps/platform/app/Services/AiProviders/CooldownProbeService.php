<?php

declare(strict_types=1);

namespace App\Services\AiProviders;

use App\Models\AiProvider;
use Illuminate\Support\Facades\Cache;

/**
 * Probe-based early recovery for heuristically benched providers.
 *
 * Design adopted from the MIT-licensed FreeLLMAPI project (server/src/services/cooldown-probe.ts):
 * - Never probes authoritative cooldowns (explicit Retry-After or daily quota resets).
 * - Never extends an existing cooldown on failed probe; only backs off the next probe attempt.
 * - Bounds probes per pass to prevent thundering herds.
 * - Clears the heuristic cooldown immediately when a cheap read-only probe succeeds.
 */
final class CooldownProbeService
{
    private const BASE_BACKOFF_SECONDS = 30;

    private const MAX_BACKOFF_SECONDS = 300;

    /**
     * Mark a provider cooldown as authoritative (e.g., explicit Retry-After or daily cap)
     * so the early-recovery prober will leave it alone until the provider's stated window ends.
     */
    public static function markAuthoritativeCooldown(string $providerId, int $ttlSeconds): void
    {
        if ($ttlSeconds <= 0) {
            return;
        }

        Cache::put(self::authoritativeKey($providerId), true, $ttlSeconds);
    }

    public static function isAuthoritativeCooldown(string $providerId): bool
    {
        return Cache::get(self::authoritativeKey($providerId)) === true;
    }

    /**
     * Probe up to $maxPerPass heuristically cooled providers using a cheap, side-effect-free callback.
     *
     * @param  list<AiProvider>  $providers
     * @param  callable(AiProvider): bool  $probeCallback
     * @return array{probed: int, recovered: int, skipped_authoritative: int, skipped_backoff: int}
     */
    public function probeHeuristicCooldowns(
        array $providers,
        callable $probeCallback,
        int $maxPerPass = 5,
        bool $disabled = false,
        ?int $nowTimestamp = null,
    ): array {
        $stats = [
            'probed' => 0,
            'recovered' => 0,
            'skipped_authoritative' => 0,
            'skipped_backoff' => 0,
        ];

        if ($disabled || $maxPerPass <= 0) {
            return $stats;
        }

        $now = $nowTimestamp ?? time();

        foreach ($providers as $provider) {
            if ($stats['probed'] >= $maxPerPass) {
                break;
            }

            $coolingUntil = Cache::get('modelfabric:cooldown:'.$provider->id);
            if (! is_int($coolingUntil) || $coolingUntil <= $now) {
                continue;
            }

            if (self::isAuthoritativeCooldown($provider->id)) {
                $stats['skipped_authoritative']++;

                continue;
            }

            $nextProbeAt = Cache::get(self::nextProbeKey($provider->id));
            if (is_int($nextProbeAt) && $nextProbeAt > $now) {
                $stats['skipped_backoff']++;

                continue;
            }

            $stats['probed']++;

            if ($probeCallback($provider) === true) {
                Cache::forget('modelfabric:cooldown:'.$provider->id);
                Cache::forget('modelfabric:fail:'.$provider->id);
                Cache::forget(self::nextProbeKey($provider->id));
                Cache::forget(self::probeFailuresKey($provider->id));
                $stats['recovered']++;
            } else {
                $failures = (int) Cache::get(self::probeFailuresKey($provider->id), 0) + 1;
                $delay = min(self::MAX_BACKOFF_SECONDS, self::BASE_BACKOFF_SECONDS * (1 << min($failures - 1, 4)));
                Cache::put(self::probeFailuresKey($provider->id), $failures, self::MAX_BACKOFF_SECONDS * 2);
                Cache::put(self::nextProbeKey($provider->id), $now + $delay, $delay + 60);
            }
        }

        return $stats;
    }

    private static function authoritativeKey(string $providerId): string
    {
        return 'modelfabric:cooldown-authoritative:'.$providerId;
    }

    private static function nextProbeKey(string $providerId): string
    {
        return 'modelfabric:cooldown-probe:next:'.$providerId;
    }

    private static function probeFailuresKey(string $providerId): string
    {
        return 'modelfabric:cooldown-probe:fails:'.$providerId;
    }
}
