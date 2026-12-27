<?php

namespace App\Services\Operations;

use App\Services\Mail\PrivateMailHealthReceipt;
use App\Services\Mail\RegistrationMailReadiness;
use App\Services\Payments\PaymentGatewayReadiness;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

final class OwnerSystemHealthSnapshot
{
    /** @return array<string, mixed> */
    public function capture(): array
    {
        $server = [];
        $readiness = [];
        $mail = null;
        $privateMail = [];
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
            $privateMail = app(PrivateMailHealthReceipt::class)->snapshot();
        } catch (Throwable $exception) {
            report($exception);
        }

        try {
            $payments = app(PaymentGatewayReadiness::class)->snapshot();
        } catch (Throwable $exception) {
            report($exception);
        }

        $stageLogOnly = app()->environment('staging')
            && in_array(config('mail.default'), ['log', 'array'], true);

        $codebridgeProbe = self::probeCodeBridgeGateway();

        return self::summarize($server, $readiness, $mail, $payments, app()->environment(), CarbonImmutable::now(), $privateMail, $stageLogOnly, $codebridgeProbe);
    }

    /**
     * Local observations are not end-to-end service or recovery proofs.
     *
     * @param  array<string, mixed>  $server
     * @param  array<string, mixed>  $readiness
     * @param  array<string, mixed>|null  $payments
     * @param  array<string, mixed>  $privateMail
     * @return array<string, mixed>
     */
    public static function summarize(array $server, array $readiness, ?bool $mail, ?array $payments, string $environment, CarbonImmutable $now, array $privateMail = [], bool $stageLogOnly = false, ?array $codebridgeProbe = null): array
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
        $observed = OperationalReadinessSnapshot::parseEvidenceTimestamp($serverAt);
        if ($observed !== null && ($server['environment'] ?? null) === $environment) {
            $age = $now->getTimestamp() - $observed->getTimestamp();
            $fresh = $age >= 0 && $age <= 120;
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
        $cbStatus = is_array($codebridgeProbe) ? ($codebridgeProbe['status'] ?? 'unverified') : 'unverified';
        match ($cbStatus) {
            'healthy' => $add(
                'codebridge',
                'healthy',
                (string) ($codebridgeProbe['label'] ?? 'Gateway live'),
                (string) ($codebridgeProbe['detail'] ?? 'Live /api/v5/connect-status probe returned HTTP 200.'),
                is_string($codebridgeProbe['observed_at'] ?? null) ? $codebridgeProbe['observed_at'] : $captured,
            ),
            'degraded' => $add(
                'codebridge',
                'degraded',
                (string) ($codebridgeProbe['label'] ?? 'Gateway unreachable'),
                (string) ($codebridgeProbe['detail'] ?? 'Live /api/v5/connect-status probe failed.'),
                is_string($codebridgeProbe['observed_at'] ?? null) ? $codebridgeProbe['observed_at'] : $captured,
            ),
            default => $add('codebridge', 'unverified', 'Gateway unverified', 'No trusted live gateway and agent observation is available to this dashboard.'),
        };

        // Root receipt proves private native process/listener health only.
        // It never proves a public cutover or successful email delivery.
        $nativeVerified = ($privateMail['status'] ?? null) === 'verified';
        $nativeDetail = $nativeVerified
            ? ' Private native engine process/listeners verified; public cutover not attested.'
            : ' Private native engine health is not verified.';
        if ($environment === 'staging' && $stageLogOnly) {
            $add('mail', $nativeVerified ? 'partial' : 'disabled',
                $nativeVerified ? 'Private engine verified' : 'Staging send off',
                'Staging external mail intentionally disabled; no delivery claimed.'.$nativeDetail, $captured);
        } else {
            match ($mail) {
                true => $add('mail', 'partial', 'Configured', 'Delivery prerequisites passed; SMTP acceptance and recipient delivery are not verified.'.$nativeDetail, $captured),
                false => $add('mail', 'degraded', 'Not ready', 'Application delivery prerequisites are not satisfied.'.$nativeDetail, $captured),
                default => $add('mail', 'unverified', 'Not verified', 'Mail readiness observation unavailable.'.$nativeDetail),
            };
        }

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
            $date = OperationalReadinessSnapshot::parseEvidenceTimestamp($at);
            if ($date === null) {
                $allFresh = false;

                continue;
            }
            $age = $now->getTimestamp() - $date->getTimestamp();
            if ($age < 0 || $age > $max * 3600) {
                $allFresh = false;
            }
            $dates[] = $date->getTimestamp();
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

    /** @return array<string, string>|null */
    private static function probeCodeBridgeGateway(): ?array
    {
        if (app()->runningUnitTests()) {
            return null;
        }

        $baseUrl = trim((string) config('services.codebridge.gateway_url', ''));
        if ($baseUrl === '' || ! str_starts_with($baseUrl, 'https://')) {
            return null;
        }

        $endpoint = rtrim($baseUrl, '/').'/api/v5/connect-status';

        return Cache::remember('owner_health:codebridge_connect_status', 30, static function () use ($endpoint): array {
            $now = CarbonImmutable::now()->toIso8601String();
            try {
                $response = Http::timeout(2)->acceptJson()->get($endpoint);
                if ($response->successful() && is_array($response->json())) {
                    return [
                        'status' => 'healthy',
                        'label' => 'Gateway live',
                        'detail' => 'Live /api/v5/connect-status probe succeeded (HTTP '.$response->status().').',
                        'observed_at' => $now,
                    ];
                }

                return [
                    'status' => 'degraded',
                    'label' => 'Gateway HTTP '.$response->status(),
                    'detail' => 'Live /api/v5/connect-status returned HTTP '.$response->status().'.',
                    'observed_at' => $now,
                ];
            } catch (Throwable) {
                return [
                    'status' => 'degraded',
                    'label' => 'Gateway unreachable',
                    'detail' => 'Live /api/v5/connect-status probe timed out or failed.',
                    'observed_at' => $now,
                ];
            }
        });
    }
}
