<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Services\Staff\StaffDirectory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class WorkforceAttendanceHttpTest extends TestCase
{
    use RefreshDatabase;

    private function person(bool $owner = false): User
    {
        $user = User::factory()->create(['email_verified_at' => now(), 'is_platform_owner' => $owner]);
        DB::table('passkeys')->insert([
            'user_id' => $user->id,
            'name' => 'Synthetic workforce HTTP test',
            'credential_id' => 'workforce-http-'.$user->id,
            'credential' => '{}',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user;
    }

    private function member(User $owner): User
    {
        $staff = $this->person();
        $directory = app(StaffDirectory::class);
        $directory->change($owner, $staff->id, 0, 'invite', 'Test team', 14);
        $directory->change($staff, $staff->id, 1, 'accept');

        return $staff;
    }

    private function confirm(User $user): void
    {
        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => now()->timestamp]);
    }

    public function test_personal_workforce_page_requires_authentication_confirmation_and_active_staff(): void
    {
        $owner = $this->person(true);
        $staff = $this->member($owner);
        $outsider = $this->person();

        $this->get('/staff/workforce')->assertRedirect(route('login'));
        $this->actingAs($staff)->get('/staff/workforce')->assertRedirect(route('password.confirm'));
        $this->confirm($outsider);
        $this->get('/staff/workforce')->assertForbidden();
        $this->post('/staff/workforce/check-in')->assertForbidden();
        $this->confirm($staff);
        $this->get('/staff/workforce')->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertInertia(fn (Assert $page) => $page->component('staff-workforce')
                ->where('today', null)->has('attendance', 0)->has('leaves', 0));
        $this->get('/operator/staff/workforce')->assertForbidden();
        $this->confirm($owner);
        $this->get('/staff/workforce')->assertForbidden();

        $unverified = $this->person();
        $unverified->forceFill(['email_verified_at' => null])->save();
        $this->confirm($unverified);
        $this->get('/staff/workforce')->assertRedirect(route('verification.notice'));
        $this->assertDatabaseCount('platform_staff_attendance', 0);
    }

    public function test_staff_attendance_and_leave_http_actions_use_personal_identity_and_current_revision(): void
    {
        $this->travelTo(Carbon::parse('2026-12-29 18:31:00', 'UTC'));
        $owner = $this->person(true);
        $staff = $this->member($owner);
        $other = $this->member($owner);
        $this->confirm($staff);

        $this->post('/staff/workforce/check-in', ['user_id' => $other->id])->assertRedirect('/staff/workforce');
        $this->get('/staff/workforce')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('staff-workforce')
                ->where('calendar_day', '30/12/2026')->where('today.work_date', '30/12/2026')
                ->where('today.revision', 1)->has('attendance', 1));
        $this->post('/staff/workforce/check-in')->assertStatus(409);
        $this->post('/staff/workforce/check-out', ['revision' => 2])->assertStatus(409);
        $this->post('/staff/workforce/check-out', ['revision' => 1])->assertRedirect('/staff/workforce');
        $this->post('/staff/workforce/leave', ['starts_on' => '2026-02-30', 'ends_on' => '2027-01-03'])
            ->assertSessionHasErrors('starts_on');
        $this->post('/staff/workforce/leave', [
            'staff_user_id' => $other->id, 'starts_on' => '2027-01-01', 'ends_on' => '2027-01-03',
        ])->assertRedirect('/staff/workforce');
        $id = (int) DB::table('platform_staff_leave_requests')->where('staff_user_id', $staff->id)->value('id');
        self::assertGreaterThan(0, $id);
        $this->assertDatabaseHas('platform_staff_attendance', ['staff_user_id' => $staff->id, 'revision' => 2]);
        $this->assertDatabaseCount('platform_staff_attendance', 1);

        $this->confirm($other);
        $this->get('/staff/workforce?staff_user_id='.$staff->id)->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('attendance', 0)->has('leaves', 0)->where('today', null));
        $this->post('/staff/workforce/leave/'.$id.'/cancel', ['revision' => 1])->assertNotFound();
        $this->post('/operator/staff/workforce/leave/'.$id.'/review', ['revision' => 1, 'decision' => 'approved'])->assertForbidden();
        $this->confirm($staff);
        $this->get('/staff/workforce')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('leaves.0.id', $id)->where('leaves.0.status', 'pending'));
        $this->post('/staff/workforce/leave/'.$id.'/cancel', ['revision' => 1])->assertRedirect('/staff/workforce');
        $this->assertDatabaseHas('platform_staff_leave_requests', ['id' => $id, 'status' => 'cancelled', 'revision' => 2]);
    }

    public function test_owner_review_and_revocation_are_rechecked_on_http_requests(): void
    {
        $this->travelTo(Carbon::parse('2026-12-29 12:00:00', 'Asia/Kolkata'));
        $owner = $this->person(true);
        $staff = $this->member($owner);
        $this->confirm($staff);
        $this->post('/staff/workforce/leave', ['starts_on' => '2027-01-01', 'ends_on' => '2027-01-02'])->assertRedirect('/staff/workforce');
        $id = (int) DB::table('platform_staff_leave_requests')->where('staff_user_id', $staff->id)->value('id');

        $this->confirm($owner);
        $this->get('/operator/staff/workforce')->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertInertia(fn (Assert $page) => $page->component('operator-workforce')
                ->has('queue', 1)->where('queue.0.staff_name', $staff->name));
        $this->post('/operator/staff/workforce/leave/'.$id.'/review', ['revision' => 2, 'decision' => 'approved'])->assertStatus(409);
        $this->post('/operator/staff/workforce/leave/'.$id.'/review', ['revision' => 1, 'decision' => 'approved'])->assertRedirect('/operator/staff/workforce');
        $this->get('/operator/staff/workforce')->assertOk()->assertInertia(fn (Assert $page) => $page->has('queue', 0));
        $this->assertDatabaseHas('platform_staff_leave_events', [
            'leave_request_id' => $id, 'actor_id' => $owner->id, 'status' => 'approved', 'revision' => 2,
        ]);

        $this->confirm($staff);
        $this->get('/staff/workforce')->assertOk()->assertInertia(fn (Assert $page) => $page->where('leaves.0.status', 'approved'));
        app(StaffDirectory::class)->change($owner, $staff->id, 2, 'revoke');
        $this->get('/staff/workforce')->assertForbidden();
        $this->post('/staff/workforce/check-in')->assertForbidden();
        $this->post('/staff/workforce/leave/'.$id.'/cancel', ['revision' => 2])->assertForbidden();
        DB::table('passkeys')->where('user_id', $owner->id)->delete();
        $this->confirm($owner);
        $this->get('/operator/staff/workforce')->assertForbidden();
        $this->assertDatabaseCount('platform_staff_leave_events', 2);
    }
}
