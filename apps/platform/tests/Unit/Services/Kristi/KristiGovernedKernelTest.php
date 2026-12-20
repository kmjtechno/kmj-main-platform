<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Kristi;

use App\Services\Kristi\KristiGovernedKernel;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class KristiGovernedKernelTest extends TestCase
{
    public function test_enforces_tier_a_b_c_d_gates_and_single_use_approval_ledger(): void
    {
        $kernel = new KristiGovernedKernel();
        $now = new DateTimeImmutable('2026-12-20T07:30:00Z');

        $kernel->registerCapability('fleet.read', 'fleet_overview', KristiGovernedKernel::TIER_A, 'Read fleet status');
        $kernel->registerCapability('pr.merge', 'github_merge', KristiGovernedKernel::TIER_B, 'Merge verified PR');
        $kernel->registerCapability('prod.activate', 'release_activate', KristiGovernedKernel::TIER_C, 'Activate prod');
        $kernel->registerCapability('db.drop', 'sql_drop', KristiGovernedKernel::TIER_D, 'Destructive DB drop');

        $this->assertTrue($kernel->authorize('fleet.read', null, false, $now)['allowed']);

        $tierBBlocked = $kernel->authorize('pr.merge', null, false, $now);
        $this->assertFalse($tierBBlocked['allowed']);
        $this->assertSame('TIER_B_GUARD_VERIFICATION_REQUIRED', $tierBBlocked['reasonCode']);
        $this->assertTrue($kernel->authorize('pr.merge', null, true, $now)['allowed']);

        $tierCNoToken = $kernel->authorize('prod.activate', null, true, $now);
        $this->assertFalse($tierCNoToken['allowed']);
        $this->assertSame('OWNER_APPROVAL_TOKEN_REQUIRED', $tierCNoToken['reasonCode']);

        $kernel->issueApprovalToken('tok-001', 'prod.activate', 'owner-passkey', new DateTimeImmutable('2026-12-20T08:00:00Z'));
        $tierCApproved = $kernel->authorize('prod.activate', 'tok-001', true, $now);
        $this->assertTrue($tierCApproved['allowed']);

        $tierCReplay = $kernel->authorize('prod.activate', 'tok-001', true, $now);
        $this->assertFalse($tierCReplay['allowed']);
        $this->assertSame('APPROVAL_TOKEN_ALREADY_CONSUMED', $tierCReplay['reasonCode']);

        $tierD = $kernel->authorize('db.drop', 'tok-001', true, $now);
        $this->assertFalse($tierD['allowed']);
        $this->assertSame('diagnose_only', $tierD['mode']);

        $this->assertCount(7, $kernel->auditEntries());
    }

    public function test_model_fabric_router_fails_closed_without_paid_fallback(): void
    {
        $kernel = new KristiGovernedKernel();

        $none = $kernel->selectVerifiedZeroRoute([
            ['route_id' => 'paid-1', 'verified_zero_cost' => false, 'healthy' => true, 'remaining_quota' => 50],
            ['route_id' => 'free-exhausted', 'verified_zero_cost' => true, 'healthy' => true, 'remaining_quota' => 0],
        ]);
        $this->assertFalse($none['selected']);
        $this->assertSame(KristiGovernedKernel::NO_FREE_ROUTE_AVAILABLE, $none['reasonCode']);
        $this->assertFalse($none['paidFallbackAllowed']);

        $ok = $kernel->selectVerifiedZeroRoute([
            ['route_id' => 'groq-zero-1', 'verified_zero_cost' => true, 'healthy' => true, 'remaining_quota' => 12],
        ]);
        $this->assertTrue($ok['selected']);
        $this->assertSame('groq-zero-1', $ok['routeId']);
        $this->assertFalse($ok['paidFallbackAllowed']);
    }
}
