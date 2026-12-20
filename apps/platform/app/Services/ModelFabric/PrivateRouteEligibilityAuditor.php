<?php

declare(strict_types=1);

namespace App\Services\ModelFabric;

use DateTimeImmutable;

/**
 * Audits ModelFabric private-source route eligibility across providers.
 * Enforces account-specific zero-cost proof, no-training/private-source terms,
 * numeric zero pricing, active quota, and non-expired evidence without ever
 * fabricating proof or permitting paid/local fallback.
 */
final class PrivateRouteEligibilityAuditor
{
    public const NO_FREE_ROUTE_AVAILABLE = 'NO_FREE_ROUTE_AVAILABLE';

    /**
     * Audit a list of provider route candidates and return eligible routes
     * plus exact fail-closed diagnostic reasons for every ineligible route.
     *
     * @param  list<array<string, mixed>>  $candidates
     * @return array{
     *     eligibleCount: int,
     *     status: string,
     *     fallbackAllowed: bool,
     *     eligibleRoutes: list<array<string, mixed>>,
     *     rejectedRoutes: list<array{routeId: string, provider: string, reasons: list<string>}>
     * }
     */
    public function audit(array $candidates, ?DateTimeImmutable $now = null): array
    {
        $clock = $now ?? new DateTimeImmutable('now');
        $eligible = [];
        $rejected = [];

        foreach ($candidates as $candidate) {
            $routeId = trim((string) ($candidate['route_id'] ?? 'unknown'));
            $provider = strtolower(trim((string) ($candidate['provider'] ?? 'unknown')));
            $reasons = $this->evaluateCandidate($candidate, $clock);

            if ($reasons === []) {
                $eligible[] = [
                    'routeId' => $routeId,
                    'provider' => $provider,
                    'model' => (string) ($candidate['model'] ?? ''),
                    'verifiedZeroCost' => true,
                    'privateSourceSafe' => true,
                    'remainingQuota' => (int) $candidate['remaining_quota'],
                ];
            } else {
                $rejected[] = [
                    'routeId' => $routeId,
                    'provider' => $provider,
                    'reasons' => $reasons,
                ];
            }
        }

        return [
            'eligibleCount' => count($eligible),
            'status' => $eligible === [] ? self::NO_FREE_ROUTE_AVAILABLE : 'ELIGIBLE_PRIVATE_ROUTES_AVAILABLE',
            'fallbackAllowed' => false,
            'eligibleRoutes' => $eligible,
            'rejectedRoutes' => $rejected,
        ];
    }

    /**
     * @param  array<string, mixed>  $candidate
     * @return list<string>
     */
    private function evaluateCandidate(array $candidate, DateTimeImmutable $clock): array
    {
        $reasons = [];

        if (($candidate['provider_healthy'] ?? false) !== true) {
            $reasons[] = 'PROVIDER_UNHEALTHY';
        }

        if (($candidate['account_zero_cost_verified'] ?? false) !== true) {
            $reasons[] = 'MISSING_ACCOUNT_ZERO_COST_PROOF';
        }

        if (($candidate['public_pricing_inferred_only'] ?? false) === true) {
            $reasons[] = 'PUBLIC_PRICING_INFERENCE_FORBIDDEN';
        }

        if (($candidate['no_training_terms_verified'] ?? false) !== true) {
            $reasons[] = 'MISSING_NO_TRAINING_TERMS_EVIDENCE';
        }

        if (($candidate['private_source_consent'] ?? false) !== true) {
            $reasons[] = 'MISSING_PRIVATE_SOURCE_CONSENT';
        }

        $promptPrice = $candidate['prompt_price_usd'] ?? null;
        $completionPrice = $candidate['completion_price_usd'] ?? null;
        if (! is_numeric($promptPrice) || ! is_numeric($completionPrice)) {
            $reasons[] = 'MISSING_NUMERIC_ZERO_PRICE';
        } elseif ((float) $promptPrice !== 0.0 || (float) $completionPrice !== 0.0) {
            $reasons[] = 'NON_ZERO_PRICE_DETECTED';
        }

        $quota = $candidate['remaining_quota'] ?? null;
        if (! is_int($quota) || $quota <= 0) {
            $reasons[] = 'INSUFFICIENT_QUOTA';
        }

        $expiresAtRaw = $candidate['evidence_expires_at'] ?? null;
        if (! is_string($expiresAtRaw) || trim($expiresAtRaw) === '') {
            $reasons[] = 'MISSING_EVIDENCE_EXPIRY';
        } else {
            try {
                $expiresAt = new DateTimeImmutable($expiresAtRaw);
                if ($expiresAt <= $clock) {
                    $reasons[] = 'EVIDENCE_EXPIRED';
                }
            } catch (\Throwable) {
                $reasons[] = 'INVALID_EVIDENCE_EXPIRY';
            }
        }

        return $reasons;
    }
}
