<?php

declare(strict_types=1);

namespace App\Services\Licensing\CodeBridge;

use DomainException;

/**
 * Pure, fail-closed customer-facing read-only usage & 14-day Pro trial view
 * contract for KMJ CodeBridge (Phase 6 Step 8).
 *
 * Projects attested output from CodeBridgeUsageReceiptIngestor and trial state
 * from CodeBridgeTrialAndUsagePolicy into a secret-free UI/API view model:
 * - Never leaks raw receipt tokens, signing keys, or execution IDs
 * - Distinguishes missing/unverified receipts (`used_calls: null`) from zero usage
 * - Preserves `meter_live: false`, `checkout_live: false`, zero-overage, and
 *   self-hosted Apache-2.0 unmetered disclosures until separate owner approval
 * - Enforces tenant, plan, and UTC calendar-month alignment (fail-closed).
 */
final class CodeBridgeCustomerUsageViewContract
{
    public const SCHEMA = 'KMJ_CODEBRIDGE_CUSTOMER_USAGE_VIEW_V1';

    /**
     * @param  array{
     *     tenant: string,
     *     plan: string,
     *     period_utc: string,
     *     period_start_at: int,
     *     period_reset_at: int,
     *     meter_live: bool,
     *     self_hosted_unmetered: bool,
     *     receipts_verified: int,
     *     countable_calls: int,
     *     non_countable_calls: int,
     *     deduplicated_calls: int,
     *     out_of_period_calls: int,
     *     accepted_execution_ids: list<string>,
     *     quota: array{
     *         plan: string,
     *         used_calls: int,
     *         allowance_calls: int|null,
     *         remaining_calls: int|null,
     *         utilization_percent: float|null,
     *         status: string,
     *         warning: bool,
     *         pause_hosted_execution: bool,
     *         overage_allowed: bool,
     *         forced_upgrade: bool
     *     }
     * }|null  $ingestedSummary
     * @param  array{
     *     is_new_account?: bool,
     *     has_prior_trial?: bool,
     *     has_paid_history?: bool,
     *     active_trial_ends_at?: int|null
     * }  $trialContext
     * @return array{
     *     schema: string,
     *     tenant: string,
     *     plan: string,
     *     period_utc: string,
     *     period_start_at: int,
     *     period_reset_at: int,
     *     meter_live: bool,
     *     checkout_live: bool,
     *     self_hosted_unmetered: bool,
     *     receipts_attested: bool,
     *     usage: array{
     *         status: string,
     *         used_calls: int|null,
     *         allowance_calls: int|null,
     *         remaining_calls: int|null,
     *         utilization_percent: float|null,
     *         warning: bool,
     *         pause_hosted_execution: bool,
     *         overage_allowed: bool,
     *         forced_upgrade: bool
     *     },
     *     trial: array{
     *         state: string,
     *         eligible: bool,
     *         reason: string,
     *         plan: string|null,
     *         duration_days: int,
     *         ends_at: int|null,
     *         days_remaining: int|null,
     *         card_required: bool,
     *         auto_convert: bool,
     *         expiry_plan: string,
     *         destructive_downgrade: bool
     *     },
     *     disclosures: array{
     *         self_hosted_apache2_unmetered: bool,
     *         ai_provider_fees_separate: bool,
     *         no_automatic_overage_charges: bool,
     *         utc_calendar_month_reset: bool
     *     }
     * }
     */
    public static function build(
        string $tenant,
        string $planId,
        int $nowUnix,
        ?array $ingestedSummary = null,
        array $trialContext = [],
        ?int $seatCount = null,
        bool $selfHosted = false,
    ): array {
        if (! preg_match('/\A[A-Za-z0-9_-]{1,64}\z/D', $tenant)) {
            throw new DomainException('USAGE_VIEW_INVALID_TENANT');
        }

        $window = CodeBridgeTrialAndUsagePolicy::monthlyWindowUtc($nowUnix);
        $baselineQuota = CodeBridgeTrialAndUsagePolicy::evaluateQuota($planId, 0, $seatCount);
        $normalizedPlan = $baselineQuota['plan'];

        $receiptsAttested = false;
        if ($ingestedSummary !== null) {
            if ($ingestedSummary['tenant'] !== $tenant) {
                throw new DomainException('USAGE_VIEW_TENANT_MISMATCH');
            }
            if ($ingestedSummary['period_utc'] !== $window['period']) {
                throw new DomainException('USAGE_VIEW_PERIOD_MISMATCH');
            }
            if ($ingestedSummary['plan'] !== $normalizedPlan) {
                throw new DomainException('USAGE_VIEW_PLAN_MISMATCH');
            }
            if ($ingestedSummary['self_hosted_unmetered'] !== $selfHosted) {
                throw new DomainException('USAGE_VIEW_MODE_MISMATCH');
            }

            $receiptsAttested = $ingestedSummary['receipts_verified'] > 0;
            $quota = $ingestedSummary['quota'];
            $usage = [
                'status' => $quota['status'],
                'used_calls' => $quota['used_calls'],
                'allowance_calls' => $quota['allowance_calls'],
                'remaining_calls' => $quota['remaining_calls'],
                'utilization_percent' => $quota['utilization_percent'],
                'warning' => $quota['warning'],
                'pause_hosted_execution' => $quota['pause_hosted_execution'],
                'overage_allowed' => false,
                'forced_upgrade' => false,
            ];
        } elseif ($selfHosted) {
            $usage = [
                'status' => 'unmetered',
                'used_calls' => null,
                'allowance_calls' => null,
                'remaining_calls' => null,
                'utilization_percent' => null,
                'warning' => false,
                'pause_hosted_execution' => false,
                'overage_allowed' => false,
                'forced_upgrade' => false,
            ];
        } else {
            $usage = [
                'status' => 'unverified',
                'used_calls' => null,
                'allowance_calls' => $baselineQuota['allowance_calls'],
                'remaining_calls' => null,
                'utilization_percent' => null,
                'warning' => false,
                'pause_hosted_execution' => false,
                'overage_allowed' => false,
                'forced_upgrade' => false,
            ];
        }

        $trial = self::buildTrialState($trialContext, $nowUnix);

        return [
            'schema' => self::SCHEMA,
            'tenant' => $tenant,
            'plan' => $normalizedPlan,
            'period_utc' => $window['period'],
            'period_start_at' => $window['start_at'],
            'period_reset_at' => $window['reset_at'],
            'meter_live' => false,
            'checkout_live' => false,
            'self_hosted_unmetered' => $selfHosted,
            'receipts_attested' => $receiptsAttested,
            'usage' => $usage,
            'trial' => $trial,
            'disclosures' => [
                'self_hosted_apache2_unmetered' => true,
                'ai_provider_fees_separate' => true,
                'no_automatic_overage_charges' => true,
                'utc_calendar_month_reset' => true,
            ],
        ];
    }

