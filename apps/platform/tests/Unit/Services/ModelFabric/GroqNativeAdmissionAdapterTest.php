<?php

declare(strict_types=1);

namespace Tests\Unit\Services\ModelFabric;

use App\Services\ModelFabric\GroqNativeAdmissionAdapter;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class GroqNativeAdmissionAdapterTest extends TestCase
{
    public function test_admits_verified_zero_cost_groq_ticket_once_and_blocks_replay(): void
    {
        $adapter = new GroqNativeAdmissionAdapter();
        $now = new DateTimeImmutable('2026-12-20T07:30:00Z');
        $ticket = $this->validTicket();

        $first = $adapter->verifyAndConsume($ticket, $now);
        $this->assertTrue($first['admitted']);
        $this->assertSame('ADMITTED_ZERO_COST_GROQ', $first['reasonCode']);
        $this->assertFalse($first['fallbackAllowed']);

        $replay = $adapter->verifyAndConsume($ticket, $now);
        $this->assertFalse($replay['admitted']);
        $this->assertSame('TICKET_REPLAY_DETECTED', $replay['reasonCode']);
    }

    public function test_rejects_non_zero_pricing_and_paid_or_local_fallback(): void
    {
        $adapter = new GroqNativeAdmissionAdapter();
        $now = new DateTimeImmutable('2026-12-20T07:30:00Z');

        $paid = $this->validTicket();
        $paid['prompt_price_usd'] = 0.0001;
        $paidResult = $adapter->verifyAndConsume($paid, $now);
        $this->assertFalse($paidResult['admitted']);
        $this->assertSame('NON_ZERO_PRICING_REJECTED', $paidResult['reasonCode']);

        $fallback = $this->validTicket();
        $fallback['ticket_id'] = 'groq-ticket-002';
        $fallback['allow_paid_fallback'] = true;
        $fallbackResult = $adapter->verifyAndConsume($fallback, $now);
        $this->assertFalse($fallbackResult['admitted']);
        $this->assertSame('FALLBACK_POLICY_VIOLATION', $fallbackResult['reasonCode']);
    }

    public function test_fails_closed_on_missing_evidence_stale_consent_or_zero_quota(): void
    {
        $adapter = new GroqNativeAdmissionAdapter();
        $now = new DateTimeImmutable('2026-12-20T07:30:00Z');

        $stale = $this->validTicket();
        $stale['ticket_id'] = 'groq-ticket-003';
        $stale['consent_verified_at'] = '2026-12-20T07:00:00Z';
        $this->assertSame('STALE_OR_FUTURE_CONSENT', $adapter->verifyAndConsume($stale, $now)['reasonCode']);

        $noEvidence = $this->validTicket();
        $noEvidence['ticket_id'] = 'groq-ticket-004';
        $noEvidence['account_evidence']['verified_zero_charge'] = false;
        $this->assertSame('UNVERIFIED_ACCOUNT_ZERO_CHARGE', $adapter->verifyAndConsume($noEvidence, $now)['reasonCode']);

        $noQuota = $this->validTicket();
        $noQuota['ticket_id'] = 'groq-ticket-005';
        $noQuota['remaining_requests_quota'] = 0;
        $this->assertSame('QUOTA_EXHAUSTED_OR_UNAVAILABLE', $adapter->verifyAndConsume($noQuota, $now)['reasonCode']);
    }

    /**
     * @return array<string, mixed>
     */
    private function validTicket(): array
    {
        return [
            'provider' => 'groq',
            'route_id' => 'groq:llama-3.3-70b-versatile:free-tier',
            'ticket_id' => 'groq-ticket-001',
            'consent_verified_at' => '2026-12-20T07:25:00Z',
            'allow_paid_fallback' => false,
            'allow_local_fallback' => false,
            'source_replay' => false,
            'prompt_price_usd' => 0,
            'completion_price_usd' => 0,
            'remaining_requests_quota' => 25,
            'account_evidence' => [
                'verified_zero_charge' => true,
                'no_training_terms_verified' => true,
            ],
        ];
    }
}
