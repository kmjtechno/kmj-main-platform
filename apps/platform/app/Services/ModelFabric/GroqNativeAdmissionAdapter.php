<?php

declare(strict_types=1);

namespace App\Services\ModelFabric;

use DateTimeImmutable;

/**
 * Provider-specific native admission and dispatch verifier for Groq
 * alongside OpenRouter. Fail-closed on any missing evidence, non-zero
 * numeric pricing, stale consent, exhausted quota, or ticket replay.
 */
final class GroqNativeAdmissionAdapter
{
    public const PROVIDER_GROQ = 'groq';

    public const MAX_CONSENT_AGE_SECONDS = 900;

    /** @var array<string, true> */
    private array $consumedTicketHashes = [];

    /**
     * Evaluate whether a Groq native coding route ticket is admitted for dispatch.
     *
     * @param  array<string, mixed>  $ticket
     * @return array{
     *     admitted: bool,
     *     provider: string,
     *     routeId: string,
     *     reasonCode: string,
     *     fallbackAllowed: bool,
     *     audit: array<string, mixed>
     * }
     */
    public function verifyAndConsume(array $ticket, ?DateTimeImmutable $now = null): array
    {
        $clock = $now ?? new DateTimeImmutable('now');
        $provider = strtolower(trim((string) ($ticket['provider'] ?? '')));
        $routeId = trim((string) ($ticket['route_id'] ?? ''));

        if ($provider !== self::PROVIDER_GROQ) {
            return $this->deny($provider, $routeId, 'PROVIDER_PRESET_MISMATCH');
        }

        if ($routeId === '') {
            return $this->deny($provider, $routeId, 'MISSING_EXACT_ROUTE_ID');
        }

        $ticketId = trim((string) ($ticket['ticket_id'] ?? ''));
        if ($ticketId === '') {
            return $this->deny($provider, $routeId, 'MISSING_SINGLE_USE_TICKET_ID');
        }

        $ticketHash = hash('sha256', self::PROVIDER_GROQ.'|'.$routeId.'|'.$ticketId);
        if (isset($this->consumedTicketHashes[$ticketHash])) {
            return $this->deny($provider, $routeId, 'TICKET_REPLAY_DETECTED');
        }

        if (($ticket['allow_paid_fallback'] ?? false) === true || ($ticket['allow_local_fallback'] ?? false) === true) {
            return $this->deny($provider, $routeId, 'FALLBACK_POLICY_VIOLATION');
        }

        if (($ticket['source_replay'] ?? false) === true) {
            return $this->deny($provider, $routeId, 'SOURCE_REPLAY_FORBIDDEN');
        }

        $consentTimestamp = $ticket['consent_verified_at'] ?? null;
        if (! is_string($consentTimestamp) || trim($consentTimestamp) === '') {
            return $this->deny($provider, $routeId, 'MISSING_FRESH_CONSENT');
        }

        try {
            $consentAt = new DateTimeImmutable($consentTimestamp);
        } catch (\Throwable) {
            return $this->deny($provider, $routeId, 'INVALID_CONSENT_TIMESTAMP');
        }

        $consentAge = $clock->getTimestamp() - $consentAt->getTimestamp();
        if ($consentAge < 0 || $consentAge > self::MAX_CONSENT_AGE_SECONDS) {
            return $this->deny($provider, $routeId, 'STALE_OR_FUTURE_CONSENT');
        }

        $evidence = is_array($ticket['account_evidence'] ?? null) ? $ticket['account_evidence'] : [];
        if (($evidence['verified_zero_charge'] ?? false) !== true) {
            return $this->deny($provider, $routeId, 'UNVERIFIED_ACCOUNT_ZERO_CHARGE');
        }

        if (($evidence['no_training_terms_verified'] ?? false) !== true) {
            return $this->deny($provider, $routeId, 'MISSING_NO_TRAINING_EVIDENCE');
        }

        $promptPrice = $ticket['prompt_price_usd'] ?? null;
        $completionPrice = $ticket['completion_price_usd'] ?? null;
        if (! is_numeric($promptPrice) || ! is_numeric($completionPrice)) {
            return $this->deny($provider, $routeId, 'MISSING_NUMERIC_PRICING');
        }

        if ((float) $promptPrice !== 0.0 || (float) $completionPrice !== 0.0) {
            return $this->deny($provider, $routeId, 'NON_ZERO_PRICING_REJECTED');
        }

        $remainingQuota = $ticket['remaining_requests_quota'] ?? null;
        if (! is_int($remainingQuota) || $remainingQuota <= 0) {
            return $this->deny($provider, $routeId, 'QUOTA_EXHAUSTED_OR_UNAVAILABLE');
        }

        $this->consumedTicketHashes[$ticketHash] = true;

        return [
            'admitted' => true,
            'provider' => self::PROVIDER_GROQ,
            'routeId' => $routeId,
            'reasonCode' => 'ADMITTED_ZERO_COST_GROQ',
            'fallbackAllowed' => false,
            'audit' => [
                'ticketHash' => $ticketHash,
                'verifiedAt' => $clock->format(DATE_ATOM),
                'remainingQuota' => $remainingQuota,
                'costUsd' => 0.0,
            ],
        ];
    }

    /**
     * @return array{
     *     admitted: bool,
     *     provider: string,
     *     routeId: string,
     *     reasonCode: string,
     *     fallbackAllowed: bool,
     *     audit: array<string, mixed>
     * }
     */
    private function deny(string $provider, string $routeId, string $reasonCode): array
    {
        return [
            'admitted' => false,
            'provider' => $provider !== '' ? $provider : self::PROVIDER_GROQ,
            'routeId' => $routeId,
            'reasonCode' => $reasonCode,
            'fallbackAllowed' => false,
            'audit' => [
                'costUsd' => 0.0,
                'failClosed' => true,
            ],
        ];
    }
}
