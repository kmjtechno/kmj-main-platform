<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Services\OmniDesk\OmniDeskRelaySettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class OmniDeskRelaySettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_windows_discovery_is_disabled_by_default_and_contains_no_secrets(): void
    {
        $this->getJson('/api/v1/omnidesk/settings')
            ->assertOk()
            ->assertExactJson([
                'version' => 1,
                'relay_enabled' => false,
                'relay_url' => null,
                'relay_lite_mode' => false,
            ])
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_owner_published_kmj_wss_relay_is_visible_to_windows_clients(): void
    {
        DB::table('omnidesk_relay_settings')->insert([
            'id' => 1,
            'relay_enabled' => true,
            'relay_url' => 'wss://relay.kmjtechno.com/relay',
            'relay_lite_mode' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->getJson('/api/v1/omnidesk/settings')
            ->assertOk()
            ->assertExactJson([
                'version' => 1,
                'relay_enabled' => true,
                'relay_url' => 'wss://relay.kmjtechno.com/relay',
                'relay_lite_mode' => true,
            ]);
    }

    public function test_disable_hides_stored_url_and_never_reopens_relay(): void
    {
        DB::table('omnidesk_relay_settings')->insert([
            'id' => 1,
            'relay_enabled' => false,
            'relay_url' => 'wss://relay.kmjtechno.com/relay',
            'relay_lite_mode' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->getJson('/api/v1/omnidesk/settings')
            ->assertOk()
            ->assertJsonPath('relay_enabled', false)
            ->assertJsonPath('relay_url', null)
            ->assertJsonPath('relay_lite_mode', false);
    }

    public function test_unapproved_endpoint_never_becomes_public_even_if_database_is_modified(): void
    {
        DB::table('omnidesk_relay_settings')->insert([
            'id' => 1,
            'relay_enabled' => true,
            'relay_url' => 'wss://attacker.example.org/relay',
            'relay_lite_mode' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->getJson('/api/v1/omnidesk/settings')
            ->assertOk()
            ->assertJsonPath('relay_enabled', false)
            ->assertJsonPath('relay_url', null);
    }

    public function test_relay_url_policy_rejects_unsafe_urls_and_accepts_controlled_wss(): void
    {
        self::assertTrue(OmniDeskRelaySettings::isApprovedRelayUrl('wss://relay.kmjtechno.com/relay'));
        self::assertTrue(OmniDeskRelaySettings::isApprovedRelayUrl(
            'wss://omnidesk-relay-wss-pilot.kmjtechno-net.workers.dev/relay'
        ));
        foreach ([
            'ws://relay.kmjtechno.com/relay',
            'https://relay.kmjtechno.com/relay',
            'wss://relay.kmjtechno.com.evil.org/relay',
            'wss://127.0.0.1/relay',
            'wss://10.0.0.1/relay',
            'wss://relay.kmjtechno.com:443/relay',
            'wss://relay.kmjtechno.com/relay?token=secret',
            'wss://user:password@relay.kmjtechno.com/relay',
            'wss://relay.kmjtechno.com/other',
            'wss://relay.kmjtechno.com/relay#fragment',
            'wss://relay.kmjtechno.com/relay ',
        ] as $url) {
            self::assertFalse(OmniDeskRelaySettings::isApprovedRelayUrl($url), $url);
        }
    }

    public function test_authorized_passkey_owner_can_publish_and_disable_audited_relay_settings(): void
    {
        $this->withoutVite();
        $owner = $this->makePasskeyOwner();

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->get('/operator/omnidesk/relay')
            ->assertOk();

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->put('/operator/omnidesk/relay', [
                'relay_enabled' => true,
                'relay_url' => 'wss://omnidesk-relay-wss-pilot.kmjtechno-net.workers.dev/relay',
                'relay_lite_mode' => true,
            ])
            ->assertRedirect(route('operator.omnidesk.relay.index'));

        $this->assertDatabaseHas('omnidesk_relay_settings', [
            'id' => 1,
            'relay_enabled' => true,
            'relay_lite_mode' => true,
            'updated_by' => (string) $owner->getKey(),
        ]);
        $this->assertDatabaseHas('operator_action_audits', [
            'actor_user_id' => $owner->getKey(),
            'action' => 'omnidesk.relay_settings_saved',
            'outcome' => 'configured_unverified',
        ]);
        $this->getJson('/api/v1/omnidesk/settings')
            ->assertOk()
            ->assertJsonPath('relay_enabled', true)
            ->assertJsonPath('relay_lite_mode', true)
            ->assertJsonPath('relay_url', 'wss://omnidesk-relay-wss-pilot.kmjtechno-net.workers.dev/relay');

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->put('/operator/omnidesk/relay', [
                'relay_enabled' => false,
                'relay_url' => 'wss://omnidesk-relay-wss-pilot.kmjtechno-net.workers.dev/relay',
                'relay_lite_mode' => false,
            ])
            ->assertRedirect(route('operator.omnidesk.relay.index'));
        $this->getJson('/api/v1/omnidesk/settings')
            ->assertOk()
            ->assertJsonPath('relay_enabled', false)
            ->assertJsonPath('relay_url', null)
            ->assertJsonPath('relay_lite_mode', false);
        $this->assertDatabaseHas('operator_action_audits', [
            'actor_user_id' => $owner->getKey(),
            'action' => 'omnidesk.relay_settings_saved',
            'outcome' => 'disabled',
        ]);
    }

    public function test_non_owner_and_owner_without_passkey_cannot_modify_relay(): void
    {
        $regular = User::factory()->create(['email_verified_at' => now()]);
        $this->actingAs($regular)->withSession(['auth.password_confirmed_at' => time()])
            ->get('/operator/omnidesk/relay')->assertForbidden();
        $this->actingAs($regular)->withSession(['auth.password_confirmed_at' => time()])
            ->put('/operator/omnidesk/relay', [
                'relay_enabled' => true,
                'relay_url' => 'wss://relay.kmjtechno.com/relay',
                'relay_lite_mode' => false,
            ])->assertForbidden();

        $noPasskey = User::factory()->create([
            'email_verified_at' => now(),
            'is_platform_owner' => true,
            'platform_owner_granted_at' => now(),
        ]);
        $this->actingAs($noPasskey)->withSession(['auth.password_confirmed_at' => time()])
            ->get('/operator/omnidesk/relay')->assertForbidden();
        $this->assertDatabaseCount('omnidesk_relay_settings', 0);
    }

    public function test_invalid_owner_relay_url_cannot_publish_public_settings(): void
    {
        $owner = $this->makePasskeyOwner();
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->from('/operator/omnidesk/relay')
            ->put('/operator/omnidesk/relay', [
                'relay_enabled' => true,
                'relay_url' => 'wss://relay.kmjtechno.com.evil.example/relay',
                'relay_lite_mode' => true,
            ])
            ->assertRedirect('/operator/omnidesk/relay')
            ->assertSessionHasErrors('relay_url');

        $this->assertDatabaseCount('omnidesk_relay_settings', 0);
        $this->getJson('/api/v1/omnidesk/settings')
            ->assertJsonPath('relay_enabled', false)
            ->assertJsonPath('relay_url', null);
    }

    public function test_anonymous_user_cannot_open_or_change_owner_relay_settings(): void
    {
        $this->get('/operator/omnidesk/relay')->assertRedirect('/login');
        $this->put('/operator/omnidesk/relay', [
            'relay_enabled' => true,
            'relay_url' => 'wss://relay.kmjtechno.com/relay',
            'relay_lite_mode' => false,
        ])->assertRedirect('/login');
    }

    private function makePasskeyOwner(): User
    {
        $owner = User::factory()->create([
            'email_verified_at' => now(),
            'is_platform_owner' => true,
            'platform_owner_granted_at' => now(),
        ]);
        DB::table('passkeys')->insert([
            'user_id' => $owner->getKey(),
            'name' => 'OmniDesk owner settings test',
            'credential_id' => 'omnidesk-owner-test-credential-'.$owner->getKey(),
            'credential' => '{}',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $owner;
    }
}
