<?php

declare(strict_types=1);

namespace App\Services\Kristi;

use DateTimeImmutable;

/**
 * Kristi Phase 4 governed operating layer kernel per ADR-005:
 * CapabilityRegistry, ToolRegistry, RiskTierClassifier (Tiers A/B/C/D),
 * ApprovalTokenLedger, IndependentVerifier, AuditLog, and verified-zero
 * ModelFabric routing with NO_FREE_ROUTE_AVAILABLE fail-closed invariant.
 */
final class KristiGovernedKernel
{
    public const TIER_A = 'tier_a_reversible_autonomous';

    public const TIER_B = 'tier_b_guarded_internal';

    public const TIER_C = 'tier_c_approval_gated';

    public const TIER_D = 'tier_d_diagnose_only';

    public const NO_FREE_ROUTE_AVAILABLE = 'NO_FREE_ROUTE_AVAILABLE';

    /** @var array<string, array{tier: string, tool: string, description: string}> */
    private array $capabilities = [];

    /** @var array<string, array{approvedBy: string, expiresAt: DateTimeImmutable, consumed: bool, scope: string}> */
    private array $approvalTokens = [];

    /** @var list<array<string, mixed>> */
    private array $auditLog = [];

    public function registerCapability(string $capability, string $tool, string $tier, string $description): void
    {
        $allowedTiers = [self::TIER_A, self::TIER_B, self::TIER_C, self::TIER_D];
        if (! in_array($tier, $allowedTiers, true)) {
            throw new \InvalidArgumentException('Unsupported Kristi risk tier: '.$tier);
        }

        $this->capabilities[$capability] = [
            'tier' => $tier,
            'tool' => $tool,
            'description' => $description,
        ];
    }

    public function issueApprovalToken(
        string $token,
        string $scope,
        string $approvedBy,
        DateTimeImmutable $expiresAt,
    ): void {
        $this->approvalTokens[$token] = [
            'approvedBy' => $approvedBy,
            'expiresAt' => $expiresAt,
            'consumed' => false,
            'scope' => $scope,
        ];
    }

    /**
     * Evaluate and gate a capability execution request per ADR-005.
     *
     * @return array{allowed: bool, tier: string, reasonCode: string, mode: string}
     */
    public function authorize(
        string $capability,
        ?string $approvalToken = null,
        bool $independentVerificationPassed = false,
        ?DateTimeImmutable $now = null,
    ): array {
        $clock = $now ?? new DateTimeImmutable('now');

        if (! isset($this->capabilities[$capability])) {
            return $this->recordDecision($capability, 'unregistered', false, 'CAPABILITY_NOT_REGISTERED', 'denied', $clock);
        }

        $entry = $this->capabilities[$capability];
        $tier = $entry['tier'];

        if ($tier === self::TIER_D) {
            return $this->recordDecision($capability, $tier, false, 'TIER_D_DIAGNOSE_ONLY', 'diagnose_only', $clock);
        }

        if ($tier === self::TIER_C) {
            if ($approvalToken === null || ! isset($this->approvalTokens[$approvalToken])) {
                return $this->recordDecision($capability, $tier, false, 'OWNER_APPROVAL_TOKEN_REQUIRED', 'blocked', $clock);
            }

            $ledger = $this->approvalTokens[$approvalToken];
            if ($ledger['consumed']) {
                return $this->recordDecision($capability, $tier, false, 'APPROVAL_TOKEN_ALREADY_CONSUMED', 'blocked', $clock);
            }

            if ($ledger['scope'] !== $capability) {
                return $this->recordDecision($capability, $tier, false, 'APPROVAL_TOKEN_SCOPE_MISMATCH', 'blocked', $clock);
            }

            if ($ledger['expiresAt'] <= $clock) {
                return $this->recordDecision($capability, $tier, false, 'APPROVAL_TOKEN_EXPIRED', 'blocked', $clock);
            }

            if (! $independentVerificationPassed) {
                return $this->recordDecision($capability, $tier, false, 'INDEPENDENT_VERIFICATION_REQUIRED', 'blocked', $clock);
            }

            $this->approvalTokens[$approvalToken]['consumed'] = true;

            return $this->recordDecision($capability, $tier, true, 'APPROVED_TIER_C_EXECUTION', 'execute', $clock);
        }

        if ($tier === self::TIER_B && ! $independentVerificationPassed) {
            return $this->recordDecision($capability, $tier, false, 'TIER_B_GUARD_VERIFICATION_REQUIRED', 'blocked', $clock);
        }

        return $this->recordDecision($capability, $tier, true, 'AUTHORIZED_AUTONOMOUS', 'execute', $clock);
    }

    /**
     * Select a verified zero-cost ModelFabric route. Fails closed with
     * NO_FREE_ROUTE_AVAILABLE and never falls back to paid models.
     *
     * @param  list<array<string, mixed>>  $routes
     * @return array{selected: bool, routeId: ?string, reasonCode: string, paidFallbackAllowed: bool}
     */
    public function selectVerifiedZeroRoute(array $routes): array
    {
        foreach ($routes as $route) {
            $zeroVerified = ($route['verified_zero_cost'] ?? false) === true;
            $healthy = ($route['healthy'] ?? false) === true;
            $quota = $route['remaining_quota'] ?? 0;

            if ($zeroVerified && $healthy && is_int($quota) && $quota > 0) {
                return [
                    'selected' => true,
                    'routeId' => (string) ($route['route_id'] ?? ''),
                    'reasonCode' => 'VERIFIED_ZERO_ROUTE_SELECTED',
                    'paidFallbackAllowed' => false,
                ];
            }
        }

        return [
            'selected' => false,
            'routeId' => null,
            'reasonCode' => self::NO_FREE_ROUTE_AVAILABLE,
            'paidFallbackAllowed' => false,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function auditEntries(): array
    {
        return $this->auditLog;
    }

    /**
     * @return array{allowed: bool, tier: string, reasonCode: string, mode: string}
     */
    private function recordDecision(
        string $capability,
        string $tier,
        bool $allowed,
        string $reasonCode,
        string $mode,
        DateTimeImmutable $clock,
    ): array {
        $this->auditLog[] = [
            'capability' => $capability,
            'tier' => $tier,
            'allowed' => $allowed,
            'reasonCode' => $reasonCode,
            'mode' => $mode,
            'at' => $clock->format(DATE_ATOM),
        ];

        return [
            'allowed' => $allowed,
            'tier' => $tier,
            'reasonCode' => $reasonCode,
            'mode' => $mode,
        ];
    }
}
