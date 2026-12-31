<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class OperatorKristiBridgeTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_and_non_owner_cannot_access_kristi_live_bridge(): void
    {
        $this->get('/operator/kristi/live/state')->assertRedirect('/login');

        $regular = User::factory()->create(['email_verified_at' => now()]);
        $this->actingAs($regular)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get('/operator/kristi/live/state')
            ->assertForbidden();
    }

    public function test_super_admin_bridge_fails_closed_when_unconfigured_or_non_loopback(): void
    {
        $owner = $this->platformOwner();

        Config::set('services.kristi_daemon.url', 'http://127.0.0.1:18744');
        Config::set('services.kristi_daemon.token', '');

        $this->actingAs($owner)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->getJson('/operator/kristi/live/state')
            ->assertStatus(503)
            ->assertJsonPath('configured', false)
            ->assertJsonPath('error', 'KRISTI_DAEMON_NOT_CONFIGURED');

        Config::set('services.kristi_daemon.url', 'https://evil.example.com');
        Config::set('services.kristi_daemon.token', 'owner-secret-token-123456');

        $this->actingAs($owner)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->getJson('/operator/kristi/live/state')
            ->assertStatus(503)
            ->assertJsonPath('error', 'KRISTI_DAEMON_HOST_NOT_LOOPBACK');
    }

    public function test_super_admin_can_proxy_live_state_chat_approvals_propose_and_full_actions_over_loopback(): void
    {
        $owner = $this->platformOwner();
        Config::set('services.kristi_daemon.url', 'http://127.0.0.1:18744');
        Config::set('services.kristi_daemon.token', 'owner-secret-token-123456');

        Http::fake([
            'http://127.0.0.1:18744/api/state' => Http::response([
                'version' => 'v5.7.0',
                'aiReady' => true,
                'approvals' => [],
            ], 200),
            'http://127.0.0.1:18744/api/chat' => Http::response([
                'mode' => 'instant',
                'route' => 'kristi_modelfabric_health',
                'reply' => 'ModelFabric v3 healthy hai — 112 ready models.',
            ], 200),
            'http://127.0.0.1:18744/api/approve' => Http::response([
                'ok' => true,
                'message' => 'Approved via Super Admin.',
            ], 200),
            'http://127.0.0.1:18744/api/reject' => Http::response([
                'ok' => true,
                'message' => 'Rejected apr-2',
            ], 200),
            'http://127.0.0.1:18744/api/propose' => Http::response([
                'ok' => true,
                'proposal' => ['id' => 'apr-99', 'status' => 'pending'],
            ], 200),
            'http://127.0.0.1:18744/api/supreme/cycle' => Http::response([
                'ok' => true,
                'status' => 'CYCLE_COMPLETE',
            ], 200),
            'http://127.0.0.1:18744/api/dev/plan' => Http::response([
                'ok' => true,
                'repo' => 'kmj-main-platform',
            ], 200),
        ]);

        $this->actingAs($owner)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->getJson('/operator/kristi/live/state')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('version', 'v5.7.0');

        $this->actingAs($owner)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->postJson('/operator/kristi/live/chat', ['text' => 'modelfabric status'])
            ->assertOk()
            ->assertJsonPath('route', 'kristi_modelfabric_health');

        $this->actingAs($owner)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->postJson('/operator/kristi/live/approve', [
                'id' => 'apr-1',
                'decision' => 'approve',
                'token' => 'hmac-sig-1',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->actingAs($owner)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->postJson('/operator/kristi/live/approve', [
                'id' => 'apr-2',
                'decision' => 'reject',
            ])
            ->assertOk()
            ->assertJsonPath('message', 'Rejected apr-2');

        $this->actingAs($owner)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->postJson('/operator/kristi/live/propose', [
                'tier' => 'C',
                'action' => 'dev.orchestrate',
                'target' => 'kmj-main-platform',
                'diffSummary' => 'Orchestrate full-stack patch',
            ])
            ->assertOk()
            ->assertJsonPath('proposal.id', 'apr-99');

        $this->actingAs($owner)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->postJson('/operator/kristi/live/action', [
                'action' => 'supreme.cycle',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'CYCLE_COMPLETE');

        $this->actingAs($owner)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->postJson('/operator/kristi/live/action', [
                'action' => 'dev.plan',
                'payload' => ['repo' => 'kmj-main-platform', 'goal' => 'Audit routes'],
            ])
            ->assertOk()
            ->assertJsonPath('repo', 'kmj-main-platform');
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
            'name' => 'Kristi bridge owner passkey',
            'credential_id' => 'kristi-bridge-owner-credential',
            'credential' => '{}',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user;
    }
}
