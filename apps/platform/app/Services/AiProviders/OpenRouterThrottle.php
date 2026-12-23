<?php

declare(strict_types=1);

namespace App\Services\AiProviders;

final class OpenRouterThrottle
{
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
