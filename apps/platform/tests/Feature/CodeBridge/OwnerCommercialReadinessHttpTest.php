<?php

declare(strict_types=1);

namespace Tests\Feature\CodeBridge;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class OwnerCommercialReadinessHttpTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_and_non_owner_cannot_access_commercial_readiness_snapshot(): void
    {
        $this->get('/operator/codebridge/commercial-readiness')->assertRedirect('/login');

        $customer = User::factory()->create(['email_verified_at' => now(), 'is_platform_owner' => false]);
        $this->actingAs($customer)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get('/operator/codebridge/commercial-readiness')
            ->assertForbidden();
    }

    public function test_platform_owner_reads_fail_closed_commercial_readiness_snapshot(): void
    {
        $owner = User::factory()->create([
            'email_verified_at' => now(),
            'is_platform_owner' => true,
            'platform_owner_granted_at' => now(),
        ]);
        DB::table('passkeys')->insert([
            'user_id' => $owner->id,
            'name' => 'Owner readiness passkey',
            'credential_id' => 'owner-readiness-'.Str::uuid(),
            'credential' => '{}',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($owner)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->getJson('/operator/codebridge/commercial-readiness');

        $response->assertOk()
            ->assertJsonPath('schema', 'KMJ_CODEBRIDGE_COMMERCIAL_READINESS_SNAPSHOT_V1')
            ->assertJsonPath('catalog.plan_count', 4)
            ->assertJsonPath('catalog.aligned_with_pricing_doc', true)
            ->assertJsonPath('trial_policy.trial_days', 14)
            ->assertJsonPath('trial_policy.card_required', false)
            ->assertJsonPath('trial_policy.auto_convert', false)
            ->assertJsonPath('trial_policy.trial_live', false)
            ->assertJsonPath('flags.trial_live', false)
            ->assertJsonPath('flags.checkout_live', false)
            ->assertJsonPath('flags.meter_live', false)
            ->assertJsonPath('flags.self_hosted_unmetered', true)
            ->assertJsonPath('launch_gate.ready_for_live_revenue', false);

        $this->assertStringContainsString(
            'no-store',
            strtolower((string) $response->headers->get('Cache-Control')),
        );
    }

    public function test_owner_plan_page_includes_fail_closed_commercial_readiness_prop(): void
    {
        $owner = User::factory()->create([
            'email_verified_at' => now(),
            'is_platform_owner' => true,
            'platform_owner_granted_at' => now(),
        ]);
        DB::table('passkeys')->insert([
            'user_id' => $owner->id,
            'name' => 'Owner plan readiness passkey',
            'credential_id' => 'owner-plan-readiness-'.Str::uuid(),
            'credential' => '{}',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($owner)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get('/operator/codebridge/owner-plan');

        $response->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('operator-codebridge-owner')
                ->where('commercialReadiness.schema', 'KMJ_CODEBRIDGE_COMMERCIAL_READINESS_SNAPSHOT_V1')
                ->where('commercialReadiness.catalog.plan_count', 4)
                ->where('commercialReadiness.catalog.aligned_with_pricing_doc', true)
                ->where('commercialReadiness.trial_policy.trial_days', 14)
                ->where('commercialReadiness.trial_policy.card_required', false)
                ->where('commercialReadiness.flags.trial_live', false)
                ->where('commercialReadiness.flags.checkout_live', false)
                ->where('commercialReadiness.flags.meter_live', false)
                ->where('commercialReadiness.flags.self_hosted_unmetered', true)
                ->where('commercialReadiness.launch_gate.ready_for_live_revenue', false)
            );
    }
}
