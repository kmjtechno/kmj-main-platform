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
    /** @return array<string, array{hourly: int, daily: int, monthly: int}> */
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
        $rows = $query->selectRaw('ai_provider_id, SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) AS hourly, SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) AS daily, SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) AS monthly', [$hour, $day, $month])
            ->groupBy('ai_provider_id')->toBase()->get();
        $out = [];
        foreach ($rows as $row) {
            $out[(string) $row->ai_provider_id] = ['hourly' => (int) $row->hourly, 'daily' => (int) $row->daily, 'monthly' => (int) $row->monthly];
        }

        return $out;
    }

    /** @param array{hourly: int, daily: int, monthly: int}|null $usage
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
            if ($used * 5 >= $cap * 4) {
                $near = true;
            }
        }

        return ['near' => $near, 'exhausted' => null];
    }
}
