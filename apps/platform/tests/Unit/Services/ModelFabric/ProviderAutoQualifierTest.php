<?php

declare(strict_types=1);

namespace Tests\Unit\Services\ModelFabric;

use App\Services\ModelFabric\ProviderAutoQualifier;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class ProviderAutoQualifierTest extends TestCase
{
    public function test_ranks_qualified_providers_by_quota_flags_renewal_and_revokes_expired(): void
    {
        $qualifier = new ProviderAutoQualifier();
        $now = new DateTimeImmutable('2026-12-20T07:30:00Z');

        $result = $qualifier->evaluate([
            [
                'provider' => 'groq',
                'owner_enabled' => true,
                'protected_account_evidence' => true,
                'no_training_verified' => true,
                'source_consent_granted' => true,
                'unit_price_usd' => 0.0,
                'remaining_quota' => 200,
                'capabilities' => ['coding', 'chat', 'coding'],
                'evidence_expires_at' => '2026-12-20T12:00:00Z',
            ],
            [
                'provider' => 'openrouter',
                'owner_enabled' => true,
                'protected_account_evidence' => true,
                'no_training_verified' => true,
                'source_consent_granted' => true,
                'unit_price_usd' => 0.0,
                'remaining_quota' => 50,
                'capabilities' => ['reasoning'],
                'evidence_expires_at' => '2026-12-20T08:00:00Z',
            ],
            [
                'provider' => 'stale-provider',
                'owner_enabled' => true,
                'protected_account_evidence' => true,
                'no_training_verified' => true,
                'source_consent_granted' => true,
                'unit_price_usd' => 0.0,
                'remaining_quota' => 10,
                'evidence_expires_at' => '2026-12-20T07:00:00Z',
            ],
        ], $now);

        $this->assertFalse($result['paidFallbackAllowed']);
        $this->assertCount(2, $result['qualified']);
        $this->assertSame('groq', $result['qualified'][0]['provider']);
        $this->assertSame(['coding', 'chat'], $result['qualified'][0]['capabilities']);
        $this->assertCount(1, $result['renewalDue']);
        $this->assertSame('openrouter', $result['renewalDue'][0]['provider']);
        $this->assertCount(1, $result['revoked']);
        $this->assertContains('EVIDENCE_EXPIRED_AUTO_REVOKED', $result['revoked'][0]['reasons']);
    }
}
