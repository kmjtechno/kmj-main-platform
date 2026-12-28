<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class KristiAdminControlCenterTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_from_operator_kristi(): void
    {
        $this->get('/operator/kristi')
            ->assertRedirect('/login');
    }

    public function test_regular_user_receives_forbidden_on_operator_kristi(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get('/operator/kristi')
            ->assertForbidden();
    }

    public function test_owner_without_password_confirmation_is_redirected_from_operator_kristi(): void
    {
        $owner = $this->platformOwner();

        $this->actingAs($owner)
            ->get('/operator/kristi')
            ->assertRedirect();
    }

    public function test_passkey_owner_can_view_kristi_control_center_with_seven_tier_pool(): void
    {
        $owner = $this->platformOwner();

        $response = $this->actingAs($owner)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get('/operator/kristi');

        $response
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertInertia(fn (Assert $page) => $page
                ->component('operator-kristi')
                ->where('owner.id', $owner->id)
                ->where('owner.passkeyEnrolled', true)
                ->where('policy.paidFallback', false)
                ->where('policy.noFreeRouteStatus', 'NO_FREE_ROUTE_AVAILABLE')
                ->has('capabilities', 8)
                ->has('freeLlmPool', 7)
                ->where('freeLlmPool.0.id', 'modelfabric')
                ->where('freeLlmPool.1.id', 'groq')
                ->where('freeLlmPool.2.id', 'cloudflare')
                ->where('freeLlmPool.3.id', 'openrouter')
                ->where('freeLlmPool.4.id', 'gemini')
                ->where('freeLlmPool.5.id', 'nvidia')
                ->where('freeLlmPool.6.id', 'ollama')
                ->where('freeLlmPool.3.sensitiveAllowed', false)
                ->where('freeLlmPool.4.sensitiveAllowed', false)
                ->where('freeLlmPool.5.sensitiveAllowed', false)
                ->where('supremeOrchestrator.version', 'v4.5')
                ->where('supremeOrchestrator.mode', 'HUMAN_ON_THE_LOOP_L3_L4')
                ->where('supremeOrchestrator.cycleIntervalMinutes', 5)
                ->where('supremeOrchestrator.hourlyAutoRetryCap', 3)
                ->has('supremeOrchestrator.tiers', 4)
                ->has('supremeOrchestrator.ecosystemProducts', 8),
            );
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
            'name' => 'Kristi admin owner passkey',
            'credential_id' => 'kristi-admin-owner-credential',
            'credential' => '{}',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user;
    }
}
