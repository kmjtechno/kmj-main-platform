<?php

declare(strict_types=1);

namespace App\Services\Staff;

use App\Models\User;
use App\Services\PlatformOwnerAccess;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Internal workforce records only. Membership and owner authority stay in
 * their existing services. Nothing here grants a mailbox, billing or salary
 * capability, sends a message, or calculates or executes payroll.
 */
final class WorkforceAttendance
{
    public function __construct(
        private readonly StaffDirectory $directory,
        private readonly PlatformOwnerAccess $owner,
    ) {}

    public function checkIn(User $actor): void
    {
        DB::transaction(function () use ($actor): void {
            $staff = $this->lockActiveStaff($actor);
            $recordedAt = now();
            $day = $recordedAt->copy()->timezone('Asia/Kolkata')->toDateString();
            abort_if($this->attendance($staff, $day) !== null, 409);

            DB::table('platform_staff_attendance')->insert([
                'staff_user_id' => $staff->id,
                'work_date' => $day,
                'checked_in_at' => $recordedAt,
                'revision' => 1,
            ]);
        }, 3);
    }

    public function checkOut(User $actor, int $revision): void
    {
        DB::transaction(function () use ($actor, $revision): void {
            $staff = $this->lockActiveStaff($actor);
            $recordedAt = now();
            $row = $this->attendance($staff, $recordedAt->copy()->timezone('Asia/Kolkata')->toDateString());
            abort_if($row === null || $row->checked_out_at !== null || (int) $row->revision !== $revision, 409);

            $updated = DB::table('platform_staff_attendance')->where('id', $row->id)
                ->where('revision', $revision)->whereNull('checked_out_at')->update([
                    'checked_out_at' => $recordedAt,
                    'revision' => $revision + 1,
                ]);
            abort_unless($updated === 1, 409);
        }, 3);
    }

    public function today(User $actor): ?stdClass
    {
        return DB::transaction(function () use ($actor): ?stdClass {
            $staff = $this->lockActiveStaff($actor);

            return $this->attendance($staff, now('Asia/Kolkata')->toDateString());
        }, 3);
    }

