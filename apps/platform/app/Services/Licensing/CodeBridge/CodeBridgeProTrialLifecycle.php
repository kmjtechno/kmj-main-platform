<?php

declare(strict_types=1);

namespace App\Services\Licensing\CodeBridge;

use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * Pure fail-closed evaluator for the KMJ CodeBridge 14-day card-free Pro trial.
 *
 * Guarantees:
 * - Trial issuance stays disabled unless trial_live is explicitly true.
 * - One trial per account or organization (deduped by prior trial start timestamp).
 * - Verified email is required before eligibility is granted.
 * - UTC start/end timestamps (+14 days) with zero auto-conversion.
 * - Expiry is non-destructive and resolves cleanly back to the Community plan.
 */
final class CodeBridgeProTrialLifecycle
{
    public const TRIAL_DAYS = 14;

    public const TRIAL_PLAN_ID = 'pro';

    public const FALLBACK_PLAN_ID = 'community';

    /**
     * Evaluate whether an account/org can start a new 14-day Pro trial.
     *
     * @return array<string, mixed>
     */
    public static function evaluateStart(
        string $accountId,
        bool $emailVerified,
        ?string $priorTrialStartedAtUtc,
        string $nowUtc,
        bool $trialLive = false,
    ): array {
        $normalizedAccount = trim($accountId);
        if ($normalizedAccount === '') {
            return self::deny('INVALID_ACCOUNT');
        }

        $now = self::parseUtc($nowUtc);
        if ($now === null) {
            return self::deny('INVALID_TIMESTAMP');
        }

        if ($priorTrialStartedAtUtc !== null && trim($priorTrialStartedAtUtc) !== '') {
            if (self::parseUtc($priorTrialStartedAtUtc) === null) {
                return self::deny('INVALID_PRIOR_TRIAL_TIMESTAMP');
            }

            return self::deny('TRIAL_ALREADY_USED');
        }

        if (! $emailVerified) {
            return self::deny('EMAIL_VERIFICATION_REQUIRED');
        }

        if (! $trialLive) {
            return self::deny('TRIAL_DISABLED');
        }

        $endsAt = $now->modify('+'.self::TRIAL_DAYS.' days');

        return [
            'eligible' => true,
            'status' => 'ELIGIBLE',
            'plan_id' => self::TRIAL_PLAN_ID,
            'fallback_plan_id' => self::FALLBACK_PLAN_ID,
            'trial_days' => self::TRIAL_DAYS,
            'card_required' => false,
            'auto_convert' => false,
            'trial_live' => true,
            'starts_at_utc' => $now->format('Y-m-d\TH:i:s\Z'),
            'ends_at_utc' => $endsAt->format('Y-m-d\TH:i:s\Z'),
            'reason' => null,
        ];
    }

    /**
     * Resolve the current effective plan for an existing 14-day Pro trial record.
     *
     * @return array<string, mixed>
     */
    public static function resolveState(
        string $startsAtUtc,
        string $endsAtUtc,
        string $nowUtc,
    ): array {
        $start = self::parseUtc($startsAtUtc);
        $end = self::parseUtc($endsAtUtc);
        $now = self::parseUtc($nowUtc);

        if ($start === null || $end === null || $now === null || $end <= $start) {
            return [
                'status' => 'INVALID_WINDOW',
                'effective_plan_id' => self::FALLBACK_PLAN_ID,
                'auto_converted' => false,
                'data_deleted' => false,
                'remaining_seconds' => 0,
            ];
        }

        if ($now < $start) {
            return [
                'status' => 'NOT_STARTED',
                'effective_plan_id' => self::FALLBACK_PLAN_ID,
                'auto_converted' => false,
                'data_deleted' => false,
                'remaining_seconds' => max(0, $end->getTimestamp() - $start->getTimestamp()),
            ];
        }

        if ($now >= $end) {
            return [
                'status' => 'EXPIRED',
                'effective_plan_id' => self::FALLBACK_PLAN_ID,
                'auto_converted' => false,
                'data_deleted' => false,
                'remaining_seconds' => 0,
            ];
        }

        return [
            'status' => 'ACTIVE',
            'effective_plan_id' => self::TRIAL_PLAN_ID,
            'auto_converted' => false,
            'data_deleted' => false,
            'remaining_seconds' => max(0, $end->getTimestamp() - $now->getTimestamp()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function deny(string $reason): array
    {
        return [
            'eligible' => false,
            'status' => 'DENIED',
            'plan_id' => null,
            'fallback_plan_id' => self::FALLBACK_PLAN_ID,
            'trial_days' => self::TRIAL_DAYS,
            'card_required' => false,
            'auto_convert' => false,
            'trial_live' => false,
            'starts_at_utc' => null,
            'ends_at_utc' => null,
            'reason' => $reason,
        ];
    }

    private static function parseUtc(string $value): ?DateTimeImmutable
    {
        $trimmed = trim($value);
        if ($trimmed === '' || ! preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $trimmed)) {
            return null;
        }

        try {
            $dt = new DateTimeImmutable($trimmed, new DateTimeZone('UTC'));
        } catch (Throwable) {
            return null;
        }

        return $dt->format('Y-m-d\TH:i:s\Z') === $trimmed ? $dt : null;
    }
}
