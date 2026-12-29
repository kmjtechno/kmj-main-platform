<?php

declare(strict_types=1);

namespace App\Services\Staff;

use App\Models\User;
use App\Services\PlatformOwnerAccess;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Recorded statements only, not payroll execution, tax advice, payment
 * instructions, or financial capabilities. Published statements are immutable.
 */
final class StaffPayslips
{
    private const MAX_MINOR = 100_000_000;

    public function __construct(
        private readonly StaffDirectory $directory,
        private readonly PlatformOwnerAccess $owner,
    ) {}

    public function createDraft(User $actor, int $staffId, string $period, int $gross, int $deduction): int
    {
        return DB::transaction(function () use ($actor, $staffId, $period, $gross, $deduction): int {
            $owner = $this->lockOwner($actor);
            abort_unless(preg_match('/^(?:20[0-9]{2})-(?:0[1-9]|1[0-2])$/D', $period) === 1
                && $period <= now('Asia/Kolkata')->format('Y-m'), 422);
            abort_unless($gross >= 0 && $gross <= self::MAX_MINOR && $deduction >= 0 && $deduction <= $gross, 422);
            $staff = $this->lockStaff($staffId);
            abort_if(DB::table('platform_staff_pay_statements')->where('staff_user_id', $staff->id)
                ->where('period', $period)->exists(), 409);

            return DB::table('platform_staff_pay_statements')->insertGetId([
                'staff_user_id' => $staff->id,
                'period' => $period,
                'gross_minor' => $gross,
                'deduction_minor' => $deduction,
                'status' => 'draft',
                'revision' => 1,
                'created_by' => $owner->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, 3);
    }

    public function publish(User $actor, int $statementId, int $revision): void
    {
        DB::transaction(function () use ($actor, $statementId, $revision): void {
            $owner = $this->lockOwner($actor);
            $identity = DB::table('platform_staff_pay_statements')->where('id', $statementId)->first(['staff_user_id']);
            abort_if($identity === null, 404);
            $staff = $this->lockStaff((int) $identity->staff_user_id);
            $row = DB::table('platform_staff_pay_statements')->where('id', $statementId)
                ->where('staff_user_id', $staff->id)->lockForUpdate()->first();
            abort_if($row === null, 404);
            abort_unless($row->status === 'draft' && (int) $row->revision === $revision, 409);

            $count = DB::table('platform_staff_pay_statements')->where('id', $statementId)
                ->where('status', 'draft')->where('revision', $revision)->update([
                    'status' => 'published',
                    'revision' => $revision + 1,
                    'published_by' => $owner->id,
                    'published_at' => now(),
                    'updated_at' => now(),
                ]);
            abort_unless($count === 1, 409);
        }, 3);
    }

    /** @return list<array{id:int,period:string,currency:string,gross_minor:int,deduction_minor:int,net_minor:int}> */
    public function ownPublished(User $actor): array
    {
        return DB::transaction(function () use ($actor): array {
            $staff = $this->lockStaff((int) $actor->id);
            $rows = DB::table('platform_staff_pay_statements')->where('staff_user_id', $staff->id)
                ->where('status', 'published')->whereNotNull('published_at')->whereNotNull('published_by')
                ->orderByDesc('period')->limit(100)->get();

            $statements = [];
            foreach ($rows as $row) {
                $statements[] = $this->statement($row);
            }

            return $statements;
        }, 3);
    }

    /** @return array{id:int,period:string,currency:string,gross_minor:int,deduction_minor:int,net_minor:int} */
    public function ownStatement(User $actor, int $statementId): array
    {
        return DB::transaction(function () use ($actor, $statementId): array {
            $staff = $this->lockStaff((int) $actor->id);
            $row = DB::table('platform_staff_pay_statements')->where('staff_user_id', $staff->id)
                ->where('id', $statementId)->where('status', 'published')
                ->whereNotNull('published_at')->whereNotNull('published_by')->first();
            abort_if($row === null, 404);

            return $this->statement($row);
        }, 3);
    }

    /**
     * @return array{staff:list<array{id:int,name:string}>,statements:list<array{id:int,period:string,currency:string,gross_minor:int,deduction_minor:int,net_minor:int,staff_user_id:int,staff_name:string,status:string,revision:int}>,current_period:string}
     */
    public function ownerWorkspace(User $actor): array
    {
        return DB::transaction(function () use ($actor): array {
            $this->lockOwner($actor);
            $staff = [];
            $candidates = User::query()->whereIn('id', DB::table('platform_staff_members')
                ->where('status', 'active')->where('expires_at', '>', now())->select('user_id'))
                ->orderBy('id')->limit(100)->get();
            foreach ($candidates as $candidate) {
                if ($this->directory->active($candidate)) {
                    $staff[] = ['id' => (int) $candidate->id, 'name' => (string) $candidate->name];
                }
            }

            $statements = [];
            $rows = DB::table('platform_staff_pay_statements as s')
                ->join('users as u', 'u.id', '=', 's.staff_user_id')
                ->orderByDesc('s.id')->limit(100)
                ->get(['s.*', 'u.name as staff_name']);
            foreach ($rows as $row) {
                $statements[] = $this->statement($row) + [
                    'staff_user_id' => (int) $row->staff_user_id,
                    'staff_name' => (string) $row->staff_name,
                    'status' => (string) $row->status,
                    'revision' => (int) $row->revision,
                ];
            }

            return ['staff' => $staff, 'statements' => $statements,
                'current_period' => now('Asia/Kolkata')->format('Y-m')];
        }, 3);
    }

    private function lockOwner(User $actor): User
    {
        $owner = User::query()->lockForUpdate()->findOrFail((int) $actor->id);
        $this->owner->require($owner);

        return $owner;
    }

    private function lockStaff(int $staffId): User
    {
        $staff = User::query()->lockForUpdate()->findOrFail($staffId);
        abort_unless($this->directory->active($staff), 403);

        return $staff;
    }

    /** @return array{id:int,period:string,currency:string,gross_minor:int,deduction_minor:int,net_minor:int} */
    private function statement(stdClass $row): array
    {
        return [
            'id' => (int) $row->id,
            'period' => (string) $row->period,
            'currency' => 'INR',
            'gross_minor' => (int) $row->gross_minor,
            'deduction_minor' => (int) $row->deduction_minor,
            'net_minor' => (int) $row->gross_minor - (int) $row->deduction_minor,
        ];
    }
}
