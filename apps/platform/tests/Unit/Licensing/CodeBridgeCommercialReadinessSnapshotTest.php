<?php

declare(strict_types=1);

namespace Tests\Unit\Licensing;

use App\Services\Licensing\CodeBridge\CodeBridgeCommercialReadinessSnapshot;
use PHPUnit\Framework\TestCase;

final class CodeBridgeCommercialReadinessSnapshotTest extends TestCase
{
    public function test_builds_fail_closed_snapshot_with_verified_catalog_and_utc_window(): void
    {
        // 2027-01-02T05:30:00Z
        $nowUnix = 1798867800;
        $snapshot = CodeBridgeCommercialReadinessSnapshot::build($nowUnix);

        self::assertSame('KMJ_CODEBRIDGE_COMMERCIAL_READINESS_SNAPSHOT_V1', $snapshot['schema']);
        self::assertSame('2027-01', $snapshot['utc_window']['period']);
        self::assertSame(4, $snapshot['catalog']['plan_count']);
        self::assertTrue($snapshot['catalog']['aligned_with_pricing_doc']);

        self::assertSame(14, $snapshot['trial_policy']['trial_days']);
        self::assertSame('pro', $snapshot['trial_policy']['trial_plan_id']);
        self::assertSame('community', $snapshot['trial_policy']['fallback_plan_id']);
        self::assertFalse($snapshot['trial_policy']['card_required']);
        self::assertFalse($snapshot['trial_policy']['auto_convert']);
        self::assertTrue($snapshot['trial_policy']['non_destructive_expiry']);
        self::assertFalse($snapshot['trial_policy']['trial_live']);

        self::assertFalse($snapshot['flags']['trial_live']);
        self::assertFalse($snapshot['flags']['checkout_live']);
        self::assertFalse($snapshot['flags']['meter_live']);
        self::assertTrue($snapshot['flags']['self_hosted_unmetered']);

        // plan_catalog_aligned is auto-verified true; remaining 5 prerequisites must be reported missing
        self::assertFalse($snapshot['launch_gate']['ready_for_live_revenue']);
        self::assertNotContains('plan_catalog_aligned', $snapshot['launch_gate']['missing_prerequisites']);
        self::assertContains('sandbox_webhook_verified', $snapshot['launch_gate']['missing_prerequisites']);
        self::assertContains('owner_explicit_approval', $snapshot['launch_gate']['missing_prerequisites']);
    }

    public function test_keeps_live_flags_false_even_when_all_prerequisites_are_satisfied(): void
    {
        $nowUnix = 1798867800;
        $snapshot = CodeBridgeCommercialReadinessSnapshot::build($nowUnix, [
            'plan_catalog_aligned' => true,
            'sandbox_webhook_verified' => true,
            'usage_metering_verified' => true,
            'legal_tax_disclosure_ready' => true,
            'rollback_witness_fresh' => true,
            'owner_explicit_approval' => true,
        ]);

        self::assertTrue($snapshot['launch_gate']['ready_for_live_revenue']);
        self::assertTrue($snapshot['launch_gate']['can_activate_trial']);
        self::assertTrue($snapshot['launch_gate']['can_activate_checkout']);
        self::assertSame([], $snapshot['launch_gate']['missing_prerequisites']);
        self::assertFalse($snapshot['flags']['trial_live']);
        self::assertFalse($snapshot['flags']['checkout_live']);
        self::assertFalse($snapshot['flags']['meter_live']);
    }

    public function test_caller_false_override_for_catalog_alignment_fails_closed(): void
    {
        $nowUnix = 1798867800;
        $snapshot = CodeBridgeCommercialReadinessSnapshot::build($nowUnix, [
            'plan_catalog_aligned' => false,
            'sandbox_webhook_verified' => true,
            'usage_metering_verified' => true,
            'legal_tax_disclosure_ready' => true,
            'rollback_witness_fresh' => true,
            'owner_explicit_approval' => true,
        ]);

        self::assertFalse($snapshot['launch_gate']['ready_for_live_revenue']);
        self::assertSame(['plan_catalog_aligned'], $snapshot['launch_gate']['missing_prerequisites']);
    }
}
