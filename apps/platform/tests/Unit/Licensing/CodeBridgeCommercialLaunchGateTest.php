<?php

declare(strict_types=1);

namespace Tests\Unit\Licensing;

use App\Services\Licensing\CodeBridge\CodeBridgeCommercialLaunchGate;
use PHPUnit\Framework\TestCase;

final class CodeBridgeCommercialLaunchGateTest extends TestCase
{
    public function test_fails_closed_when_prerequisites_are_missing(): void
    {
        $result = CodeBridgeCommercialLaunchGate::evaluate([]);

        self::assertSame('KMJ_CODEBRIDGE_COMMERCIAL_LAUNCH_GATE_V1', $result['schema']);
        self::assertFalse($result['ready_for_live_revenue']);
        self::assertFalse($result['can_activate_trial']);
        self::assertFalse($result['can_activate_checkout']);
        self::assertCount(6, $result['missing_prerequisites']);
        self::assertCount(4, $result['missing_trial_prerequisites']);
        self::assertFalse($result['trial_live']);
        self::assertFalse($result['checkout_live']);
        self::assertFalse($result['meter_live']);
    }

    public function test_allows_trial_readiness_independently_of_gateway_webhook(): void
    {
        $result = CodeBridgeCommercialLaunchGate::evaluate([
            'plan_catalog_aligned' => true,
            'usage_metering_verified' => true,
            'legal_tax_disclosure_ready' => true,
            'owner_explicit_approval' => true,
        ]);

        self::assertTrue($result['can_activate_trial']);
        self::assertFalse($result['can_activate_checkout']);
        self::assertFalse($result['ready_for_live_revenue']);
        self::assertSame([], $result['missing_trial_prerequisites']);
        self::assertSame(['sandbox_webhook_verified', 'rollback_witness_fresh'], $result['missing_prerequisites']);
        self::assertFalse($result['trial_live']);
        self::assertFalse($result['checkout_live']);
        self::assertFalse($result['meter_live']);
    }

    public function test_preserves_fail_closed_flags_even_when_all_prerequisites_pass(): void
    {
        $result = CodeBridgeCommercialLaunchGate::evaluate([
            'plan_catalog_aligned' => true,
            'sandbox_webhook_verified' => true,
            'usage_metering_verified' => true,
            'legal_tax_disclosure_ready' => true,
            'rollback_witness_fresh' => true,
            'owner_explicit_approval' => true,
        ]);

        self::assertTrue($result['ready_for_live_revenue']);
        self::assertTrue($result['can_activate_trial']);
        self::assertTrue($result['can_activate_checkout']);
        self::assertSame([], $result['missing_prerequisites']);
        self::assertSame([], $result['missing_trial_prerequisites']);
        self::assertFalse($result['trial_live']);
        self::assertFalse($result['checkout_live']);
        self::assertFalse($result['meter_live']);
    }
}
