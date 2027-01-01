<?php

declare(strict_types=1);

namespace App\Services\Licensing\CodeBridge;

use DomainException;

/**
 * Pure, fail-closed end-to-end processor for KMJ_CODEBRIDGE_USAGE_BATCH_V1
 * envelopes emitted by kmj-codebridge src/hosted-usage-batch.js (Phase 6 Step 9).
 *
 * Completes the source-only cryptographic pipeline:
 *   JS Gateway Batch Emitter -> Ed25519 JWS Envelope -> PHP Envelope Processor
 *   -> CodeBridgeUsageReceiptVerifier -> CodeBridgeUsageReceiptIngestor
 *   -> CodeBridgeCustomerUsageViewContract
 *
 * Never mutates billing tables or activates live metering without owner gates.
 */
final class CodeBridgeUsageBatchEnvelopeProcessor
{
    public const EXPECTED_SCHEMA = 'KMJ_CODEBRIDGE_USAGE_BATCH_V1';

    /**
     * Validates a gateway-emitted usage batch envelope, ingests its signed
     * Ed25519 receipts, and projects a secret-free customer usage view.
     *
     * @param  array<string, mixed>  $envelope  Decoded KMJ_CODEBRIDGE_USAGE_BATCH_V1 JSON object
     * @param  array<string, string>  $publicKeysByKid  Map of kid => raw 32-byte Ed25519 public key binary
     * @param  array{
     *     is_new_account?: bool,
     *     has_prior_trial?: bool,
     *     has_paid_history?: bool,
     *     active_trial_ends_at?: int|null
     * }  $trialContext
     * @param  list<string>  $previouslySeenExecutionIds
     * @param  list<string>  $previouslyProcessedBatchIds
     * @return array{
     *     batch_id: string,
     *     kid: string,
     *     flushed_at: int,
     *     ingested: array<string, mixed>,
     *     customer_view: array<string, mixed>
     * }
     */
    public static function process(
        array $envelope,
        array $publicKeysByKid,
        string $expectedTenant,
        string $planId,
        int $nowUnix,
        array $trialContext = [],
        ?int $seatCount = null,
        bool $selfHosted = false,
        array $previouslySeenExecutionIds = [],
        array $previouslyProcessedBatchIds = [],
        int $priorCountedCalls = 0,
    ): array {
        if (($envelope['schema'] ?? null) !== self::EXPECTED_SCHEMA) {
            throw new DomainException('USAGE_BATCH_INVALID_SCHEMA');
        }

        $batchId = $envelope['batch_id'] ?? null;
        if (! is_string($batchId) || ! preg_match('/\A[A-Za-z0-9_.:-]{1,128}\z/D', $batchId)) {
            throw new DomainException('USAGE_BATCH_INVALID_ID');
        }
        if (in_array($batchId, $previouslyProcessedBatchIds, true)) {
            throw new DomainException('USAGE_BATCH_DUPLICATE_ID');
        }

        $tenant = $envelope['tenant'] ?? null;
        if (! is_string($tenant) || $tenant !== $expectedTenant) {
            throw new DomainException('USAGE_BATCH_TENANT_MISMATCH');
        }

        $kid = $envelope['kid'] ?? null;
        if (! is_string($kid) || ! preg_match('/\A[A-Za-z0-9_-]{1,128}\z/D', $kid) || ! array_key_exists($kid, $publicKeysByKid)) {
            throw new DomainException('USAGE_BATCH_UNKNOWN_KEY');
        }

        $flushedAt = $envelope['flushed_at'] ?? null;
        if (! is_int($flushedAt) || $flushedAt < 0 || $flushedAt > 9007199254740991) {
            throw new DomainException('USAGE_BATCH_INVALID_TIME');
        }
        if ($flushedAt > $nowUnix + CodeBridgeUsageReceiptVerifier::MAX_FUTURE_SKEW_SECONDS) {
            throw new DomainException('USAGE_BATCH_FUTURE_TIMESTAMP');
        }

        if (($envelope['meter_live'] ?? null) !== false) {
            throw new DomainException('USAGE_BATCH_LIVE_METER_NOT_APPROVED');
        }

        $count = $envelope['count'] ?? null;
        $rawTokens = $envelope['tokens'] ?? null;
        $rawExecutionIds = $envelope['execution_ids'] ?? null;
        if (
            ! is_int($count)
            || $count < 0
            || $count > CodeBridgeUsageReceiptIngestor::MAX_BATCH_SIZE
            || ! is_array($rawTokens)
            || ! array_is_list($rawTokens)
            || ! is_array($rawExecutionIds)
            || ! array_is_list($rawExecutionIds)
            || count($rawTokens) !== $count
            || count($rawExecutionIds) !== $count
        ) {
            throw new DomainException('USAGE_BATCH_COUNT_MISMATCH');
        }

        /** @var list<string> $tokens */
        $tokens = [];
        /** @var list<string> $declaredIds */
        $declaredIds = [];
        foreach ($rawTokens as $i => $rawToken) {
            $rawExecId = $rawExecutionIds[$i];
            if (! is_string($rawToken) || ! is_string($rawExecId)) {
                throw new DomainException('USAGE_BATCH_MALFORMED_ITEM');
            }
            $verified = CodeBridgeUsageReceiptVerifier::verify($rawToken, $publicKeysByKid, $nowUnix);
            if ($verified['kid'] !== $kid || $verified['payload']['execution_id'] !== $rawExecId) {
                throw new DomainException('USAGE_BATCH_MANIFEST_MISMATCH');
            }
            $tokens[] = $rawToken;
            $declaredIds[] = $rawExecId;
        }

        if (count(array_unique($declaredIds)) !== count($declaredIds)) {
            throw new DomainException('USAGE_BATCH_DUPLICATE_EXECUTION_ID');
        }

        $ingested = CodeBridgeUsageReceiptIngestor::ingestBatch(
            $tokens,
            $publicKeysByKid,
            $expectedTenant,
            $planId,
            $nowUnix,
            $seatCount,
            $selfHosted,
            $previouslySeenExecutionIds,
            $priorCountedCalls,
        );

        $customerView = CodeBridgeCustomerUsageViewContract::build(
            $expectedTenant,
            $planId,
            $nowUnix,
            $ingested,
            $trialContext,
            $seatCount,
            $selfHosted,
        );

        return [
            'batch_id' => $batchId,
            'kid' => $kid,
            'flushed_at' => $flushedAt,
            'ingested' => $ingested,
            'customer_view' => $customerView,
        ];
    }
}
