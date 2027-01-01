<?php

declare(strict_types=1);

namespace App\Services\Licensing\CodeBridge;

use DateTimeImmutable;
use DateTimeZone;
use DomainException;

/**
 * Pure, fail-closed evaluator for KMJ CodeBridge 14-day Pro trial eligibility
 * and UTC-calendar-month remote MCP tool-call quota policy (Phase 6 Step 3).
 *
 * Aligns strictly with kmj-codebridge docs/PRICING.md and docs/PREMIUM-ROADMAP.md.
 * This evaluator is policy-only: it never initiates payment, mutates billing state,
 * or activates live hosted metering without separate owner approval.
 */
final class CodeBridgeTrialAndUsagePolicy
{
    public const MAX_TRIAL_DAYS = 14;

    public const MAX_TRIAL_SECONDS = self::MAX_TRIAL_DAYS * 86400;

    public const WARNING_THRESHOLD_PERCENT = 80;

    public const TRIAL_PLAN = 'pro';

    public const EXPIRY_PLAN = 'community';

    /** @var array<string, int|null> */
    private const MONTHLY_CALL_ALLOWANCES = [
        'community' => 10000,
        'pro' => 250000,
        'team' => 1000000, // per paid seat
        'business' => null, // custom / contract-governed
    ];

    /** @var list<string> */
    private const COUNTABLE_OUTCOMES = [
        'completed',
        'completed_error',
    ];

    /** @var list<string> */
    private const NON_COUNTABLE_OUTCOMES = [
        'denied',
        'transport_failed',
    ];

    /**
     * Returns the authoritative UTC calendar-month window resetting at 00:00 UTC on day 1.
     *
     * @return array{period: string, start_at: int, reset_at: int}
     */
    public static function monthlyWindowUtc(int $nowUnix): array
    {
        if ($nowUnix < 0 || $nowUnix > 9007199254740991) {
            throw new DomainException('CODEBRIDGE_INVALID_TIME');
        }

        $utc = new DateTimeZone('UTC');
        $current = (new DateTimeImmutable('@'.$nowUnix))->setTimezone($utc);
        $start = $current->setDate(
            (int) $current->format('Y'),
            (int) $current->format('n'),
            1,
        )->setTime(0, 0, 0);
        $reset = $start->modify('+1 month');

        return [
            'period' => $start->format('Y-m'),
            'start_at' => $start->getTimestamp(),
            'reset_at' => $reset->getTimestamp(),
        ];
    }

    /**
     * Exact-once accounting rule: count each device-delivered completed execution
     * (including completed application errors), never denied, transport-failed, or replayed calls.
     */
    public static function shouldCountExecution(string $outcome, bool $replayed): bool
    {
        $normalized = strtolower(trim($outcome));
        if (in_array($normalized, self::COUNTABLE_OUTCOMES, true)) {
            return ! $replayed;
        }
        if (in_array($normalized, self::NON_COUNTABLE_OUTCOMES, true)) {
            return false;
        }

        throw new DomainException('CODEBRIDGE_INVALID_EXECUTION_OUTCOME');
    }

    /**
     * Returns the proposed UTC monthly remote tool-call allowance for a commercial plan.
     * Returns null for custom/contract-governed Business plans.
     */
    public static function monthlyAllowance(string $planId, ?int $seatCount = null): ?int
    {
        $normalized = self::requirePlanId($planId);
        $base = self::MONTHLY_CALL_ALLOWANCES[$normalized];
        if ($base === null) {
            return null;
        }
        if ($normalized === 'team') {
            $seats = $seatCount ?? 3;
            if ($seats < 3 || $seats > 10000) {
                throw new DomainException('CODEBRIDGE_INVALID_SEAT_COUNT');
            }

            return $base * $seats;
        }

        return $base;
    }

