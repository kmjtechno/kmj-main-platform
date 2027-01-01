<?php

declare(strict_types=1);

namespace App\Services\Licensing\CodeBridge;

use DomainException;

/**
 * Pure, fail-closed batch ingestor and customer usage summary aggregator for
 * signed KMJ CodeBridge gateway execution receipts (Phase 6 Step 6).
 *
 * Bridges CodeBridgeUsageReceiptVerifier (Ed25519 JWS) and
 * CodeBridgeTrialAndUsagePolicy (docs/PRICING.md UTC monthly quota rules):
 * - Fail-closed Ed25519 signature, kid, timestamp skew, and derived-claim checks
 * - Strict tenant isolation (rejects cross-tenant receipt injection)
 * - Exact-once execution_id deduplication with replay-conflict detection
 * - Authoritative UTC calendar-month scoping (00:00 UTC day 1 reset)
 * - Self-hosted Apache-2.0 unmetered invariant and zero-overage enforcement
 * - Source-only contract: never mutates billing state or activates live metering.
 */
final class CodeBridgeUsageReceiptIngestor
{
    public const MAX_BATCH_SIZE = 1000;

    /**
     * Verifies, deduplicates, and aggregates a batch of signed execution receipts
     * into a deterministic UTC monthly customer usage summary.
     *
     * @param  list<string>  $tokens  Compact JWS Ed25519 usage receipts
     * @param  array<string, string>  $publicKeysByKid  Map of kid => raw 32-byte Ed25519 public key binary
     * @param  list<string>  $previouslySeenExecutionIds  Execution IDs already persisted for this tenant
     * @return array{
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
     * }
     */
    public static function ingestBatch(
        array $tokens,
        array $publicKeysByKid,
        string $expectedTenant,
        string $planId,
        int $nowUnix,
        ?int $seatCount = null,
        bool $selfHosted = false,
        array $previouslySeenExecutionIds = [],
        int $priorCountedCalls = 0,
    ): array {
        if (! preg_match('/\A[A-Za-z0-9_-]{1,64}\z/D', $expectedTenant)) {
            throw new DomainException('USAGE_INGEST_INVALID_TENANT');
        }
        if (count($tokens) > self::MAX_BATCH_SIZE) {
            throw new DomainException('USAGE_INGEST_BATCH_TOO_LARGE');
        }
        if ($priorCountedCalls < 0 || $priorCountedCalls > 9007199254740991) {
            throw new DomainException('CODEBRIDGE_INVALID_USAGE_COUNT');
        }

        $window = CodeBridgeTrialAndUsagePolicy::monthlyWindowUtc($nowUnix);
        $baselineQuota = CodeBridgeTrialAndUsagePolicy::evaluateQuota($planId, $priorCountedCalls, $seatCount);

        /** @var array<string, true> $seenPrior */
        $seenPrior = [];
        foreach ($previouslySeenExecutionIds as $priorId) {
            if (! preg_match('/\A[A-Za-z0-9_.:-]{1,128}\z/D', $priorId)) {
                throw new DomainException('USAGE_INGEST_INVALID_EXECUTION_ID');
            }
            $seenPrior[$priorId] = true;
        }

        /** @var array<string, array<string, mixed>> $seenInBatch */
        $seenInBatch = [];
        /** @var list<string> $acceptedExecutionIds */
        $acceptedExecutionIds = [];
        $receiptsVerified = 0;
        $countableCalls = 0;
        $nonCountableCalls = 0;
        $deduplicatedCalls = 0;
        $outOfPeriodCalls = 0;

        foreach ($tokens as $token) {
            $verified = CodeBridgeUsageReceiptVerifier::verify($token, $publicKeysByKid, $nowUnix);
            $payload = $verified['payload'];
            $receiptsVerified++;

            if ($payload['tenant'] !== $expectedTenant) {
                throw new DomainException('USAGE_INGEST_TENANT_MISMATCH');
            }

            $executionId = $payload['execution_id'];
            if (array_key_exists($executionId, $seenInBatch)) {
                if ($seenInBatch[$executionId] !== $payload) {
                    throw new DomainException('USAGE_INGEST_REPLAY_CONFLICT');
                }
                $deduplicatedCalls++;

                continue;
            }
            if (array_key_exists($executionId, $seenPrior)) {
                $deduplicatedCalls++;

                continue;
            }

            $seenInBatch[$executionId] = $payload;
            $acceptedExecutionIds[] = $executionId;

            if ($payload['period_utc'] !== $window['period']) {
                $outOfPeriodCalls++;

                continue;
            }

            if (CodeBridgeTrialAndUsagePolicy::shouldCountExecution($payload['outcome'], false)) {
                $countableCalls++;
            } else {
                $nonCountableCalls++;
            }
        }

        $totalUsed = $priorCountedCalls + $countableCalls;
        if ($selfHosted) {
            $quota = [
                'plan' => $baselineQuota['plan'],
                'used_calls' => $totalUsed,
                'allowance_calls' => null,
                'remaining_calls' => null,
                'utilization_percent' => null,
                'status' => 'unmetered',
                'warning' => false,
                'pause_hosted_execution' => false,
                'overage_allowed' => false,
                'forced_upgrade' => false,
            ];
        } else {
            $quota = CodeBridgeTrialAndUsagePolicy::evaluateQuota($planId, $totalUsed, $seatCount);
        }

        return [
            'tenant' => $expectedTenant,
            'plan' => $baselineQuota['plan'],
            'period_utc' => $window['period'],
            'period_start_at' => $window['start_at'],
            'period_reset_at' => $window['reset_at'],
            'meter_live' => false,
            'self_hosted_unmetered' => $selfHosted,
            'receipts_verified' => $receiptsVerified,
            'countable_calls' => $countableCalls,
            'non_countable_calls' => $nonCountableCalls,
            'deduplicated_calls' => $deduplicatedCalls,
            'out_of_period_calls' => $outOfPeriodCalls,
            'accepted_execution_ids' => $acceptedExecutionIds,
            'quota' => $quota,
        ];
    }
}
