<?php

use App\Models\User;
use App\Services\Operations\OwnerSystemHealthSnapshot;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

test('operator dashboard receives live 7-row systemHealth snapshot', function () {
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
});

test('OwnerSystemHealthSnapshot reflects live codebridge connect-status probe states', function () {
    $now = CarbonImmutable::parse('2026-12-27T05:00:00Z');

    $healthy = OwnerSystemHealthSnapshot::summarize([], [], null, null, 'production', $now, [], false, [
        'status' => 'healthy',
        'label' => 'Gateway live',
        'detail' => 'Live /api/v5/connect-status probe succeeded (HTTP 200).',
        'observed_at' => $now->toIso8601String(),
    ]);
    expect($healthy['rows']['codebridge']['status'])->toBe('healthy')
        ->and($healthy['rows']['codebridge']['label'])->toBe('Gateway live');

    $degraded = OwnerSystemHealthSnapshot::summarize([], [], null, null, 'production', $now, [], false, [
        'status' => 'degraded',
        'label' => 'Gateway unreachable',
        'detail' => 'Live /api/v5/connect-status probe timed out or failed.',
        'observed_at' => $now->toIso8601String(),
    ]);
    expect($degraded['rows']['codebridge']['status'])->toBe('degraded');
});

test('global codebridge fleet route is owner-only and returns no-store Inertia page', function () {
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
});
