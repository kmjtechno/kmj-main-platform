<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Services\Staff\PlatformStaffAuthority;
use App\Services\Staff\StaffDirectory;
use App\Services\Staff\WorkforceAttendance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

final class WorkforceAttendanceTest extends TestCase
{
    use RefreshDatabase;

    private function person(bool $owner = false, bool $passkey = true): User
    {
        $user = User::factory()->create(['email_verified_at' => now(), 'is_platform_owner' => $owner]);
        if ($passkey) {
            DB::table('passkeys')->insert([
                'user_id' => $user->id, 'name' => 'Synthetic workforce test',
                'credential_id' => 'workforce-'.$user->id, 'credential' => '{}',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $user;
    }

    private function member(User $owner): User
    {
        $staff = $this->person();
        $directory = app(StaffDirectory::class);
        $directory->change($owner, $staff->id, 0, 'invite', 'Test team', 30);
        $directory->change($staff, $staff->id, 1, 'accept');

        return $staff;
    }

    private function expectStatus(int $code, callable $action): void
    {
        try {
            $action();
        } catch (HttpExceptionInterface $exception) {
            self::assertSame($code, $exception->getStatusCode());

            return;
        }

        self::fail('Expected a rejected workforce operation.');
    }

    public function test_attendance_is_scoped_to_staff_and_uses_the_ist_calendar_day(): void
    {
        $this->travelTo(Carbon::parse('2026-12-29 18:31:00', 'UTC'));
        $owner = $this->person(true);
        $staff = $this->member($owner);
        $other = $this->member($owner);
        $service = app(WorkforceAttendance::class);

        $service->checkIn($staff);
        self::assertSame('2026-12-30', (string) $service->today($staff)->work_date);
        self::assertNull($service->today($other));
        $this->expectStatus(409, fn () => $service->checkIn($staff));
        $this->expectStatus(409, fn () => $service->checkOut($other, 1));
        $this->expectStatus(409, fn () => $service->checkOut($staff, 0));
        $service->checkOut($staff, 1);
        self::assertNotNull($service->today($staff)->checked_out_at);
        self::assertSame(2, (int) $service->today($staff)->revision);
        $this->expectStatus(409, fn () => $service->checkOut($staff, 2));
        $this->assertDatabaseCount('platform_staff_attendance', 1);

        $this->travelTo(Carbon::parse('2026-12-30 18:31:00', 'UTC'));
        self::assertNull($service->today($staff));
        $service->checkIn($staff);
        $this->assertDatabaseHas('platform_staff_attendance', [
            'staff_user_id' => $staff->id, 'work_date' => '2026-12-31', 'revision' => 1,
        ]);
        $this->assertDatabaseCount('platform_staff_attendance', 2);
    }

    public function test_leave_requires_a_valid_nonoverlapping_range_and_owner_review(): void
    {
        $this->travelTo(Carbon::parse('2026-12-29 12:00:00', 'Asia/Kolkata'));
        $owner = $this->person(true);
        $staff = $this->member($owner);
        $other = $this->member($owner);
        $service = app(WorkforceAttendance::class);
        $this->expectStatus(422, fn () => $service->requestLeave($staff, '2026-02-30', '2027-01-03'));
        $this->expectStatus(422, fn () => $service->requestLeave($staff, '2026-12-28', '2027-01-03'));
        $this->expectStatus(422, fn () => $service->requestLeave($staff, '2027-01-03', '2027-01-01'));
        $this->expectStatus(422, fn () => $service->requestLeave($staff, '2027-01-01', '2028-01-01'));

        $id = $service->requestLeave($staff, '2027-01-01', '2027-01-03');
        $this->expectStatus(409, fn () => $service->requestLeave($staff, '2027-01-03', '2027-01-04'));
        $this->expectStatus(404, fn () => $service->ownLeave($other, $id));
        $this->expectStatus(404, fn () => $service->cancelLeave($other, $id, 1));
        $this->expectStatus(403, fn () => $service->reviewLeave($staff, $id, 1, 'approved'));
        $this->expectStatus(409, fn () => $service->reviewLeave($owner, $id, 0, 'approved'));
        $service->reviewLeave($owner, $id, 1, 'approved');
        self::assertSame('approved', $service->ownLeave($staff, $id)->status);
        $this->expectStatus(409, fn () => $service->cancelLeave($staff, $id, 2));
        $this->expectStatus(409, fn () => $service->reviewLeave($owner, $id, 2, 'rejected'));
        $this->expectStatus(409, fn () => $service->requestLeave($staff, '2027-01-03', '2027-01-04'));

        // Other staff may request the same dates without being able to read this request.
        $otherId = $service->requestLeave($other, '2027-01-02', '2027-01-03');
        $service->cancelLeave($other, $otherId, 1);
        $replacementId = $service->requestLeave($other, '2027-01-02', '2027-01-03');
        $service->reviewLeave($owner, $replacementId, 1, 'rejected');
        $this->assertDatabaseHas('platform_staff_leave_events', [
            'leave_request_id' => $id, 'actor_id' => $owner->id, 'status' => 'approved', 'revision' => 2,
        ]);
        $this->assertDatabaseCount('platform_staff_leave_events', 6);
    }

    public function test_unverified_customers_and_revoked_staff_fail_closed_without_inheriting_billing(): void
    {
        $this->travelTo(Carbon::parse('2026-12-29 12:00:00', 'Asia/Kolkata'));
        $owner = $this->person(true);
        $staff = $this->member($owner);
        $outsider = $this->person();
        $customer = $this->person();
        $customer->customerProfile()->create(['account_type' => 'individual', 'phone' => '9999990000', 'country' => 'IN']);
        $withoutPasskey = $this->person(false, false);
        $unverified = $this->person();
        $unverified->forceFill(['email_verified_at' => null])->save();
        $service = app(WorkforceAttendance::class);
        foreach ([$outsider, $customer, $withoutPasskey, $unverified, $owner] as $denied) {
            $this->expectStatus(403, fn () => $service->checkIn($denied));
        }

        $id = $service->requestLeave($staff, '2027-01-01', '2027-01-02');
        $service->checkIn($staff);
        self::assertFalse(app(PlatformStaffAuthority::class)->allows($staff, PlatformStaffAuthority::BILLING_REFUND_RECORD));
        self::assertFalse(app(PlatformStaffAuthority::class)->allows($staff, PlatformStaffAuthority::ENTITLEMENT_REVOKE_AFTER_REFUND));

        app(StaffDirectory::class)->change($owner, $staff->id, 2, 'revoke');
        $this->expectStatus(403, fn () => $service->today($staff));
        $this->expectStatus(403, fn () => $service->checkOut($staff, 1));
        $this->expectStatus(403, fn () => $service->ownLeave($staff, $id));
        $this->expectStatus(403, fn () => $service->cancelLeave($staff, $id, 1));
        $this->expectStatus(403, fn () => $service->reviewLeave($owner, $id, 1, 'approved'));
        $service->reviewLeave($owner, $id, 1, 'rejected');
        $this->assertDatabaseHas('platform_staff_leave_requests', ['id' => $id, 'status' => 'rejected']);
        $this->assertDatabaseHas('platform_staff_attendance', ['staff_user_id' => $staff->id, 'revision' => 1]);
    }

    public function test_existing_membership_is_checked_again_when_a_passkey_is_removed(): void
    {
        $owner = $this->person(true);
        $staff = $this->member($owner);
        $service = app(WorkforceAttendance::class);
        $service->checkIn($staff);
        DB::table('passkeys')->where('user_id', $staff->id)->delete();
        $this->expectStatus(403, fn () => $service->checkOut($staff, 1));
        $this->assertDatabaseHas('platform_staff_attendance', ['staff_user_id' => $staff->id, 'checked_out_at' => null]);
    }
}
