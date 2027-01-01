<?php

declare(strict_types=1);

namespace Tests\Unit\Licensing;

use App\Services\Licensing\CodeBridge\CodeBridgeTrialAndUsagePolicy;
use DomainException;
use PHPUnit\Framework\TestCase;

final class CodeBridgeTrialAndUsagePolicyTest extends TestCase
{
    public function test_monthly_window_resets_at_utc_first_day(): void
    {
        // 2026-12-31T14:30:00Z
        $window = CodeBridgeTrialAndUsagePolicy::monthlyWindowUtc(1798727400);

        $this->assertSame('2026-12', $window['period']);
        $this->assertSame(1796083200, $window['start_at']); // 2026-12-01T00:00:00Z
        $this->assertSame(1798761600, $window['reset_at']); // 2027-01-01T00:00:00Z
    }

    public function test_exact_once_execution_accounting_rules(): void
    {
        $this->assertTrue(CodeBridgeTrialAndUsagePolicy::shouldCountExecution('completed', false));
        $this->assertTrue(CodeBridgeTrialAndUsagePolicy::shouldCountExecution('completed_error', false));
        $this->assertFalse(CodeBridgeTrialAndUsagePolicy::shouldCountExecution('completed', true));
        $this->assertFalse(CodeBridgeTrialAndUsagePolicy::shouldCountExecution('completed_error', true));
        $this->assertFalse(CodeBridgeTrialAndUsagePolicy::shouldCountExecution('denied', false));
        $this->assertFalse(CodeBridgeTrialAndUsagePolicy::shouldCountExecution('transport_failed', false));

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('CODEBRIDGE_INVALID_EXECUTION_OUTCOME');
        CodeBridgeTrialAndUsagePolicy::shouldCountExecution('unknown_status', false);
    }

    public function test_quota_evaluation_warns_at_80_percent_and_pauses_at_100_without_overage(): void
    {
        $ok = CodeBridgeTrialAndUsagePolicy::evaluateQuota('community', 7999);
        $this->assertSame('ok', $ok['status']);
        $this->assertFalse($ok['warning']);
        $this->assertFalse($ok['pause_hosted_execution']);
        $this->assertSame(10000, $ok['allowance_calls']);

        $warn = CodeBridgeTrialAndUsagePolicy::evaluateQuota('community', 8000);
        $this->assertSame('warning', $warn['status']);
        $this->assertTrue($warn['warning']);
        $this->assertFalse($warn['pause_hosted_execution']);
        $this->assertSame(2000, $warn['remaining_calls']);

        $exhausted = CodeBridgeTrialAndUsagePolicy::evaluateQuota('pro', 250000);
        $this->assertSame('exhausted', $exhausted['status']);
        $this->assertFalse($exhausted['warning']);
        $this->assertTrue($exhausted['pause_hosted_execution']);
        $this->assertFalse($exhausted['overage_allowed']);
        $this->assertFalse($exhausted['forced_upgrade']);
        $this->assertSame(0, $exhausted['remaining_calls']);
    }

    public function test_team_scales_per_paid_seat_and_business_is_custom(): void
    {
        $team = CodeBridgeTrialAndUsagePolicy::evaluateQuota('team', 1200000, 4);
        $this->assertSame(4000000, $team['allowance_calls']);
        $this->assertSame('ok', $team['status']);

        $business = CodeBridgeTrialAndUsagePolicy::evaluateQuota('business', 99999999);
        $this->assertNull($business['allowance_calls']);
        $this->assertSame('custom', $business['status']);
        $this->assertFalse($business['pause_hosted_execution']);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('CODEBRIDGE_INVALID_SEAT_COUNT');
        CodeBridgeTrialAndUsagePolicy::evaluateQuota('team', 0, 2);
    }

    public function test_14_day_pro_trial_eligibility_and_anti_abuse_denials(): void
    {
        $now = 1798727400;

        $eligible = CodeBridgeTrialAndUsagePolicy::evaluateTrialEligibility(true, false, false, $now);
        $this->assertTrue($eligible['eligible']);
        $this->assertSame('pro', $eligible['plan']);
        $this->assertSame(14, $eligible['duration_days']);
        $this->assertSame($now + (14 * 86400), $eligible['ends_at']);
        $this->assertFalse($eligible['card_required']);
        $this->assertFalse($eligible['auto_convert']);
        $this->assertSame('community', $eligible['expiry_plan']);
        $this->assertFalse($eligible['destructive_downgrade']);

        $repeat = CodeBridgeTrialAndUsagePolicy::evaluateTrialEligibility(true, true, false, $now);
        $this->assertFalse($repeat['eligible']);
        $this->assertSame('TRIAL_ALREADY_USED', $repeat['reason']);

        $paid = CodeBridgeTrialAndUsagePolicy::evaluateTrialEligibility(true, false, true, $now);
        $this->assertFalse($paid['eligible']);
        $this->assertSame('ACCOUNT_HAS_PAID_HISTORY', $paid['reason']);

        $existing = CodeBridgeTrialAndUsagePolicy::evaluateTrialEligibility(false, false, false, $now);
        $this->assertFalse($existing['eligible']);
        $this->assertSame('NOT_NEW_ACCOUNT', $existing['reason']);
    }

    public function test_invalid_plan_and_negative_usage_fail_closed(): void
    {
        try {
            CodeBridgeTrialAndUsagePolicy::evaluateQuota('enterprise_magic', 0);
            $this->fail('Expected DomainException for unknown plan');
        } catch (DomainException $e) {
            $this->assertSame('CODEBRIDGE_INVALID_PLAN', $e->getMessage());
        }

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('CODEBRIDGE_INVALID_USAGE_COUNT');
        CodeBridgeTrialAndUsagePolicy::evaluateQuota('pro', -1);
    }
}
