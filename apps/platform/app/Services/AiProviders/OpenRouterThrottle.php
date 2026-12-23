<?php

declare(strict_types=1);

namespace App\Services\AiProviders;

final class OpenRouterThrottle
{
    public const SOURCE_ACCOUNT_MINUTE = 'account_minute';

    public const SOURCE_UPSTREAM_POOL = 'upstream_shared_pool';

    public const SOURCE_UNKNOWN = 'unknown';

    /** @var list<string> */
    private const ACCOUNT_MINUTE_SOURCES = [
        'account',
        'account_minute',
        'account-minute',
        'account_rpm',
        'free-models-per-min',
        'free_models_per_min',
        'key',
        'user',
        'org',
        'organization',
        'platform',
    ];

    /** @var list<string> */
    private const UPSTREAM_POOL_SOURCES = [
        'upstream',
        'upstream_shared_pool',
        'upstream-shared-pool',
        'upstream_provider',
        'provider',
        'shared_pool',
        'shared-pool',
        'pool',
    ];

    public static function delay(?int $hint, ?string $remaining, ?string $reset, int $now): ?int
    {
        // OpenRouter reports exhausted platform windows in Unix milliseconds.
        // Ignore ambiguous units, stale responses and implausible windows.
        if ($remaining !== '0' || ! is_string($reset) || preg_match('/\A[1-9]\d{12}\z/', $reset) !== 1) {
            return $hint;
        }
        $seconds = intdiv((int) $reset + 999, 1000) - $now;
        if ($seconds < 1 || $seconds > 86401) {
            return $hint;
        }

        return max($hint ?? 0, $seconds);
    }

    public static function key(string $provider, string $model): string
    {
        return 'modelfabric:recent-429:'.hash('sha256', $provider.'|'.$model);
    }

    public static function sourceKey(string $provider): string
    {
        return 'modelfabric:openrouter-429-source:'.$provider;
    }

    /**
     * Classify OpenRouter error.metadata.limit_source into a fixed allowlisted label.
     * Never returns or caches raw error bodies, arbitrary strings, or secrets.
     */
    public static function classifyLimitSource(mixed $limitSource): string
    {
        if (! is_string($limitSource) || strlen($limitSource) > 64 || str_contains($limitSource, "\0")) {
            return self::SOURCE_UNKNOWN;
        }
        $normalized = strtolower(trim($limitSource));
        if ($normalized === '') {
            return self::SOURCE_UNKNOWN;
        }
        if (in_array($normalized, self::ACCOUNT_MINUTE_SOURCES, true)) {
            return self::SOURCE_ACCOUNT_MINUTE;
        }
        if (in_array($normalized, self::UPSTREAM_POOL_SOURCES, true)) {
            return self::SOURCE_UPSTREAM_POOL;
        }

        return self::SOURCE_UNKNOWN;
    }

    public static function allowlistedSource(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        return in_array($value, [
            self::SOURCE_ACCOUNT_MINUTE,
            self::SOURCE_UPSTREAM_POOL,
            self::SOURCE_UNKNOWN,
        ], true) ? $value : null;
    }

    /**
     * Stable partition for fresh tickets only. Never add a route or retry a dispatch.
     *
     * @param  array<int, array<string, mixed>>  $routes
     * @return list<array<string, mixed>>
     */
    public static function rank(array $routes, callable $recent): array
    {
        $ready = [];
        $deferred = [];
        foreach ($routes as $route) {
            if ($recent(self::key((string) $route['provider_id'], (string) $route['model']))) {
                $deferred[] = $route;
            } else {
                $ready[] = $route;
            }
        }

        return [...$ready, ...$deferred];
    }
}
