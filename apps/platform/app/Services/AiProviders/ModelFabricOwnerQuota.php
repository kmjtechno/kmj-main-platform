<?php

declare(strict_types=1);

namespace App\Services\AiProviders;

use App\Models\AiModelRequest;
use App\Models\AiProvider;

/**
 * Local reservation budgets, not provider quota or billing evidence.
 * The hour is rolling; day and month use UTC. Every attempted dispatch,
 * including uncertain/failed reservations, counts against each window.
 */
final class ModelFabricOwnerQuota
{
    /** @return array<string, array{hourly: int, daily: int, monthly: int, recent: int}> */
    public static function usage(string $organizationId, ?string $providerId = null): array
    {
        $instant = now()->utc()->toImmutable();
        $hour = $instant->subHour();
        $day = $instant->startOfDay();
        $month = $instant->startOfMonth();
        $query = AiModelRequest::query()->where('organization_id', $organizationId)
            ->where('created_at', '>=', $hour->lt($month) ? $hour : $month);
        if ($providerId !== null) {
            $query->where('ai_provider_id', $providerId);
        }
        $rows = $query->selectRaw('ai_provider_id, SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) AS hourly, SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) AS daily, SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) AS monthly, SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) AS recent', [$hour, $day, $month, $instant->subMinutes(5)])
            ->groupBy('ai_provider_id')->toBase()->get();
        $out = [];
        foreach ($rows as $row) {
            $out[(string) $row->ai_provider_id] = ['hourly' => (int) $row->hourly, 'daily' => (int) $row->daily, 'monthly' => (int) $row->monthly, 'recent' => (int) $row->recent];
        }

        return $out;
    }

    /**
     * Per-model UTC daily and 5-minute burst attempt counts keyed by "providerId|modelId".
     *
     * @return array<string, array{daily: int, recent: int}>
     */
    public static function modelUsage(string $organizationId, ?string $providerId = null): array
    {
        $instant = now()->utc()->toImmutable();
        $day = $instant->startOfDay();
        $recent = $instant->subMinutes(5);
        $query = AiModelRequest::query()
            ->where('organization_id', $organizationId)
            ->where('created_at', '>=', $day);
        if ($providerId !== null) {
            $query->where('ai_provider_id', $providerId);
        }
        $rows = $query->selectRaw(
            'ai_provider_id, model_id, COUNT(*) AS daily, SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) AS recent',
            [$recent],
        )->groupBy('ai_provider_id', 'model_id')->toBase()->get();

        $out = [];
        foreach ($rows as $row) {
            $out[(string) $row->ai_provider_id.'|'.(string) $row->model_id] = [
                'daily' => (int) $row->daily,
                'recent' => (int) $row->recent,
            ];
        }

        return $out;
    }

    /** @param array{hourly: int, daily: int, monthly: int, recent?: int}|null $usage
     * @return array{near: bool, exhausted: ?string}
     */
    public static function pressure(AiProvider $provider, ?array $usage): array
    {
        $caps = [
            'hourly' => $provider->hourly_request_cap,
            'daily' => $provider->daily_request_cap,
            'monthly' => $provider->monthly_request_cap,
        ];
        $near = false;
        foreach ($caps as $window => $cap) {
            if ($cap === null) {
                continue;
            }
            $used = $usage[$window] ?? 0;
            if ($used >= $cap) {
                return ['near' => true, 'exhausted' => $window.'_cap_reached'];
            }
            // A five-minute burst can consume the remaining allowance before
            // the static threshold. Prefer a peer for the next ten minutes
            // of projected traffic, but never deny a request on an estimate.
            $recent = min($used, $usage['recent'] ?? 0);
            if ($used * 5 >= $cap * 4 || ($cap >= 10 && $recent >= 3 && $cap - $used <= 2 * $recent)) {
                $near = true;
            }
        }

        return ['near' => $near, 'exhausted' => null];
    }

    /**
     * Evaluate per-model daily quota pressure so traffic shifts proactively BEFORE
     * a rate-limited model exhausts its daily allowance.
     *
     * @param  array{daily: int, recent?: int}|null  $usage
     * @return array{near: bool, exhausted: ?string, headroom_pct: ?int}
     */
    public static function modelPressure(?array $usage, ?int $dailyCap): array
    {
        if ($dailyCap === null || $dailyCap <= 0) {
            return ['near' => false, 'exhausted' => null, 'headroom_pct' => null];
        }

        $used = max(0, (int) ($usage['daily'] ?? 0));
        if ($used >= $dailyCap) {
            return ['near' => true, 'exhausted' => 'model_daily_cap_reached', 'headroom_pct' => 0];
        }

        $headroomPct = max(0, min(100, (int) floor((($dailyCap - $used) / $dailyCap) * 100)));
        $recent = min($used, max(0, (int) ($usage['recent'] ?? 0)));
        // Shift proactively once 75% of the model's daily cap is consumed, or when
        // a 5-minute burst would exhaust the remaining allowance within ~10 minutes.
        $near = ($used * 4 >= $dailyCap * 3)
            || ($dailyCap >= 5 && $recent >= 2 && ($dailyCap - $used) <= 2 * $recent);

        return ['near' => $near, 'exhausted' => null, 'headroom_pct' => $headroomPct];
    }
}
