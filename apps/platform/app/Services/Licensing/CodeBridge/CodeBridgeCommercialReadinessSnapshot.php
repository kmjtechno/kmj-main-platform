<?php

declare(strict_types=1);

namespace App\Services\Licensing\CodeBridge;

/**
 * Pure, fail-closed owner commercial readiness snapshot aggregating:
 * - CodeBridgePlanCatalog (docs/PRICING.md-aligned INR/USD plans and limits)
 * - CodeBridgeTrialAndUsagePolicy (authoritative UTC monthly window)
 * - CodeBridgeProTrialLifecycle (14-day card-free Pro trial invariants)
 * - CodeBridgeCommercialLaunchGate (explicit prerequisite evaluation)
 *
 * Never mutates billing state, never fabricates gateway proofs, and always
 * reports trial_live=false, checkout_live=false, and meter_live=false.
 */
final class CodeBridgeCommercialReadinessSnapshot
{
    public const SCHEMA = 'KMJ_CODEBRIDGE_COMMERCIAL_READINESS_SNAPSHOT_V1';

    /**
     * Build a deterministic, secret-free commercial readiness snapshot.
     *
     * @param  array<string, bool>  $gateChecks
     * @return array<string, mixed>
     */
    public static function build(int $nowUnix, array $gateChecks = []): array
    {
        $plans = CodeBridgePlanCatalog::all();
        $rails = CodeBridgePlanCatalog::checkoutRails();
        $window = CodeBridgeTrialAndUsagePolicy::monthlyWindowUtc($nowUnix);

        $catalogAligned = self::isPlanCatalogAligned($plans);
        $effectiveChecks = array_merge($gateChecks, [
            'plan_catalog_aligned' => $catalogAligned && (($gateChecks['plan_catalog_aligned'] ?? true) === true),
        ]);

        $launchGate = CodeBridgeCommercialLaunchGate::evaluate($effectiveChecks);

        return [
            'schema' => self::SCHEMA,
            'utc_window' => $window,
            'catalog' => [
                'plan_count' => count($plans),
                'aligned_with_pricing_doc' => $catalogAligned,
                'plans' => array_map(
                    static fn (array $plan): array => [
                        'id' => $plan['id'],
                        'label' => $plan['label'],
                        'monthly_calls' => $plan['monthly_calls'],
                        'monthly_price_inr' => $plan['monthly_price_inr'],
                        'annual_price_inr' => $plan['annual_price_inr'],
                        'monthly_price_usd' => $plan['monthly_price_usd'],
                        'annual_price_usd' => $plan['annual_price_usd'],
                        'custom_pricing' => $plan['custom_pricing'],
                    ],
                    $plans,
                ),
            ],
            'checkout_rails' => $rails,
            'trial_policy' => [
                'trial_days' => CodeBridgeProTrialLifecycle::TRIAL_DAYS,
                'trial_plan_id' => CodeBridgeProTrialLifecycle::TRIAL_PLAN_ID,
                'fallback_plan_id' => CodeBridgeProTrialLifecycle::FALLBACK_PLAN_ID,
                'card_required' => false,
                'auto_convert' => false,
                'non_destructive_expiry' => true,
                'trial_live' => false,
            ],
            'launch_gate' => $launchGate,
            'flags' => [
                'trial_live' => false,
                'checkout_live' => false,
                'meter_live' => false,
                'self_hosted_unmetered' => true,
            ],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $plans
     */
    private static function isPlanCatalogAligned(array $plans): bool
    {
        $byId = [];
        foreach ($plans as $plan) {
            if (is_string($plan['id'] ?? null)) {
                $byId[$plan['id']] = $plan;
            }
        }

        $community = $byId['community'] ?? null;
        $pro = $byId['pro'] ?? null;
        $team = $byId['team'] ?? null;
        $business = $byId['business'] ?? null;

        if (! is_array($community) || ! is_array($pro) || ! is_array($team) || ! is_array($business)) {
            return false;
        }

        return ($community['monthly_calls'] ?? null) === 10000
            && ($pro['monthly_calls'] ?? null) === 250000
            && ($pro['monthly_price_inr'] ?? null) === 149
            && ($pro['annual_price_inr'] ?? null) === 1299
            && ($pro['monthly_price_usd'] ?? null) === 3.99
            && ($pro['annual_price_usd'] ?? null) === 35.0
            && ($team['monthly_calls'] ?? null) === 1000000
            && ($business['custom_pricing'] ?? null) === true;
    }
}
