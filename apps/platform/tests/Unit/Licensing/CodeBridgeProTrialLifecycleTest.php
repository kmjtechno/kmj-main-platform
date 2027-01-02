<?php

declare(strict_types=1);

namespace Tests\Unit\Licensing;

use App\Services\Licensing\CodeBridge\CodeBridgeProTrialLifecycle;
use PHPUnit\Framework\TestCase;

final class CodeBridgeProTrialLifecycleTest extends TestCase
{
    public function test_denies_when_trial_live_is_false_by_default(): void
    {
        $result = CodeBridgeProTrialLifecycle::evaluateStart(
            accountId: 'acct-100',
            emailVerified: true,
            priorTrialStartedAtUtc: null,
            nowUtc: '2027-01-02T05:00:00Z',
        );

        self::assertFalse($result['eligible']);
        self::assertSame('DENIED', $result['status']);
        self::assertSame('TRIAL_DISABLED', $result['reason']);
        self::assertFalse($result['trial_live']);
        self::assertFalse($result['card_required']);
        self::assertFalse($result['auto_convert']);
        self::assertSame('community', $result['fallback_plan_id']);
    }

    public function test_denies_duplicate_trial_and_unverified_email(): void
    {
        $duplicate = CodeBridgeProTrialLifecycle::evaluateStart(
            accountId: 'acct-100',
            emailVerified: true,
            priorTrialStartedAtUtc: '2026-12-01T00:00:00Z',
            nowUtc: '2027-01-02T05:00:00Z',
            trialLive: true,
        );
        self::assertFalse($duplicate['eligible']);
        self::assertSame('TRIAL_ALREADY_USED', $duplicate['reason']);

        $unverified = CodeBridgeProTrialLifecycle::evaluateStart(
            accountId: 'acct-101',
            emailVerified: false,
            priorTrialStartedAtUtc: null,
            nowUtc: '2027-01-02T05:00:00Z',
            trialLive: true,
        );
        self::assertFalse($unverified['eligible']);
        self::assertSame('EMAIL_VERIFICATION_REQUIRED', $unverified['reason']);
    }

    public function test_rejects_empty_account_and_invalid_timestamps(): void
    {
        $emptyAccount = CodeBridgeProTrialLifecycle::evaluateStart(
            accountId: '   ',
            emailVerified: true,
            priorTrialStartedAtUtc: null,
            nowUtc: '2027-01-02T05:00:00Z',
            trialLive: true,
        );
        self::assertSame('INVALID_ACCOUNT', $emptyAccount['reason']);

        $badNow = CodeBridgeProTrialLifecycle::evaluateStart(
            accountId: 'acct-100',
            emailVerified: true,
            priorTrialStartedAtUtc: null,
            nowUtc: '2027-01-02 05:00:00',
            trialLive: true,
        );
        self::assertSame('INVALID_TIMESTAMP', $badNow['reason']);

        $badPrior = CodeBridgeProTrialLifecycle::evaluateStart(
            accountId: 'acct-100',
            emailVerified: true,
            priorTrialStartedAtUtc: 'not-a-date',
            nowUtc: '2027-01-02T05:00:00Z',
            trialLive: true,
        );
        self::assertSame('INVALID_PRIOR_TRIAL_TIMESTAMP', $badPrior['reason']);
    }

    public function test_grants_14_day_utc_window_when_all_guards_pass(): void
    {
        $result = CodeBridgeProTrialLifecycle::evaluateStart(
            accountId: 'acct-200',
            emailVerified: true,
            priorTrialStartedAtUtc: null,
            nowUtc: '2027-01-02T05:00:00Z',
            trialLive: true,
        );

        self::assertTrue($result['eligible']);
        self::assertSame('ELIGIBLE', $result['status']);
        self::assertSame('pro', $result['plan_id']);
        self::assertSame('community', $result['fallback_plan_id']);
        self::assertSame(14, $result['trial_days']);
        self::assertFalse($result['card_required']);
        self::assertFalse($result['auto_convert']);
        self::assertSame('2027-01-02T05:00:00Z', $result['starts_at_utc']);
        self::assertSame('2027-01-16T05:00:00Z', $result['ends_at_utc']);
    }

    public function test_resolves_active_and_non_destructive_expiry_states(): void
    {
        $active = CodeBridgeProTrialLifecycle::resolveState(
            startsAtUtc: '2027-01-02T05:00:00Z',
            endsAtUtc: '2027-01-16T05:00:00Z',
            nowUtc: '2027-01-10T05:00:00Z',
        );
        self::assertSame('ACTIVE', $active['status']);
        self::assertSame('pro', $active['effective_plan_id']);
        self::assertSame(6 * 86400, $active['remaining_seconds']);
        self::assertFalse($active['auto_converted']);
        self::assertFalse($active['data_deleted']);

        $expired = CodeBridgeProTrialLifecycle::resolveState(
            startsAtUtc: '2027-01-02T05:00:00Z',
            endsAtUtc: '2027-01-16T05:00:00Z',
            nowUtc: '2027-01-16T05:00:00Z',
        );
        self::assertSame('EXPIRED', $expired['status']);
        self::assertSame('community', $expired['effective_plan_id']);
        self::assertSame(0, $expired['remaining_seconds']);
        self::assertFalse($expired['auto_converted']);
        self::assertFalse($expired['data_deleted']);

        $invalid = CodeBridgeProTrialLifecycle::resolveState(
            startsAtUtc: '2027-01-16T05:00:00Z',
            endsAtUtc: '2027-01-02T05:00:00Z',
            nowUtc: '2027-01-10T05:00:00Z',
        );
        self::assertSame('INVALID_WINDOW', $invalid['status']);
        self::assertSame('community', $invalid['effective_plan_id']);
    }
}