    /**
     * @param  array{
     *     is_new_account?: bool,
     *     has_prior_trial?: bool,
     *     has_paid_history?: bool,
     *     active_trial_ends_at?: int|null
     * }  $trialContext
     * @return array{
     *     state: string,
     *     eligible: bool,
     *     reason: string,
     *     plan: string|null,
     *     duration_days: int,
     *     ends_at: int|null,
     *     days_remaining: int|null,
     *     card_required: bool,
     *     auto_convert: bool,
     *     expiry_plan: string,
     *     destructive_downgrade: bool
     * }
     */
    private static function buildTrialState(array $trialContext, int $nowUnix): array
    {
        $activeEndsAt = $trialContext['active_trial_ends_at'] ?? null;
        if ($activeEndsAt !== null) {
            if ($activeEndsAt < 0 || $activeEndsAt > 9007199254740991) {
                throw new DomainException('CODEBRIDGE_INVALID_TIME');
            }

            if ($activeEndsAt > $nowUnix) {
                $remainingSeconds = $activeEndsAt - $nowUnix;
                $daysRemaining = min(
                    CodeBridgeTrialAndUsagePolicy::MAX_TRIAL_DAYS,
                    max(1, (int) ceil($remainingSeconds / 86400)),
                );

                return [
                    'state' => 'active',
                    'eligible' => false,
                    'reason' => 'TRIAL_ACTIVE',
                    'plan' => CodeBridgeTrialAndUsagePolicy::TRIAL_PLAN,
                    'duration_days' => CodeBridgeTrialAndUsagePolicy::MAX_TRIAL_DAYS,
                    'ends_at' => $activeEndsAt,
                    'days_remaining' => $daysRemaining,
                    'card_required' => false,
                    'auto_convert' => false,
                    'expiry_plan' => CodeBridgeTrialAndUsagePolicy::EXPIRY_PLAN,
                    'destructive_downgrade' => false,
                ];
            }

            return [
                'state' => 'expired',
                'eligible' => false,
                'reason' => 'TRIAL_EXPIRED',
                'plan' => null,
                'duration_days' => 0,
                'ends_at' => $activeEndsAt,
                'days_remaining' => 0,
                'card_required' => false,
                'auto_convert' => false,
                'expiry_plan' => CodeBridgeTrialAndUsagePolicy::EXPIRY_PLAN,
                'destructive_downgrade' => false,
            ];
        }

        $eval = CodeBridgeTrialAndUsagePolicy::evaluateTrialEligibility(
            $trialContext['is_new_account'] ?? false,
            $trialContext['has_prior_trial'] ?? false,
            $trialContext['has_paid_history'] ?? false,
            $nowUnix,
        );

        return [
            'state' => $eval['eligible'] ? 'eligible' : 'ineligible',
            'eligible' => $eval['eligible'],
            'reason' => $eval['reason'],
            'plan' => $eval['plan'],
            'duration_days' => $eval['duration_days'],
            'ends_at' => $eval['ends_at'],
            'days_remaining' => $eval['eligible'] ? $eval['duration_days'] : null,
            'card_required' => false,
            'auto_convert' => false,
            'expiry_plan' => $eval['expiry_plan'],
            'destructive_downgrade' => false,
        ];
    }
}
