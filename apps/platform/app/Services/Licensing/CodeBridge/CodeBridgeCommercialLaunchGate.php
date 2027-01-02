<?php

declare(strict_types=1);

namespace App\Services\Licensing\CodeBridge;

/**
 * Deterministic fail-closed launch readiness gate for KMJ CodeBridge commercial revenue.
 *
 * This evaluator never enables live billing, trial issuance, or metering on its own.
 * All three runtime flags remain false in its output so activation always requires
 * an explicit owner-approved configuration change.
 */
final class CodeBridgeCommercialLaunchGate
{
    public const SCHEMA = 'KMJ_CODEBRIDGE_COMMERCIAL_LAUNCH_GATE_V1';

    /** @var list<string> */
    private const TRIAL_PREREQUISITES = [
        'plan_catalog_aligned',
        'usage_metering_verified',
        'legal_tax_disclosure_ready',
        'owner_explicit_approval',
    ];

    /** @var list<string> */
    private const CHECKOUT_PREREQUISITES = [
        'plan_catalog_aligned',
        'sandbox_webhook_verified',
        'usage_metering_verified',
        'legal_tax_disclosure_ready',
        'rollback_witness_fresh',
        'owner_explicit_approval',
    ];

    /**
     * @param  array<string, bool>  $checks
     * @return array<string, mixed>
     */
    public static function evaluate(array $checks): array
    {
        $missing = [];
        foreach (self::CHECKOUT_PREREQUISITES as $key) {
            if (($checks[$key] ?? false) !== true) {
                $missing[] = $key;
            }
        }

        $trialMissing = [];
        foreach (self::TRIAL_PREREQUISITES as $key) {
            if (($checks[$key] ?? false) !== true) {
                $trialMissing[] = $key;
            }
        }

        $canActivateTrial = $trialMissing === [];
        $canActivateCheckout = $missing === [];

        return [
            'schema' => self::SCHEMA,
            'ready_for_live_revenue' => $canActivateCheckout,
            'can_activate_trial' => $canActivateTrial,
            'can_activate_checkout' => $canActivateCheckout,
            'missing_trial_prerequisites' => $trialMissing,
            'missing_prerequisites' => $missing,
            'trial_live' => false,
            'checkout_live' => false,
            'meter_live' => false,
        ];
    }
}
