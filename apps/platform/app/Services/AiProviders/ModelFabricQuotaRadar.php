<?php

declare(strict_types=1);

namespace App\Services\AiProviders;

/**
 * Advisory, no-network quota forecast. It never grants free-tier eligibility.
 *
 * The owner daily cap, conservative per-model soft cap, and a current
 * provider-reported daily counter may bound known request headroom. A
 * highest-observed short-window balance is NOT an official limit or billing
 * balance. Unknown evidence remains unknown.
 */
final class ModelFabricQuotaRadar
{
    /**
     * @param  array<string, mixed>|null  $observed  Recent authenticated rate headers
     * @param  array<string, mixed>|null  $daily  Current authenticated model daily quota
     * @return array{status: string, near_limit: bool, hard_exhausted: bool, request_headroom: ?int, reasons: list<string>}
     */
    public static function forecast(
        ?array $observed,
        ?array $daily = null,
        ?int $ownerCap = null,
        int $ownerUsed = 0,
        int $expectedTokens = 2048,
        ?int $modelCap = null,
        int $modelUsed = 0,
    ): array {
        $known = false;
        $near = false;
        $exhausted = false;
        $headroom = null;
        $reasons = [];

        if ($ownerCap !== null && $ownerCap >= 0 && $ownerUsed >= 0) {
            $remaining = max(0, $ownerCap - $ownerUsed);
            $headroom = $remaining;
            $known = true;
            if ($remaining === 0) {
                $exhausted = true;
                $reasons[] = 'owner_daily_cap_exhausted';
            } elseif ($ownerUsed * 5 >= $ownerCap * 4) {
                $near = true;
                $reasons[] = 'owner_daily_cap_near';
            }
        }

        if ($modelCap !== null && $modelCap > 0 && $modelUsed >= 0) {
            $remaining = max(0, $modelCap - $modelUsed);
            $headroom = $headroom === null ? $remaining : min($headroom, $remaining);
            $known = true;
            if ($remaining === 0) {
                $exhausted = true;
                $reasons[] = 'model_daily_cap_exhausted';
            } elseif ($modelUsed * 4 >= $modelCap * 3) {
                $near = true;
                $reasons[] = 'model_daily_cap_near';
            }
        }

        if (is_array($daily)) {
            $remaining = $daily['remaining'] ?? null;
            $limit = $daily['limit'] ?? null;
            $resetAt = $daily['reset_at'] ?? null;
            $resetTime = is_string($resetAt) ? strtotime($resetAt) : false;
            if (is_int($remaining) && is_int($limit) && $limit > 0
                && $remaining >= 0 && $remaining <= $limit
                && is_int($resetTime) && $resetTime > time()) {
                $headroom = $headroom === null ? $remaining : min($headroom, $remaining);
                $known = true;
                if ($remaining === 0) {
                    $exhausted = true;
                    $reasons[] = 'provider_daily_quota_exhausted';
                } elseif ($remaining * 5 <= $limit) {
                    $near = true;
                    $reasons[] = 'provider_daily_quota_near';
                }
            }
        }

        if (is_array($observed)) {
            $requests = $observed['requests'] ?? null;
            $highestRemaining = $observed['max_requests'] ?? null;
            $tokens = $observed['tokens'] ?? null;
            if (is_int($requests) && $requests >= 0) {
                $known = true;
                // The high water mark is advisory, never an asserted quota.
                if ($requests <= 2 || (is_int($highestRemaining) && $highestRemaining >= 10 && $requests * 5 <= $highestRemaining)) {
                    $near = true;
                    $reasons[] = 'reported_request_window_near';
                }
            }
            if (is_int($tokens) && $tokens >= 0) {
                $known = true;
                if ($tokens <= max(1, $expectedTokens)) {
                    $near = true;
                    $reasons[] = 'reported_token_window_near';
                }
            }
        }

        return [
            'status' => $exhausted ? 'exhausted' : ($near ? 'near_limit' : ($known ? 'headroom_observed' : 'unknown')),
            'near_limit' => $near || $exhausted,
            'hard_exhausted' => $exhausted,
            'request_headroom' => $headroom,
            'reasons' => $reasons,
        ];
    }
}