    /**
     * Evaluates quota utilization without overage, forced upgrades, or automatic AI charges.
     *
     * @return array{
     *     plan: string,
     *     used_calls: int,
     *     allowance_calls: int|null,
     *     remaining_calls: int|null,
     *     utilization_percent: float|null,
     *     status: string,
     *     warning: bool,
     *     pause_hosted_execution: bool,
     *     overage_allowed: bool,
     *     forced_upgrade: bool
     * }
     */
    public static function evaluateQuota(string $planId, int $usedCalls, ?int $seatCount = null): array
    {
        if ($usedCalls < 0 || $usedCalls > 9007199254740991) {
            throw new DomainException('CODEBRIDGE_INVALID_USAGE_COUNT');
        }

        $normalized = self::requirePlanId($planId);
        $allowance = self::monthlyAllowance($normalized, $seatCount);
        if ($allowance === null) {
            return [
                'plan' => $normalized,
                'used_calls' => $usedCalls,
                'allowance_calls' => null,
                'remaining_calls' => null,
                'utilization_percent' => null,
                'status' => 'custom',
                'warning' => false,
                'pause_hosted_execution' => false,
                'overage_allowed' => false,
                'forced_upgrade' => false,
            ];
        }

        $remaining = max(0, $allowance - $usedCalls);
        $utilization = round(($usedCalls / $allowance) * 100, 2);
        $exhausted = $usedCalls >= $allowance;
        $warning = ! $exhausted && $utilization >= self::WARNING_THRESHOLD_PERCENT;

        return [
            'plan' => $normalized,
            'used_calls' => $usedCalls,
            'allowance_calls' => $allowance,
            'remaining_calls' => $remaining,
            'utilization_percent' => $utilization,
            'status' => $exhausted ? 'exhausted' : ($warning ? 'warning' : 'ok'),
            'warning' => $warning,
            'pause_hosted_execution' => $exhausted,
            'overage_allowed' => false,
            'forced_upgrade' => false,
        ];
    }

    /**
     * Evaluates card-free 14-day Pro trial eligibility with fail-closed anti-abuse checks.
     *
     * @return array{
     *     eligible: bool,
     *     reason: string,
     *     plan: string|null,
     *     duration_days: int,
     *     starts_at: int|null,
     *     ends_at: int|null,
     *     card_required: bool,
     *     auto_convert: bool,
     *     expiry_plan: string,
     *     destructive_downgrade: bool
     * }
     */
    public static function evaluateTrialEligibility(
        bool $isNewAccount,
        bool $hasPriorTrial,
        bool $hasPaidHistory,
        int $nowUnix,
    ): array {
        if ($nowUnix < 0 || $nowUnix > 9007199254740991) {
            throw new DomainException('CODEBRIDGE_INVALID_TIME');
        }

        if ($hasPriorTrial) {
            return self::ineligibleTrial('TRIAL_ALREADY_USED');
        }
        if ($hasPaidHistory) {
            return self::ineligibleTrial('ACCOUNT_HAS_PAID_HISTORY');
        }
        if (! $isNewAccount) {
            return self::ineligibleTrial('NOT_NEW_ACCOUNT');
        }

        return [
            'eligible' => true,
            'reason' => 'ELIGIBLE_NEW_ACCOUNT',
            'plan' => self::TRIAL_PLAN,
            'duration_days' => self::MAX_TRIAL_DAYS,
            'starts_at' => $nowUnix,
            'ends_at' => $nowUnix + self::MAX_TRIAL_SECONDS,
            'card_required' => false,
            'auto_convert' => false,
            'expiry_plan' => self::EXPIRY_PLAN,
            'destructive_downgrade' => false,
        ];
    }

    private static function requirePlanId(string $planId): string
    {
        $normalized = strtolower(trim($planId));
        if (! array_key_exists($normalized, self::MONTHLY_CALL_ALLOWANCES)) {
            throw new DomainException('CODEBRIDGE_INVALID_PLAN');
        }

        return $normalized;
    }

    /**
     * @return array{
     *     eligible: bool,
     *     reason: string,
     *     plan: string|null,
     *     duration_days: int,
     *     starts_at: int|null,
     *     ends_at: int|null,
     *     card_required: bool,
     *     auto_convert: bool,
     *     expiry_plan: string,
     *     destructive_downgrade: bool
     * }
     */
    private static function ineligibleTrial(string $reason): array
    {
        return [
            'eligible' => false,
            'reason' => $reason,
            'plan' => null,
            'duration_days' => 0,
            'starts_at' => null,
            'ends_at' => null,
            'card_required' => false,
            'auto_convert' => false,
            'expiry_plan' => self::EXPIRY_PLAN,
            'destructive_downgrade' => false,
        ];
    }
}
