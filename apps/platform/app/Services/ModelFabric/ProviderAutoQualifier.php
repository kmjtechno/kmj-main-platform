<?php

declare(strict_types=1);

namespace App\Services\ModelFabric;

use DateTimeImmutable;

/**
 * Owner-controlled automatic provider qualification, evidence expiry/renewal,
 * capability classification, quota-aware routing, and auto-revocation.
 * Never infers account proof from public pricing and never permits paid fallback.
 */
final class ProviderAutoQualifier
{
    public const STATUS_QUALIFIED = 'qualified';

    public const STATUS_RENEWAL_DUE = 'renewal_due';

    public const STATUS_REVOKED = 'revoked';

    public const RENEWAL_WINDOW_SECONDS = 3600;

    /**
     * Evaluate provider records for qualification, renewal alerts, or auto-revocation.
     *
     * @param  list<array<string, mixed>>  $providers
     * @return array{
     *     qualified: list<array<string, mixed>>,
     *     renewalDue: list<array<string, mixed>>,
     *     revoked: list<array{provider: string, reasons: list<string>}>,
     *     paidFallbackAllowed: bool
     * }
     */
    public function evaluate(array $providers, ?DateTimeImmutable $now = null): array
    {
        $clock = $now ?? new DateTimeImmutable('now');
        $qualified = [];
        $renewalDue = [];
        $revoked = [];

        foreach ($providers as $provider) {
            $name = strtolower(trim((string) ($provider['provider'] ?? 'unknown')));
            $reasons = [];

            if (($provider['owner_enabled'] ?? false) !== true) {
                $reasons[] = 'OWNER_DISABLED';
            }

            if (($provider['protected_account_evidence'] ?? false) !== true) {
                $reasons[] = 'MISSING_PROTECTED_ACCOUNT_EVIDENCE';
            }

            if (($provider['no_training_verified'] ?? false) !== true) {
                $reasons[] = 'NO_TRAINING_UNVERIFIED';
            }

            if (($provider['source_consent_granted'] ?? false) !== true) {
                $reasons[] = 'MISSING_SOURCE_CONSENT';
            }

            $price = $provider['unit_price_usd'] ?? null;
            if (! is_numeric($price) || (float) $price !== 0.0) {
                $reasons[] = 'NON_ZERO_UNIT_PRICE';
            }

            $quota = $provider['remaining_quota'] ?? null;
            if (! is_int($quota) || $quota <= 0) {
                $reasons[] = 'QUOTA_EXHAUSTED';
            }

            $expiresAt = $this->parseDate($provider['evidence_expires_at'] ?? null);
            if ($expiresAt === null) {
                $reasons[] = 'INVALID_OR_MISSING_EXPIRY';
            } elseif ($expiresAt <= $clock) {
                $reasons[] = 'EVIDENCE_EXPIRED_AUTO_REVOKED';
            }

            if ($reasons !== []) {
                $revoked[] = [
                    'provider' => $name,
                    'reasons' => $reasons,
                ];

                continue;
            }

            $secondsRemaining = $expiresAt->getTimestamp() - $clock->getTimestamp();
            $status = $secondsRemaining <= self::RENEWAL_WINDOW_SECONDS
                ? self::STATUS_RENEWAL_DUE
                : self::STATUS_QUALIFIED;

            $record = [
                'provider' => $name,
                'status' => $status,
                'capabilities' => $this->normalizeCapabilities($provider['capabilities'] ?? []),
                'remainingQuota' => (int) $quota,
                'secondsUntilExpiry' => $secondsRemaining,
            ];

            if ($status === self::STATUS_RENEWAL_DUE) {
                $renewalDue[] = $record;
            }

            $qualified[] = $record;
        }

        usort($qualified, static fn (array $a, array $b): int => $b['remainingQuota'] <=> $a['remainingQuota']);

        return [
            'qualified' => $qualified,
            'renewalDue' => $renewalDue,
            'revoked' => $revoked,
            'paidFallbackAllowed' => false,
        ];
    }

    private function parseDate(mixed $value): ?DateTimeImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return new DateTimeImmutable($value);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @return list<string>
     */
    private function normalizeCapabilities(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $normalized = [];
        foreach ($raw as $item) {
            if (is_string($item) && trim($item) !== '') {
                $normalized[] = strtolower(trim($item));
            }
        }

        return array_values(array_unique($normalized));
    }
}
