<?php

namespace App\Services\Operations;

use App\Services\Mail\RegistrationMailReadiness;
use App\Services\Payments\PaymentGatewayReadiness;
use Carbon\CarbonImmutable;
use Throwable;

final class OwnerSystemHealthSnapshot
{
    /** @return array<string, mixed> */
    public function capture(): array
    {
        $server = [];
        $readiness = [];
        $mail = null;
        $payments = null;

        try {
            $server = app(ServerMetricsSnapshot::class)->capture();
            $readiness = app(OperationalReadinessSnapshot::class)->capture($server);
        } catch (Throwable $exception) {
            report($exception);
        }

        try {
            $mail = app(RegistrationMailReadiness::class)->canAttemptDelivery();
        } catch (Throwable $exception) {
            report($exception);
        }

        try {
            $payments = app(PaymentGatewayReadiness::class)->snapshot();
        } catch (Throwable $exception) {
            report($exception);
        }

        return self::summarize($server, $readiness, $mail, $payments, app()->environment(), CarbonImmutable::now());
    }

    /**
     * Local observations are not end-to-end service or recovery proofs.
     *
     * @param  array<string, mixed>  $server
     * @param  array<string, mixed>  $readiness
     * @param  array<string, mixed>|null  $payments
     * @return array<string, mixed>
     */
    public static function summarize(array $server, array $readiness, ?bool $mail, ?array $payments, string $environment, CarbonImmutable $now): array
    {
        $rows = [];
        $add = function (string $id, string $status, string $label, string $detail, ?string $at = null) use (&$rows): void {
            $rows[$id] = [
                'status' => $status,
                'label' => $label,
                'detail' => $detail,
                'observed_at' => $at,
            ];
        };

        $captured = $now->toIso8601String();
        $add('website', 'partial', 'Page reachable', 'This authenticated dashboard responded; external website and API probes are not established.', $captured);

        $fresh = false;
        $serverAt = $server['captured_at'] ?? null;
        if (is_string($serverAt) && ($server['environment'] ?? null) === $environment) {
            try {
                $age = $now->getTimestamp() - CarbonImmutable::parse($serverAt)->getTimestamp();
                $fresh = $age >= 0 && $age <= 120;
            } catch (Throwable) {
                // Missing or malformed runtime evidence must not imply health.
            }
        }

        $db = $fresh ? ($server['database']['status'] ?? null) : null;
        match ($db) {
            'healthy' => $add('database', 'healthy', 'Query passed', 'Read-only SELECT 1 on the current application database.', $serverAt),
            'degraded' => $add('database', 'degraded', 'Query failed', 'Current application database probe failed.', $serverAt),
            default => $add('database', 'unverified', 'Not verified', 'No fresh environment-matched database observation.'),
        };

        $failed = $fresh ? ($server['failed_jobs'] ?? null) : null;
        if (is_int($failed) && $failed > 0) {
            $add('queue', 'degraded', 'Failed jobs found', 'Failed-job records exist; worker heartbeat and execution remain unverified.', $serverAt);
        } else {
            $add('queue', 'unverified', 'Heartbeat unverified', 'Zero or missing failed-job counts do not prove worker execution.');
        }
        $add('codebridge', 'unverified', 'Gateway unverified', 'No trusted live gateway and agent observation is available to this dashboard.');

        match ($mail) {
            true => $add('mail', 'partial', 'Configured', 'Delivery prerequisites passed; SMTP acceptance and recipient delivery are not verified.', $captured),
            false => $add('mail', 'degraded', 'Not ready', 'Application delivery prerequisites are not satisfied.', $captured),
            default => $add('mail', 'unverified', 'Not verified', 'Mail readiness observation unavailable.'),
        };

        if (($payments['live_charging_enabled'] ?? null) === false) {
            $add('payments', 'disabled', 'Live charging off', 'Live charging is disabled; sandbox readiness is not settlement evidence.', $captured);
        } else {
            $add('payments', 'unverified', 'Not verified', 'No verified live payment or settlement observation.');
        }

        $tiers = $readiness['backups'] ?? [];
        $dates = [];
        $allFresh = $fresh;
        foreach (['daily', 'weekly', 'monthly'] as $tier) {
            $record = $tiers[$tier] ?? [];
            $at = $record['completed_at'] ?? null;
            $max = $record['max_age_hours'] ?? 0;
            if (($record['status'] ?? null) !== 'fresh' || ! is_string($at) || ! is_numeric($max) || $max <= 0) {
                $allFresh = false;

                continue;
            }
            try {
                $date = CarbonImmutable::parse($at);
                $age = $now->getTimestamp() - $date->getTimestamp();
                if ($age < 0 || $age > $max * 3600) {
                    $allFresh = false;
                }
                $dates[] = $date->getTimestamp();
            } catch (Throwable) {
                $allFresh = false;
            }
        }
        if ($allFresh && count($dates) === 3) {
            $add('backup', 'partial', 'Markers fresh', 'All configured tier markers are fresh; integrity, disposable restore and offsite recovery are separate proofs.', CarbonImmutable::createFromTimestampUTC(min($dates))->toIso8601String());
        } elseif ($fresh && $tiers !== []) {
            $add('backup', 'degraded', 'Review markers', 'One or more backup tier markers are missing, stale or invalid.');
        } else {
            $add('backup', 'unverified', 'Not verified', 'No fresh backup marker observation.');
        }

        return ['environment' => $environment, 'captured_at' => $captured, 'rows' => $rows];
    }
}
