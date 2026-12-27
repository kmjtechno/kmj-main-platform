<?php

namespace Tests\Unit;

use App\Services\Operations\OperationalReadinessSnapshot;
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

    public function test_log_only_staging_reports_private_mail_without_claiming_delivery(): void
    {
        $now = CarbonImmutable::parse('2026-11-29T10:00:00Z');
        $snapshot = OwnerSystemHealthSnapshot::summarize([], [], false, null, 'staging', $now, ['status' => 'verified'], true);
        $mail = $snapshot['rows']['mail'];
        $this->assertSame('partial', $mail['status']);
        $this->assertSame('Private engine verified', $mail['label']);
        $this->assertStringContainsString('no delivery claimed', $mail['detail']);

        $snapshot = OwnerSystemHealthSnapshot::summarize([], [], false, null, 'staging', $now, [], true);
        $this->assertSame('disabled', $snapshot['rows']['mail']['status']);

        $snapshot = OwnerSystemHealthSnapshot::summarize([], [], false, null, 'production', $now, ['status' => 'verified'], true);
        $this->assertSame('degraded', $snapshot['rows']['mail']['status']);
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

    public function test_non_absolute_and_invalid_dates_never_become_fresh(): void
    {
        $now = CarbonImmutable::parse('2026-11-29T10:00:00Z');
        foreach (['now', 'today', '2026-11-29T10:00:00', '2026-02-30T10:00:00Z', '2026-11-29T24:00:00Z'] as $invalid) {
            $this->assertNull(OperationalReadinessSnapshot::parseEvidenceTimestamp($invalid));
            $snapshot = OwnerSystemHealthSnapshot::summarize([
                'captured_at' => $invalid,
                'environment' => 'staging',
                'database' => ['status' => 'healthy'],
            ], [], null, null, 'staging', $now);
            $this->assertSame('unverified', $snapshot['rows']['database']['status']);
        }

        $this->assertSame($now->getTimestamp(), OperationalReadinessSnapshot::parseEvidenceTimestamp('2026-11-29T15:30:00+05:30')?->getTimestamp());
    }

    public function test_backup_marker_freshness_uses_signed_unrounded_age(): void
    {
        $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'kmj-health-'.bin2hex(random_bytes(12));
        $this->assertTrue(mkdir($dir, 0700));
        $file = $dir.DIRECTORY_SEPARATOR.'backup-status-daily.status';
        $this->travelTo(CarbonImmutable::parse('2026-11-29T10:00:00Z'));
        config(['kmj.ops.backup_status_dir' => $dir, 'kmj.ops.backup_freshness_hours.daily' => 1]);

        try {
            foreach ([
                ['2026-11-29T10:00:01Z', 'stale'],
                ['2026-11-29T08:59:59Z', 'stale'],
                ['2026-11-29T09:00:00Z', 'fresh'],
                ['now', 'invalid'],
            ] as [$timestamp, $expected]) {
                file_put_contents($file, "status=success\ncompleted_at_utc={$timestamp}\n");
                $snapshot = app(OperationalReadinessSnapshot::class)->capture([]);
                $this->assertSame($expected, $snapshot['backups']['daily']['status']);
            }
        } finally {
            $this->travelBack();
            if (is_file($file)) {
                unlink($file);
            }
            rmdir($dir);
        }
    }

    public function test_codebridge_live_probe_reports_healthy_degraded_and_fail_closed_unverified(): void
    {
        $now = CarbonImmutable::parse('2026-12-27T05:30:00Z');

        $healthy = OwnerSystemHealthSnapshot::summarize([], [], null, null, 'production', $now, [], false, [
            'status' => 'healthy',
            'version' => '0.3.2',
            'oauth_configured' => true,
            'observed_at' => $now->toIso8601String(),
        ]);
        $this->assertSame('healthy', $healthy['rows']['codebridge']['status']);
        $this->assertSame('Gateway reachable', $healthy['rows']['codebridge']['label']);
        $this->assertStringContainsString('v0.3.2', $healthy['rows']['codebridge']['detail']);
        $this->assertStringContainsString('OAuth ready', $healthy['rows']['codebridge']['detail']);

        $degraded = OwnerSystemHealthSnapshot::summarize([], [], null, null, 'production', $now, [], false, [
            'status' => 'degraded',
            'http_status' => 503,
            'observed_at' => $now->toIso8601String(),
        ]);
        $this->assertSame('degraded', $degraded['rows']['codebridge']['status']);
        $this->assertSame('Gateway unreachable', $degraded['rows']['codebridge']['label']);
        $this->assertStringContainsString('HTTP 503', $degraded['rows']['codebridge']['detail']);

        $unconfigured = OwnerSystemHealthSnapshot::summarize([], [], null, null, 'production', $now, [], false, null);
        $this->assertSame('unverified', $unconfigured['rows']['codebridge']['status']);
        $this->assertSame('Gateway unverified', $unconfigured['rows']['codebridge']['label']);
    }
}
