<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Operations\OwnerSystemHealthSnapshot;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OwnerSuperAdminUpgradeTest extends TestCase
{
    use RefreshDatabase;

    public function test_operator_dashboard_receives_live_seven_row_system_health_snapshot(): void
    {
        $owner = User::factory()->platformOwner()->withPasskey()->create();

        $response = $this->actingAs($owner)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get('/operator');

        $response->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('operator')
                ->has('systemHealth.rows.website')
                ->has('systemHealth.rows.database')
                ->has('systemHealth.rows.queue')
                ->has('systemHealth.rows.codebridge')
                ->has('systemHealth.rows.mail')
                ->has('systemHealth.rows.payments')
                ->has('systemHealth.rows.backup'));
    }

    public function test_owner_system_health_snapshot_reflects_live_codebridge_connect_status_probe_states(): void
    {
        $now = CarbonImmutable::parse('2026-12-27T05:00:00Z');

        $healthy = OwnerSystemHealthSnapshot::summarize([], [], null, null, 'production', $now, [], false, [
            'status' => 'healthy',
            'label' => 'Gateway live',
            'detail' => 'Live /api/v5/connect-status probe succeeded (HTTP 200).',
            'observed_at' => $now->toIso8601String(),
        ]);
        $this->assertSame('healthy', $healthy['rows']['codebridge']['status']);
        $this->assertSame('Gateway live', $healthy['rows']['codebridge']['label']);

        $degraded = OwnerSystemHealthSnapshot::summarize([], [], null, null, 'production', $now, [], false, [
            'status' => 'degraded',
            'label' => 'Gateway unreachable',
            'detail' => 'Live /api/v5/connect-status probe timed out or failed.',
            'observed_at' => $now->toIso8601String(),
        ]);
        $this->assertSame('degraded', $degraded['rows']['codebridge']['status']);
    }

    public function test_global_codebridge_fleet_route_is_owner_only_and_returns_no_store_inertia_page(): void
    {
        $this->get('/operator/codebridge/fleet')->assertRedirect('/login');

        $user = User::factory()->create();
        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get('/operator/codebridge/fleet')
            ->assertForbidden();

        $owner = User::factory()->platformOwner()->withPasskey()->create();
        $response = $this->actingAs($owner)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get('/operator/codebridge/fleet');

        $response->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertInertia(fn (Assert $page) => $page
                ->component('operator-codebridge-fleet')
                ->has('summary.total_organizations')
                ->has('summary.active_devices')
                ->has('summary.pending_pairings')
                ->has('summary.active_licenses')
                ->has('organizations'));
    }
}