    public function requestLeave(User $actor, string $startsOn, string $endsOn): int
    {
        return DB::transaction(function () use ($actor, $startsOn, $endsOn): int {
            $staff = $this->lockActiveStaff($actor);
            $this->requireDate($startsOn);
            $this->requireDate($endsOn);
            $calendar = now('Asia/Kolkata');
            $today = $calendar->toDateString();
            $horizon = $calendar->copy()->addYear()->toDateString();
            abort_if($startsOn < $today || $endsOn < $startsOn || $endsOn > $horizon, 422);

            abort_if(DB::table('platform_staff_leave_requests')
                ->where('staff_user_id', $staff->id)
                ->whereIn('status', ['pending', 'approved'])
                ->where('starts_on', '<=', $endsOn)
                ->where('ends_on', '>=', $startsOn)
                ->exists(), 409);

            $id = DB::table('platform_staff_leave_requests')->insertGetId([
                'staff_user_id' => $staff->id,
                'starts_on' => $startsOn,
                'ends_on' => $endsOn,
                'status' => 'pending',
                'revision' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->recordEvent($id, $staff, 'pending', 1);

            return $id;
        }, 3);
    }

    public function cancelLeave(User $actor, int $requestId, int $revision): void
    {
        DB::transaction(function () use ($actor, $requestId, $revision): void {
            $staff = $this->lockActiveStaff($actor);
            $row = DB::table('platform_staff_leave_requests')->where('staff_user_id', $staff->id)
                ->where('id', $requestId)->lockForUpdate()->first();
            abort_if($row === null, 404);
            $this->transition($row, $staff, 'cancelled', $revision);
        }, 3);
    }

    public function reviewLeave(User $actor, int $requestId, int $revision, string $decision): void
    {
        DB::transaction(function () use ($actor, $requestId, $revision, $decision): void {
            $reviewer = User::query()->lockForUpdate()->findOrFail($actor->id);
            $this->owner->require($reviewer);
            abort_unless(in_array($decision, ['approved', 'rejected'], true), 422);

            $identity = DB::table('platform_staff_leave_requests')->where('id', $requestId)->first(['staff_user_id']);
            abort_if($identity === null, 404);
            abort_if((int) $identity->staff_user_id === $reviewer->id, 403);
            $subject = User::query()->lockForUpdate()->findOrFail((int) $identity->staff_user_id);
            $row = DB::table('platform_staff_leave_requests')->where('id', $requestId)
                ->where('staff_user_id', $subject->id)->lockForUpdate()->first();
            abort_if($row === null, 404);

            if ($decision === 'approved') {
                abort_unless($this->directory->active($subject), 403);
                abort_if($row->starts_on < now('Asia/Kolkata')->toDateString(), 409);
            }

            $this->transition($row, $reviewer, $decision, $revision);
        }, 3);
    }

    public function ownLeave(User $actor, int $requestId): stdClass
    {
        return DB::transaction(function () use ($actor, $requestId): stdClass {
            $staff = $this->lockActiveStaff($actor);
            $row = DB::table('platform_staff_leave_requests')->where('staff_user_id', $staff->id)
                ->where('id', $requestId)->first();
            abort_if($row === null, 404);

            return $row;
        }, 3);
    }

    /**
     * @return array{today: ?stdClass, attendance: list<stdClass>, leaves: list<stdClass>}
     */
    public function personalRecords(User $actor): array
    {
        return DB::transaction(function () use ($actor): array {
            $staff = $this->lockActiveStaff($actor);

            return [
                'today' => $this->attendance($staff, now('Asia/Kolkata')->toDateString()),
                'attendance' => array_values(DB::table('platform_staff_attendance')
                    ->where('staff_user_id', $staff->id)->orderByDesc('work_date')->limit(30)
                    ->get(['work_date', 'checked_in_at', 'checked_out_at', 'revision'])->all()),
                'leaves' => array_values(DB::table('platform_staff_leave_requests')
                    ->where('staff_user_id', $staff->id)
                    ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
                    ->orderByDesc('id')->limit(30)
                    ->get(['id', 'starts_on', 'ends_on', 'status', 'revision'])->all()),
            ];
        }, 3);
    }

    /** @return list<stdClass> */
    public function pendingReview(User $actor): array
    {
        return DB::transaction(function () use ($actor): array {
            $reviewer = User::query()->lockForUpdate()->findOrFail((int) $actor->id);
            $this->owner->require($reviewer);

            return array_values(DB::table('platform_staff_leave_requests as l')
                ->join('users as u', 'u.id', '=', 'l.staff_user_id')
                ->where('l.status', 'pending')->orderBy('l.id')->limit(50)
                ->get(['l.id', 'l.starts_on', 'l.ends_on', 'l.status', 'l.revision', 'u.name as staff_name'])->all());
        }, 3);
    }

    private function lockActiveStaff(User $actor): User
    {
        // StaffDirectory locks the same user prior to changing membership.
        // Serializing writes here makes revocation and overlap checks effective.
        $staff = User::query()->lockForUpdate()->findOrFail($actor->id);
        abort_unless($this->directory->active($staff), 403);

        return $staff;
    }

    private function attendance(User $staff, string $day): ?stdClass
    {
        return DB::table('platform_staff_attendance')->where('staff_user_id', $staff->id)
            ->where('work_date', $day)->first();
    }

    private function transition(stdClass $row, User $actor, string $status, int $revision): void
    {
        abort_unless($row->status === 'pending' && (int) $row->revision === $revision, 409);
        $updated = DB::table('platform_staff_leave_requests')->where('id', $row->id)
            ->where('status', 'pending')->where('revision', $revision)->update([
                'status' => $status,
                'revision' => $revision + 1,
                'updated_at' => now(),
            ]);
        abort_unless($updated === 1, 409);
        $this->recordEvent((int) $row->id, $actor, $status, $revision + 1);
    }

    private function recordEvent(int $id, User $actor, string $status, int $revision): void
    {
        DB::table('platform_staff_leave_events')->insert([
            'leave_request_id' => $id,
            'actor_id' => $actor->id,
            'status' => $status,
            'revision' => $revision,
            'created_at' => now(),
        ]);
    }

    private function requireDate(string $value): void
    {
        abort_unless(preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) === 1, 422);
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        abort_unless($date !== false && $date->format('Y-m-d') === $value, 422);
    }
}
