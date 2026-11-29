<?php

namespace Tests\Unit;

use App\Services\Operations\OwnerSystemHealthSnapshot;
use Carbon\CarbonImmutable;
use Tests\TestCase;

final class OwnerSystemHealthSnapshotTest extends TestCase
{
    public function test_local_observations_do_not_claim_external_health(): void
    {
        $now = CarbonImmutable::parse('2026-11-29T10:00:00Z');
        $snapshot = OwnerSystemHealthSnapshot::summarize([
            'captured_at' => $now->toIso8601String(),
            'environment' => 'staging',
            'database' => ['status' => 'healthy'],
            'failed_jobs' => 0,
        ], [], true, ['live_charging_enabled' => false], 'staging', $now);

        $rows = $snapshot['rows'];
        $this->assertCount(7, $rows);
        $this->assertSame('staging', $snapshot['environment']);
        $this->assertSame('healthy', $rows['database']['status']);
        $this->assertSame('partial', $rows['website']['status']);
        $this->assertSame('partial', $rows['mail']['status']);
        $this->assertSame('disabled', $rows['payments']['status']);
        $this->assertSame('unverified', $rows['queue']['status']);
        $this->assertSame('unverified', $rows['codebridge']['status']);
        $this->assertSame('unverified', $rows['backup']['status']);
    }

    public function test_stale_cross_environment_and_future_runtime_are_not_healthy(): void
    {
        $now = CarbonImmutable::parse('2026-11-29T10:00:00Z');
        foreach ([
            ['staging', $now->subMinutes(3)],
            ['production', $now],
            ['staging', $now->addSecond()],
        ] as [$environment, $at]) {
            $snapshot = OwnerSystemHealthSnapshot::summarize([
                'captured_at' => $at->toIso8601String(),
                'environment' => $environment,
                'database' => ['status' => 'healthy'],
            ], [], null, null, 'staging', $now);
            $this->assertSame('unverified', $snapshot['rows']['database']['status']);
        }
    }

    public function test_failed_database_queue_and_future_backup_marker_are_degraded(): void
    {
        $now = CarbonImmutable::parse('2026-11-29T10:00:00Z');
        $server = [
            'captured_at' => $now->toIso8601String(),
            'environment' => 'staging',
            'database' => ['status' => 'degraded'],
            'failed_jobs' => 3,
        ];
        $marker = [
            'status' => 'fresh',
            'completed_at' => $now->subHour()->toIso8601String(),
            'max_age_hours' => 36,
        ];
        $backups = array_fill_keys(['daily', 'weekly', 'monthly'], $marker);
        $snapshot = OwnerSystemHealthSnapshot::summarize($server, ['backups' => $backups], false, null, 'staging', $now);
        $this->assertSame('degraded', $snapshot['rows']['database']['status']);
        $this->assertSame('degraded', $snapshot['rows']['queue']['status']);
        $this->assertSame('degraded', $snapshot['rows']['mail']['status']);
        $this->assertSame('partial', $snapshot['rows']['backup']['status']);

        $backups['daily']['completed_at'] = $now->addMinute()->toIso8601String();
        $snapshot = OwnerSystemHealthSnapshot::summarize($server, ['backups' => $backups], false, null, 'staging', $now);
        $this->assertSame('degraded', $snapshot['rows']['backup']['status']);
    }
}
