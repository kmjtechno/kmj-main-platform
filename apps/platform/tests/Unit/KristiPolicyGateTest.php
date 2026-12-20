<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Kristi\KristiCapabilityRegistry;
use App\Services\Kristi\KristiPolicyGate;
use App\Services\Kristi\KristiRiskTier;
use Tests\TestCase;

final class KristiPolicyGateTest extends TestCase
{
    public function test_denies_non_owner_and_unknown_capabilities(): void
    {
        $gate = new KristiPolicyGate(new KristiCapabilityRegistry());

        $customer = $gate->evaluate('revenue.read_summary', isOwner: false, freeAiRouteVerified: true);
        $this->assertFalse($customer->allowed);
        $this->assertSame('owner_only_denied', $customer->reason);

        $unknown = $gate->evaluate('shell.arbitrary_exec', isOwner: true, freeAiRouteVerified: true);
        $this->assertFalse($unknown->allowed);
        $this->assertSame('unknown_capability_denied', $unknown->reason);
    }

    public function test_fails_closed_when_free_ai_route_is_unavailable(): void
    {
        $gate = new KristiPolicyGate(new KristiCapabilityRegistry());

        $decision = $gate->evaluate('revenue.read_summary', isOwner: true, freeAiRouteVerified: false);
        $this->assertFalse($decision->allowed);
        $this->assertSame('NO_FREE_ROUTE_AVAILABLE', $decision->reason);
    }

    public function test_allows_tier_a_and_tier_b_autonomously_for_owner(): void
    {
        $gate = new KristiPolicyGate(new KristiCapabilityRegistry());
        $sha = str_repeat('a', 40);

        $tierA = $gate->evaluate('fleet.read_queue', isOwner: true, freeAiRouteVerified: true);
        $this->assertTrue($tierA->allowed);
        $this->assertSame('execute_autonomous', $tierA->action);
        $this->assertSame(KristiRiskTier::TierA, $tierA->tier);

        $tierB = $gate->evaluate('release.stage_prepare', isOwner: true, freeAiRouteVerified: true, targetSha: $sha);
        $this->assertTrue($tierB->allowed);
        $this->assertSame('execute_autonomous', $tierB->action);
        $this->assertSame(KristiRiskTier::TierB, $tierB->tier);
    }

    public function test_tier_c_requires_valid_non_expired_sha_bound_passkey_approval(): void
    {
        $gate = new KristiPolicyGate(new KristiCapabilityRegistry());
        $sha = str_repeat('b', 40);
        $now = 1_800_000_000;

        $withoutToken = $gate->evaluate(
            'release.activate_production',
            isOwner: true,
            freeAiRouteVerified: true,
            targetSha: $sha,
            nowUnix: $now,
        );
        $this->assertFalse($withoutToken->allowed);
        $this->assertSame('require_mobile_passkey_approval', $withoutToken->action);
        $this->assertTrue($withoutToken->requiresPasskeyApproval);

        $expired = $gate->evaluate(
            'release.activate_production',
            isOwner: true,
            freeAiRouteVerified: true,
            targetSha: $sha,
            approvalToken: [
                'passkey_verified' => true,
                'capability_id' => 'release.activate_production',
                'target_sha' => $sha,
                'expires_at_unix' => $now - 1,
            ],
            nowUnix: $now,
        );
        $this->assertFalse($expired->allowed);

        $wrongSha = $gate->evaluate(
            'release.activate_production',
            isOwner: true,
            freeAiRouteVerified: true,
            targetSha: $sha,
            approvalToken: [
                'passkey_verified' => true,
                'capability_id' => 'release.activate_production',
                'target_sha' => str_repeat('c', 40),
                'expires_at_unix' => $now + 300,
            ],
            nowUnix: $now,
        );
        $this->assertFalse($wrongSha->allowed);

        $valid = $gate->evaluate(
            'release.activate_production',
            isOwner: true,
            freeAiRouteVerified: true,
            targetSha: $sha,
            approvalToken: [
                'passkey_verified' => true,
                'capability_id' => 'release.activate_production',
                'target_sha' => $sha,
                'expires_at_unix' => $now + 300,
            ],
            nowUnix: $now,
        );
        $this->assertTrue($valid->allowed);
        $this->assertSame('execute_approved', $valid->action);
    }

    public function test_tier_d_never_executes_even_with_passkey_approval(): void
    {
        $gate = new KristiPolicyGate(new KristiCapabilityRegistry());
        $now = 1_800_000_000;

        $decision = $gate->evaluate(
            'infra.destructive_reset',
            isOwner: true,
            freeAiRouteVerified: true,
            approvalToken: [
                'passkey_verified' => true,
                'capability_id' => 'infra.destructive_reset',
                'expires_at_unix' => $now + 300,
            ],
            nowUnix: $now,
        );

        $this->assertFalse($decision->allowed);
        $this->assertSame('diagnose_and_stage_only', $decision->action);
        $this->assertSame(KristiRiskTier::TierD, $decision->tier);
    }
}
