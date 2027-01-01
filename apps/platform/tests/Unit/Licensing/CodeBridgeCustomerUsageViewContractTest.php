<?php

declare(strict_types=1);

namespace Tests\Unit\Licensing;

use App\Services\Licensing\CodeBridge\CodeBridgeCustomerUsageViewContract;
use App\Services\Licensing\CodeBridge\CodeBridgeUsageReceiptIngestor;
use DomainException;
use PHPUnit\Framework\TestCase;

final class CodeBridgeCustomerUsageViewContractTest extends TestCase
{
    private static function b64url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private static function signReceipt(array $payload, string $secretKey, string $kid = 'gw-2027-k1'): string
    {
        $header = ['alg' => 'EdDSA', 'kid' => $kid, 'typ' => 'KMJ-USAGE+JWT'];
        $signingInput = self::b64url(json_encode($header, JSON_THROW_ON_ERROR))
            .'.'.self::b64url(json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        $signature = sodium_crypto_sign_detached($signingInput, $secretKey);

        return $signingInput.'.'.self::b64url($signature);
    }

    public function test_projects_attested_ingested_summary_without_leaking_tokens_or_execution_ids(): void
    {
        $kp = sodium_crypto_sign_keypair();
        $pub = sodium_crypto_sign_publickey($kp);
        $sec = sodium_crypto_sign_secretkey($kp);
        $now = 1798790400; // 2027-01-01T08:00:00Z

        $token = self::signReceipt([
            'v' => 1,
            'product' => 'KMJ_CODEBRIDGE',
            'execution_id' => 'exec-view-001',
            'tenant' => 'tenant_alpha',
            'device' => 'kmj-elite-main-platform',
            'tool_name' => 'read_file',
            'outcome' => 'completed',
            'executed_at' => $now,
            'period_utc' => '2027-01',
            'countable' => true,
        ], $sec);

        $summary = CodeBridgeUsageReceiptIngestor::ingestBatch(
            [$token],
            ['gw-2027-k1' => $pub],
            'tenant_alpha',
            'pro',
            $now + 10,
            null,
            false,
            [],
            199999,
        );

        $view = CodeBridgeCustomerUsageViewContract::build(
            'tenant_alpha',
            'pro',
            $now + 10,
            $summary,
            ['has_paid_history' => true],
        );

        $this->assertSame(CodeBridgeCustomerUsageViewContract::SCHEMA, $view['schema']);
        $this->assertSame('tenant_alpha', $view['tenant']);
        $this->assertSame('pro', $view['plan']);
        $this->assertSame('2027-01', $view['period_utc']);
        $this->assertFalse($view['meter_live']);
        $this->assertFalse($view['checkout_live']);
        $this->assertTrue($view['receipts_attested']);
        $this->assertSame('warning', $view['usage']['status']);
        $this->assertSame(200000, $view['usage']['used_calls']);
        $this->assertSame(250000, $view['usage']['allowance_calls']);
        $this->assertSame(50000, $view['usage']['remaining_calls']);
        $this->assertTrue($view['usage']['warning']);
        $this->assertFalse($view['usage']['pause_hosted_execution']);
        $this->assertFalse($view['usage']['overage_allowed']);
        $this->assertSame('ineligible', $view['trial']['state']);
        $this->assertSame('ACCOUNT_HAS_PAID_HISTORY', $view['trial']['reason']);
        $this->assertTrue($view['disclosures']['self_hosted_apache2_unmetered']);
        $this->assertTrue($view['disclosures']['no_automatic_overage_charges']);

        $serialized = json_encode($view, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('exec-view-001', $serialized);
        $this->assertStringNotContainsString($token, $serialized);
    }

    public function test_distinguishes_unverified_missing_receipts_and_renders_14_day_trial_states(): void
    {
        $now = 1798790400;

        $eligibleView = CodeBridgeCustomerUsageViewContract::build(
            'tenant_new',
            'community',
            $now,
            null,
            ['is_new_account' => true, 'has_prior_trial' => false, 'has_paid_history' => false],
        );

        $this->assertFalse($eligibleView['receipts_attested']);
        $this->assertSame('unverified', $eligibleView['usage']['status']);
        $this->assertNull($eligibleView['usage']['used_calls']);
        $this->assertSame(10000, $eligibleView['usage']['allowance_calls']);
        $this->assertNull($eligibleView['usage']['remaining_calls']);
        $this->assertSame('eligible', $eligibleView['trial']['state']);
        $this->assertTrue($eligibleView['trial']['eligible']);
        $this->assertSame('pro', $eligibleView['trial']['plan']);
        $this->assertSame(14, $eligibleView['trial']['duration_days']);
        $this->assertFalse($eligibleView['trial']['card_required']);
        $this->assertFalse($eligibleView['trial']['auto_convert']);

        $activeTrialView = CodeBridgeCustomerUsageViewContract::build(
            'tenant_new',
            'pro',
            $now,
            null,
            ['active_trial_ends_at' => $now + (5 * 86400)],
        );
        $this->assertSame('active', $activeTrialView['trial']['state']);
        $this->assertSame(5, $activeTrialView['trial']['days_remaining']);
        $this->assertSame('community', $activeTrialView['trial']['expiry_plan']);
        $this->assertFalse($activeTrialView['trial']['destructive_downgrade']);

        $expiredTrialView = CodeBridgeCustomerUsageViewContract::build(
            'tenant_new',
            'community',
            $now,
            null,
            ['active_trial_ends_at' => $now - 60],
        );
        $this->assertSame('expired', $expiredTrialView['trial']['state']);
        $this->assertSame(0, $expiredTrialView['trial']['days_remaining']);
        $this->assertSame('community', $expiredTrialView['trial']['expiry_plan']);
    }

    public function test_self_hosted_mode_is_unmetered_and_mismatches_fail_closed(): void
    {
        $kp = sodium_crypto_sign_keypair();
        $pub = sodium_crypto_sign_publickey($kp);
        $sec = sodium_crypto_sign_secretkey($kp);
        $now = 1798790400;

        $selfHostedView = CodeBridgeCustomerUsageViewContract::build(
            'tenant_self',
            'community',
            $now,
            null,
            [],
            null,
            true,
        );
        $this->assertTrue($selfHostedView['self_hosted_unmetered']);
        $this->assertSame('unmetered', $selfHostedView['usage']['status']);
        $this->assertNull($selfHostedView['usage']['allowance_calls']);
        $this->assertFalse($selfHostedView['usage']['pause_hosted_execution']);

        $token = self::signReceipt([
            'v' => 1,
            'product' => 'KMJ_CODEBRIDGE',
            'execution_id' => 'exec-mismatch-1',
            'tenant' => 'tenant_other',
            'device' => 'dev-1',
            'tool_name' => 'git_status',
            'outcome' => 'completed',
            'executed_at' => $now,
            'period_utc' => '2027-01',
            'countable' => true,
        ], $sec);

        $summary = CodeBridgeUsageReceiptIngestor::ingestBatch(
            [$token],
            ['gw-2027-k1' => $pub],
            'tenant_other',
            'pro',
            $now,
        );

        try {
            CodeBridgeCustomerUsageViewContract::build('tenant_alpha', 'pro', $now, $summary);
            $this->fail('Expected tenant mismatch rejection');
        } catch (DomainException $e) {
            $this->assertSame('USAGE_VIEW_TENANT_MISMATCH', $e->getMessage());
        }

        try {
            CodeBridgeCustomerUsageViewContract::build('tenant_other', 'community', $now, $summary);
            $this->fail('Expected plan mismatch rejection');
        } catch (DomainException $e) {
            $this->assertSame('USAGE_VIEW_PLAN_MISMATCH', $e->getMessage());
        }

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('USAGE_VIEW_PERIOD_MISMATCH');
        CodeBridgeCustomerUsageViewContract::build('tenant_other', 'pro', $now + (35 * 86400), $summary);
    }
}
