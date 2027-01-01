<?php

declare(strict_types=1);

namespace Tests\Feature\CodeBridge;

use App\Services\CodeBridge\HostedUsagePreview;
use App\Services\Licensing\CodeBridge\CodeBridgePlanCatalog;
use App\Services\Licensing\Kslp\KslpLicenseControlPlane;
use Tests\TestCase;

final class CodeBridgePlanCatalogTest extends TestCase
{
    public function test_catalog_exposes_faster_and_cheaper_plans_in_inr_and_usd(): void
    {
        $plans = CodeBridgePlanCatalog::all();
        $this->assertCount(4, $plans);

        $community = CodeBridgePlanCatalog::find('community');
        $pro = CodeBridgePlanCatalog::find('pro');
        $team = CodeBridgePlanCatalog::find('team');
        $business = CodeBridgePlanCatalog::find('business');

        $this->assertNotNull($community);
        $this->assertSame(0, $community['monthly_price_inr']);
        $this->assertSame(0.0, $community['monthly_price_usd']);
        $this->assertSame(10000, $community['monthly_calls']);
        $this->assertSame(1, $community['limits']['devices']);
        $this->assertSame(1, $community['limits']['projects']);
        $this->assertSame(1, $community['limits']['concurrent_jobs']);

        $this->assertNotNull($pro);
        $this->assertSame('Solo Pro', $pro['label']);
        $this->assertSame(149, $pro['monthly_price_inr']);
        $this->assertSame(1299, $pro['annual_price_inr']);
        $this->assertSame(3.99, $pro['monthly_price_usd']);
        $this->assertSame(35.0, $pro['annual_price_usd']);
        $this->assertSame(250000, $pro['monthly_calls']);

        $this->assertNotNull($team);
        $this->assertSame('HyperSpeed Team', $team['label']);
        $this->assertSame(399, $team['monthly_price_inr']);
        $this->assertSame(3990, $team['annual_price_inr']);
        $this->assertSame(6.99, $team['monthly_price_usd']);
        $this->assertSame(1000000, $team['monthly_calls']);
        $this->assertTrue($team['per_user']);

        $this->assertNotNull($business);
        $this->assertTrue($business['custom_pricing']);
        $this->assertNull($business['monthly_price_inr']);
        $this->assertNull($business['monthly_price_usd']);
    }

    public function test_bidirectional_kslp_plan_mapping_targets_valid_control_plane_plans(): void
    {
        $expected = [
            'community' => 'trial',
            'pro' => 'professional',
            'team' => 'business',
            'business' => 'enterprise',
        ];

        foreach ($expected as $commercial => $kslp) {
            $this->assertSame($kslp, CodeBridgePlanCatalog::kslpPlanFor($commercial));
            $this->assertSame($commercial, CodeBridgePlanCatalog::commercialPlanForKslp($kslp));
            $this->assertContains($kslp, KslpLicenseControlPlane::PLANS);
        }

        $this->assertNull(CodeBridgePlanCatalog::kslpPlanFor('unknown'));
        $this->assertNull(CodeBridgePlanCatalog::commercialPlanForKslp('custom_oem'));
        $this->assertNull(CodeBridgePlanCatalog::find('invalid'));
    }

    public function test_checkout_rails_stay_fail_closed_and_hosted_preview_matches_catalog(): void
    {
        $rails = CodeBridgePlanCatalog::checkoutRails();
        $this->assertFalse($rails['checkout_live']);
        $this->assertContains('upi', $rails['inr_rails']);
        $this->assertContains('card', $rails['inr_rails']);
        $this->assertContains('card', $rails['usd_rails']);
        $this->assertSame('/purchase', $rails['purchase_path']);

        $preview = app(HostedUsagePreview::class)->catalog();
        $this->assertSame(CodeBridgePlanCatalog::all(), $preview['plans']);
        $this->assertSame($rails, $preview['checkout_rails']);
        $this->assertFalse($preview['checkout_live']);
    }
}
