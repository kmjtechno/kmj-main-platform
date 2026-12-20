<?php

declare(strict_types=1);

namespace App\Services\Kristi;

/**
 * Deterministic ADR-004 / ADR-005 / ADR-009 policy gate for Kristi execution.
 * Enforces owner-only authority, verified-zero AI routing, exact-SHA binding,
 * and Passkey-signed mobile approval tokens for Tier C operations.
 */
final class KristiPolicyGate
{
    public function __construct(
        private readonly KristiCapabilityRegistry $registry,
    ) {}

    /**
     * @param array{
     *     passkey_verified?: bool,
     *     capability_id?: string,
     *     target_sha?: string|null,
     *     expires_at_unix?: int
     * }|null $approvalToken
     */
    public function evaluate(
        string $capabilityId,
        bool $isOwner,
        bool $freeAiRouteVerified,
        ?string $targetSha = null,
        ?array $approvalToken = null,
        ?int $nowUnix = null,
    ): KristiPolicyDecision {
        if (! $isOwner) {
            return new KristiPolicyDecision(
                allowed: false,
                action: 'deny',
                reason: 'owner_only_denied',
                capabilityId: $capabilityId,
            );
        }

        $capability = $this->registry->find($capabilityId);
        if ($capability === null) {
            return new KristiPolicyDecision(
                allowed: false,
                action: 'deny',
                reason: 'unknown_capability_denied',
                capabilityId: $capabilityId,
            );
        }

        if (! $freeAiRouteVerified) {
            return new KristiPolicyDecision(
                allowed: false,
                action: 'deny',
                reason: 'NO_FREE_ROUTE_AVAILABLE',
                capabilityId: $capability->id,
                tier: $capability->tier,
            );
        }

        if ($capability->requiresExactSha && ($targetSha === null || preg_match('/^[a-f0-9]{40}$/', $targetSha) !== 1)) {
            return new KristiPolicyDecision(
                allowed: false,
                action: 'deny',
                reason: 'exact_sha_required',
                capabilityId: $capability->id,
                tier: $capability->tier,
            );
        }

        if ($capability->tier->isDiagnoseOnly()) {
            return new KristiPolicyDecision(
                allowed: false,
                action: 'diagnose_and_stage_only',
                reason: 'tier_d_destructive_blocked',
                capabilityId: $capability->id,
                tier: $capability->tier,
            );
        }

        if ($capability->tier->allowsAutonomousExecution()) {
            return new KristiPolicyDecision(
                allowed: true,
                action: 'execute_autonomous',
                reason: 'policy_autonomous_allowed',
                capabilityId: $capability->id,
                tier: $capability->tier,
            );
        }

        $now = $nowUnix ?? time();
        if ($this->isApprovalTokenValid($capability, $targetSha, $approvalToken, $now)) {
            return new KristiPolicyDecision(
                allowed: true,
                action: 'execute_approved',
                reason: 'mobile_passkey_approval_verified',
                capabilityId: $capability->id,
                tier: $capability->tier,
                requiresPasskeyApproval: true,
            );
        }

        return new KristiPolicyDecision(
            allowed: false,
            action: 'require_mobile_passkey_approval',
            reason: 'tier_c_approval_required',
            capabilityId: $capability->id,
            tier: $capability->tier,
            requiresPasskeyApproval: true,
        );
    }

    /**
     * @param array{
     *     passkey_verified?: bool,
     *     capability_id?: string,
     *     target_sha?: string|null,
     *     expires_at_unix?: int
     * }|null $approvalToken
     */
    private function isApprovalTokenValid(
        KristiCapability $capability,
        ?string $targetSha,
        ?array $approvalToken,
        int $nowUnix,
    ): bool {
        if ($approvalToken === null) {
            return false;
        }

        if (($approvalToken['passkey_verified'] ?? false) !== true) {
            return false;
        }

        if (($approvalToken['capability_id'] ?? '') !== $capability->id) {
            return false;
        }

        $expiresAt = $approvalToken['expires_at_unix'] ?? 0;
        if ($expiresAt <= $nowUnix) {
            return false;
        }

        if ($capability->requiresExactSha && ($approvalToken['target_sha'] ?? null) !== $targetSha) {
            return false;
        }

        return true;
    }
}
