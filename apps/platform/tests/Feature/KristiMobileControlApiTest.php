<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class KristiMobileControlApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_regular_user_receives_forbidden_on_kristi_mobile_endpoints(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->getJson('/api/v1/owner/kristi/bootstrap')
            ->assertForbidden();

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->postJson('/api/v1/owner/kristi/evaluate', [
                'capability_id' => 'revenue.read_summary',
                'free_ai_route_verified' => true,
            ])
            ->assertForbidden();
    }

    public function test_passkey_owner_can_bootstrap_mobile_control_catalog(): void
    {
        $owner = $this->platformOwner();

        $response = $this->actingAs($owner)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->getJson('/api/v1/owner/kristi/bootstrap');

        $response
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('schema', 'kmj.kristi.mobile.v1')
            ->assertJsonPath('owner.passkey_enrolled', true)
            ->assertJsonPath('policy.paid_fallback', false)
            ->assertJsonPath('policy.no_free_route_status', 'NO_FREE_ROUTE_AVAILABLE')
            ->assertJsonPath('pwa.manifest', '/manifest.webmanifest');
    }

    public function test_owner_evaluate_enforces_tier_a_tier_c_passkey_and_tier_d_blocks(): void
    {
        $owner = $this->platformOwner();
        $sha = str_repeat('e', 40);

        $this->actingAs($owner)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->postJson('/api/v1/owner/kristi/evaluate', [
                'capability_id' => 'revenue.read_summary',
                'free_ai_route_verified' => true,
            ])
            ->assertOk()
            ->assertJsonPath('decision.allowed', true)
            ->assertJsonPath('decision.action', 'execute_autonomous');

        $this->actingAs($owner)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->postJson('/api/v1/owner/kristi/evaluate', [
                'capability_id' => 'revenue.read_summary',
                'free_ai_route_verified' => false,
            ])
            ->assertOk()
            ->assertJsonPath('decision.allowed', false)
            ->assertJsonPath('decision.reason', 'NO_FREE_ROUTE_AVAILABLE');

        $this->actingAs($owner)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->postJson('/api/v1/owner/kristi/evaluate', [
                'capability_id' => 'release.activate_production',
                'free_ai_route_verified' => true,
                'target_sha' => $sha,
            ])
            ->assertOk()
            ->assertJsonPath('decision.allowed', false)
            ->assertJsonPath('decision.action', 'require_mobile_passkey_approval');

        $this->actingAs($owner)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->postJson('/api/v1/owner/kristi/evaluate', [
                'capability_id' => 'release.activate_production',
                'free_ai_route_verified' => true,
                'target_sha' => $sha,
                'approval_token' => [
                    'passkey_verified' => true,
                    'capability_id' => 'release.activate_production',
                    'target_sha' => $sha,
                    'expires_at_unix' => time() + 300,
                ],
            ])
            ->assertOk()
            ->assertJsonPath('decision.allowed', true)
            ->assertJsonPath('decision.action', 'execute_approved');

        $this->actingAs($owner)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->postJson('/api/v1/owner/kristi/evaluate', [
                'capability_id' => 'infra.destructive_reset',
                'free_ai_route_verified' => true,
            ])
            ->assertOk()
            ->assertJsonPath('decision.allowed', false)
            ->assertJsonPath('decision.action', 'diagnose_and_stage_only');
    }

    private function platformOwner(): User
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
            'is_platform_owner' => true,
            'platform_owner_granted_at' => now(),
        ]);

        DB::table('passkeys')->insert([
            'user_id' => $user->id,
            'name' => 'Kristi mobile owner passkey',
            'credential_id' => 'kristi-mobile-owner-credential',
            'credential' => '{}',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user;
    }
}
