<?php

declare(strict_types=1);

namespace Tests\Feature\CodeBridge;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class CodeBridgeCommercialLaunchGuardrailsTest extends TestCase
{
    use RefreshDatabase;

    public function test_commercial_readiness_endpoint_enforces_passkey_and_recent_password_confirmation(): void
    {
        $ownerWithoutPasskey = User::factory()->create([
            'email_verified_at' => now(),
            'is_platform_owner' => true,
            'platform_owner_granted_at' => now(),
        ]);

        $this->actingAs($ownerWithoutPasskey)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->getJson('/operator/codebridge/commercial-readiness')
            ->assertForbidden();

        DB::table('passkeys')->insert([
            'user_id' => $ownerWithoutPasskey->id,
            'name' => 'Owner guardrail passkey',
            'credential_id' => 'owner-guardrail-'.Str::uuid(),
            'credential' => '{}',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Clear prior test session confirmation so password.confirm middleware blocks access.
        $this->flushSession();

        $this->actingAs($ownerWithoutPasskey)
            ->get('/operator/codebridge/commercial-readiness')
            ->assertRedirect();
    }

    public function test_commercial_readiness_endpoint_matches_latest_pricing_doc_and_keeps_live_billing_locked(): void
    {
        $owner = User::factory()->create([
            'email_verified_at' => now(),
            'is_platform_owner' => true,
            'platform_owner_granted_at' => now(),
        ]);
        DB::table('passkeys')->insert([
            'user_id' => $owner->id,
            'name' => 'Owner commercial passkey',
            'credential_id' => 'owner-commercial-'.Str::uuid(),
            'credential' => '{}',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($owner)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->getJson('/operator/codebridge/commercial-readiness');

        $response->assertOk();

        /** @var array<string, mixed> $payload */
        $payload = $response->json();

        $this->assertSame('KMJ_CODEBRIDGE_COMMERCIAL_READINESS_SNAPSHOT_V1', $payload['schema']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}$/', (string) $payload['utc_window']['period']);
        $this->assertGreaterThan($payload['utc_window']['start_at'], $payload['utc_window']['reset_at']);

        // Latest docs/PRICING.md catalog invariants
        $this->assertSame(4, $payload['catalog']['plan_count']);
        $this->assertTrue($payload['catalog']['aligned_with_pricing_doc']);

        $plansById = [];
        foreach ($payload['catalog']['plans'] as $plan) {
            $plansById[$plan['id']] = $plan;
        }

        $this->assertSame(10000, $plansById['community']['monthly_calls']);
        $this->assertSame(0, $plansById['community']['monthly_price_inr']);
        $this->assertEquals(0, $plansById['community']['monthly_price_usd']);

        $this->assertSame(250000, $plansById['pro']['monthly_calls']);
        $this->assertSame(149, $plansById['pro']['monthly_price_inr']);
        $this->assertSame(1299, $plansById['pro']['annual_price_inr']);
        $this->assertEquals(3.99, $plansById['pro']['monthly_price_usd']);
        $this->assertEquals(35, $plansById['pro']['annual_price_usd']);

        $this->assertSame(1000000, $plansById['team']['monthly_calls']);
        $this->assertSame(399, $plansById['team']['monthly_price_inr']);
        $this->assertEquals(6.99, $plansById['team']['monthly_price_usd']);

        $this->assertTrue($plansById['business']['custom_pricing']);
        $this->assertNull($plansById['business']['monthly_calls']);

        // 14-day card-free Pro trial invariants
        $this->assertSame(14, $payload['trial_policy']['trial_days']);
        $this->assertSame('pro', $payload['trial_policy']['trial_plan_id']);
        $this->assertSame('community', $payload['trial_policy']['fallback_plan_id']);
        $this->assertFalse($payload['trial_policy']['card_required']);
        $this->assertFalse($payload['trial_policy']['auto_convert']);
        $this->assertTrue($payload['trial_policy']['non_destructive_expiry']);
        $this->assertFalse($payload['trial_policy']['trial_live']);

        // Strictly fail-closed launch gate & feature flags
        $this->assertFalse($payload['launch_gate']['ready_for_live_revenue']);
        $this->assertFalse($payload['launch_gate']['can_activate_trial']);
        $this->assertFalse($payload['launch_gate']['can_activate_checkout']);
        $this->assertFalse($payload['flags']['trial_live']);
        $this->assertFalse($payload['flags']['checkout_live']);
        $this->assertFalse($payload['flags']['meter_live']);
        $this->assertTrue($payload['flags']['self_hosted_unmetered']);
    }

    public function test_owner_readiness_ui_panel_source_stays_fail_closed_and_wired(): void
    {
        $ownerPage = file_get_contents(resource_path('js/pages/operator-codebridge-owner.tsx'));
        $panel = file_get_contents(resource_path('js/components/codebridge/commercial-readiness-panel.tsx'));

        $this->assertIsString($ownerPage);
        $this->assertIsString($panel);

        $this->assertStringContainsString("import CommercialReadinessPanel from '@/components/codebridge/commercial-readiness-panel';", $ownerPage);
        $this->assertStringContainsString('<CommercialReadinessPanel />', $ownerPage);

        $this->assertStringContainsString("'/operator/codebridge/commercial-readiness'", $panel);
        $this->assertStringContainsString("credentials: 'same-origin'", $panel);
        $this->assertStringContainsString('Live revenue locked', $panel);
        $this->assertStringContainsString('14-Day Card-Free Pro Trial Policy', $panel);
        $this->assertStringContainsString('trial_live', $panel);
        $this->assertStringContainsString('checkout_live', $panel);
        $this->assertStringContainsString('meter_live', $panel);
    }
}
