<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Staff\PlatformStaffAuthority;
use App\Services\Staff\StaffDirectory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class StaffDirectoryTest extends TestCase
{
    use RefreshDatabase;

    private function person(bool $owner = false, bool $passkey = true): User
    {
        $user = User::factory()->create(['email_verified_at' => now(), 'is_platform_owner' => $owner]);
        if ($passkey) {
            DB::table('passkeys')->insert([
                'user_id' => $user->id, 'name' => 'Staff test',
                'credential_id' => 'directory-'.$user->id, 'credential' => '{}',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $user;
    }

    private function signIntoDirectory(User $user): void
    {
        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => now()->timestamp]);
    }

    public function test_invitation_is_personal_and_confers_no_billing_or_owner_access(): void
    {
        $owner = $this->person(true);
        $member = $this->person();
        $other = $this->person();
        $this->signIntoDirectory($owner);
        $this->post('/operator/staff', [
            'action' => 'invite', 'email' => $member->email, 'revision' => 0,
            'department' => 'Support', 'days' => 14,
        ])->assertRedirect('/operator/staff');
        $this->get('/operator/staff')->assertOk()->assertSee('Support');
        $this->signIntoDirectory($other);
        $this->get('/staff/membership')->assertForbidden();
        $this->post('/staff/membership', ['revision' => 1, 'user_id' => $member->id])->assertStatus(409);
        $this->signIntoDirectory($member);
        $this->get('/staff/membership')->assertOk()->assertSee('Support');
        $this->post('/staff/membership', ['revision' => 1])->assertRedirect('/staff/membership');
        $this->post('/staff/membership', ['revision' => 1])->assertStatus(409);
        $this->get('/operator/staff')->assertForbidden();
        $this->post('/operator/staff', ['action' => 'revoke', 'user_id' => $member->id, 'revision' => 2])->assertForbidden();
        self::assertTrue(app(StaffDirectory::class)->active($member));
        self::assertFalse(app(PlatformStaffAuthority::class)->allows($member, PlatformStaffAuthority::BILLING_REFUND_RECORD));
        $this->assertDatabaseCount('platform_staff_events', 2);
        $this->assertDatabaseHas('platform_staff_events', ['actor_id' => $member->id, 'action' => 'accept', 'revision' => 2]);
    }

    public function test_members_cannot_view_or_change_another_departments_membership(): void
    {
        $owner = $this->person(true);
        $support = $this->person();
        $sales = $this->person();
        $service = app(StaffDirectory::class);
        $service->change($owner, $support->id, 0, 'invite', 'SupportWest', 7);
        $service->change($owner, $sales->id, 0, 'invite', 'SalesEast', 7);
        $this->signIntoDirectory($support);
        $this->post('/staff/membership', [
            'user_id' => $sales->id, 'department' => 'SalesEast', 'revision' => 1,
        ])->assertRedirect('/staff/membership');
        $this->get('/staff/membership?user_id='.$sales->id)
            ->assertOk()->assertSee('SupportWest')->assertDontSee('SalesEast')->assertDontSee($sales->email);
        $this->post('/operator/staff', [
            'action' => 'revoke', 'user_id' => $sales->id, 'revision' => 1,
        ])->assertForbidden();
        $this->assertDatabaseHas('platform_staff_members', [
            'user_id' => $sales->id, 'status' => 'invited', 'revision' => 1,
        ]);
        $this->assertDatabaseHas('platform_staff_events', [
            'actor_id' => $support->id, 'user_id' => $support->id, 'action' => 'accept',
        ]);
        $this->assertDatabaseCount('platform_staff_events', 3);
    }

    public function test_revocation_suspension_and_expiry_block_an_existing_session(): void
    {
        $owner = $this->person(true);
        $member = $this->person();
        $service = app(StaffDirectory::class);
        $service->change($owner, $member->id, 0, 'invite', 'Service', 1);
        $service->change($member, $member->id, 1, 'accept');
        $this->signIntoDirectory($member);
        $service->change($owner, $member->id, 2, 'suspend');
        $this->get('/staff/membership')->assertForbidden();
        $service->change($owner, $member->id, 3, 'resume');
        $this->get('/staff/membership')->assertOk();
        $service->change($owner, $member->id, 4, 'revoke');
        $this->get('/staff/membership')->assertForbidden();
        $service->change($owner, $member->id, 5, 'invite', 'Operations', 1);
        $this->post('/staff/membership', ['revision' => 1])->assertStatus(409);
        $service->change($member, $member->id, 6, 'accept');
        $this->travel(2)->days();
        self::assertFalse($service->active($member));
        $this->signIntoDirectory($member);
        $this->get('/staff/membership')->assertForbidden();
        $this->assertDatabaseCount('platform_staff_events', 7);
        $this->assertDatabaseHas('platform_staff_events', ['actor_id' => $owner->id, 'action' => 'revoke', 'revision' => 5]);
    }

    public function test_passkey_and_revision_checks_prevent_unauthorized_or_stale_updates(): void
    {
        $owner = $this->person(true);
        $member = $this->person(false, false);
        $this->signIntoDirectory($owner);
        $this->post('/operator/staff', ['action' => 'invite', 'email' => $owner->email, 'department' => 'IT', 'days' => 7, 'revision' => 0])
            ->assertSessionHasErrors('email');
        app(StaffDirectory::class)->change($owner, $member->id, 0, 'invite', 'IT', 7);
        $this->signIntoDirectory($member);
        $this->post('/staff/membership', ['revision' => 1])->assertForbidden();
        $this->signIntoDirectory($owner);
        $this->post('/operator/staff', ['action' => 'revoke', 'user_id' => $member->id, 'revision' => 0])->assertStatus(409);
        $this->signIntoDirectory($this->person(true, false));
        $this->get('/operator/staff')->assertForbidden();
        $this->assertDatabaseCount('platform_staff_events', 1);
    }
}
