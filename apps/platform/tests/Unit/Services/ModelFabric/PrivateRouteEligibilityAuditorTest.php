<?php

declare(strict_types=1);

namespace Tests\Unit\Services\ModelFabric;

use App\Services\ModelFabric\PrivateRouteEligibilityAuditor;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class PrivateRouteEligibilityAuditorTest extends TestCase
{
    public function test_identifies_eligible_private_zero_cost_route_and_rejects_unverified_routes(): void
    {
        $auditor = new PrivateRouteEligibilityAuditor();
        $now = new DateTimeImmutable('2026-12-20T07:30:00Z');

        $report = $auditor->audit([
            [
                'route_id' => 'groq-free-private-1',
                'provider' => 'groq',
                'model' => 'llama-3.3-70b-versatile',
                'provider_healthy' => true,
                'account_zero_cost_verified' => true,
                'public_pricing_inferred_only' => false,
                'no_training_terms_verified' => true,
                'private_source_consent' => true,
                'prompt_price_usd' => 0.0,
                'completion_price_usd' => 0.0,
                'remaining_quota' => 40,
                'evidence_expires_at' => '2026-12-20T10:00:00Z',
            ],
            [
                'route_id' => 'openrouter-public-inferred',
                'provider' => 'openrouter',
                'model' => 'qwen-2.5-coder:free',
                'provider_healthy' => true,
                'account_zero_cost_verified' => false,
                'public_pricing_inferred_only' => true,
                'no_training_terms_verified' => false,
                'private_source_consent' => true,
                'prompt_price_usd' => 0.0,
                'completion_price_usd' => 0.0,
                'remaining_quota' => 10,
                'evidence_expires_at' => '2026-12-20T06:00:00Z',
            ],
        ], $now);

        $this->assertSame(1, $report['eligibleCount']);
        $this->assertSame('ELIGIBLE_PRIVATE_ROUTES_AVAILABLE', $report['status']);
        $this->assertFalse($report['fallbackAllowed']);
        $this->assertSame('groq-free-private-1', $report['eligibleRoutes'][0]['routeId']);
        $this->assertContains('MISSING_ACCOUNT_ZERO_COST_PROOF', $report['rejectedRoutes'][0]['reasons']);
        $this->assertContains('PUBLIC_PRICING_INFERENCE_FORBIDDEN', $report['rejectedRoutes'][0]['reasons']);
        $this->assertContains('MISSING_NO_TRAINING_TERMS_EVIDENCE', $report['rejectedRoutes'][0]['reasons']);
        $this->assertContains('EVIDENCE_EXPIRED', $report['rejectedRoutes'][0]['reasons']);
    }

    public function test_returns_no_free_route_available_when_zero_routes_qualify(): void
    {
        $auditor = new PrivateRouteEligibilityAuditor();
        $now = new DateTimeImmutable('2026-12-20T07:30:00Z');

        $report = $auditor->audit([
            [
                'route_id' => 'paid-route-1',
                'provider' => 'openai',
                'provider_healthy' => true,
                'account_zero_cost_verified' => false,
                'no_training_terms_verified' => true,
                'private_source_consent' => true,
                'prompt_price_usd' => 0.005,
                'completion_price_usd' => 0.015,
                'remaining_quota' => 100,
                'evidence_expires_at' => '2026-12-20T12:00:00Z',
            ],
        ], $now);

        $this->assertSame(0, $report['eligibleCount']);
        $this->assertSame(PrivateRouteEligibilityAuditor::NO_FREE_ROUTE_AVAILABLE, $report['status']);
        $this->assertFalse($report['fallbackAllowed']);
    }
}
