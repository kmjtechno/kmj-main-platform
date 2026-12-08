<?php

namespace Tests\Feature;

use App\Models\OperatorActionAudit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class OmniDeskSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const OWNER = '/super-admin/omnidesk';

    private const CLIENT = '/api/v1/omnidesk/settings';

    public function test_public_settings_fail_closed_without_requiring_an_account(): void
    {
        $this->getJson(self::CLIENT)->assertOk()->assertExactJson([
            'version' => 1, 'relay_enabled' => false, 'relay_url' => null, 'relay_lite_mode' => false,
        ]);
    }

    public function test_only_a_recently_authenticated_super_admin_can_edit_settings(): void
    {
        $this->withoutVite();
        $this->putJson(self::OWNER, ['relay_enabled' => false])->assertUnauthorized();

        $owner = User::factory()->create(['is_platform_owner' => true, 'platform_owner_granted_at' => now()]);
        DB::table('passkeys')->insert([
            'user_id' => $owner->id, 'name' => 'Owner passkey', 'credential_id' => 'omnidesk-settings-test',
            'credential' => '{}', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($owner)->putJson(self::OWNER, ['relay_enabled' => false])
            ->assertStatus(423);
        $this->actingAs(User::factory()->create())->withSession(['auth.password_confirmed_at' => time()])
            ->putJson(self::OWNER, ['relay_enabled' => false])->assertForbidden();
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->get(self::OWNER)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('operator-omnidesk')->where('settings.relay_enabled', false)->where('settings.relay_lite_mode', false));
    }

    public function test_audited_owner_save_publishes_only_valid_enabled_relay_settings(): void
    {
        $owner = User::factory()->create(['is_platform_owner' => true, 'platform_owner_granted_at' => now()]);
        DB::table('passkeys')->insert([
            'user_id' => $owner->id, 'name' => 'Owner passkey', 'credential_id' => 'omnidesk-settings-test',
            'credential' => '{}', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()]);
        foreach (['ws://relay.example.com/relay', 'wss://127.0.0.1/relay', 'wss://who@relay.example.com/relay', 'wss://relay.example.com/relay?a=b'] as $url) {
            $this->putJson(self::OWNER, ['relay_enabled' => true, 'relay_url' => $url])
                ->assertUnprocessable()->assertJsonValidationErrors('relay_url');
        }
        $url = 'wss://relay.example.com/relay';
        $this->put(self::OWNER, ['relay_enabled' => true, 'relay_url' => 'WSS://relay.example.com/relay'])->assertRedirect(self::OWNER);
        $this->getJson(self::CLIENT)->assertOk()->assertJsonPath('relay_url', $url)->assertJsonPath('relay_lite_mode', false);
        $this->putJson(self::OWNER, ['relay_enabled' => true, 'relay_url' => $url, 'relay_lite_mode' => 'invalid'])
            ->assertUnprocessable()->assertJsonValidationErrors('relay_lite_mode');
        $this->put(self::OWNER, ['relay_enabled' => true, 'relay_url' => $url, 'relay_lite_mode' => true])->assertRedirect(self::OWNER);
        $audit = OperatorActionAudit::query()->where('action', 'omnidesk.relay.settings.updated')->latest('id')->firstOrFail();
        $this->assertTrue($audit->metadata['relay_lite_mode']);
        $this->assertDatabaseHas('operator_action_audits', ['actor_user_id' => $owner->id, 'action' => 'omnidesk.relay.settings.updated']);
        $this->getJson(self::CLIENT)->assertOk()->assertExactJson([
            'version' => 1, 'relay_enabled' => true, 'relay_url' => $url, 'relay_lite_mode' => true,
        ]);

        $this->put(self::OWNER, ['relay_enabled' => false, 'relay_url' => $url])->assertRedirect(self::OWNER);
        $this->getJson(self::CLIENT)->assertOk()->assertExactJson([
            'version' => 1, 'relay_enabled' => false, 'relay_url' => null, 'relay_lite_mode' => false,
        ]);
        $this->put(self::OWNER, ['relay_enabled' => true, 'relay_url' => $url])->assertRedirect(self::OWNER);
        $this->getJson(self::CLIENT)->assertOk()->assertJsonPath('relay_lite_mode', true);
        $this->put(self::OWNER, ['relay_enabled' => true, 'relay_url' => $url, 'relay_lite_mode' => false])->assertRedirect(self::OWNER);
        $this->getJson(self::CLIENT)->assertOk()->assertJsonPath('relay_lite_mode', false);
    }
}
