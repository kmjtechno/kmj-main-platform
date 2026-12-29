<?php

declare(strict_types=1);

namespace App\Services\Staff;

use App\Models\User;
use App\Services\PlatformOwnerAccess;
use Illuminate\Support\Facades\DB;

/**
 * Internal membership only. Neither customer roles nor mailbox and billing
 * permissions are granted here. Expiry is evaluated on every staff read.
 */
final class StaffDirectory
{
    public function __construct(private readonly PlatformOwnerAccess $owner) {}

    public function eligible(User $user): bool
    {
        return ! (bool) $user->getAttribute('is_platform_owner')
            && $user->hasVerifiedEmail()
            && ! $user->customerProfile()->exists();
    }

    public function active(User $user): bool
    {
        return $this->eligible($user) && $user->passkeys()->exists()
            && DB::table('platform_staff_members')->where('user_id', $user->id)
                ->where('status', 'active')->where('expires_at', '>', now())->exists();
    }

    public function change(User $actor, int $target, int $revision, string $action, string $department = '', int $days = 0): void
    {
        DB::transaction(function () use ($actor, $target, $revision, $action, $department, $days): void {
            if ($action === 'accept') {
                abort_unless($actor->id === $target, 403);
            } else {
                $this->owner->require($actor);
                abort_if($actor->id === $target, 403);
            }

            $person = User::query()->lockForUpdate()->findOrFail($target);
            $current = DB::table('platform_staff_members')->where('user_id', $target)->lockForUpdate()->first();
            abort_unless((int) ($current->revision ?? 0) === $revision, 409);

            $now = now();
            $from = $current?->status;
            if ($current !== null && $from !== 'revoked' && $now->greaterThanOrEqualTo($current->expires_at)) {
                $from = 'expired';
            }
            if ($action === 'invite') {
                abort_unless($this->eligible($person), 422);
                abort_unless(in_array($from, [null, 'expired', 'revoked'], true), 409);
                abort_unless(trim($department) !== '' && mb_strlen($department) <= 80 && $days >= 1 && $days <= 365, 422);
                $to = 'invited';
                $unit = trim($department);
                $expires = $now->copy()->addDays($days);
            } else {
                abort_if($current === null, 409);
                $unit = $current->department;
                $expires = $current->expires_at;
                $to = match (true) {
                    $action === 'accept' && $from === 'invited' => 'active',
                    $action === 'suspend' && $from === 'active' => 'suspended',
                    $action === 'resume' && $from === 'suspended' => 'active',
                    $action === 'revoke' && in_array($from, ['invited', 'active', 'suspended', 'expired'], true) => 'revoked',
                    default => abort(409),
                };
                if ($to === 'active') {
                    abort_unless($this->eligible($person) && $person->passkeys()->exists(), 403);
                }
            }

            $record = [
                'department' => $unit, 'status' => $to, 'revision' => $revision + 1,
                'expires_at' => $expires, 'updated_at' => $now,
            ];
            if ($current === null) {
                DB::table('platform_staff_members')->insert($record + ['user_id' => $target, 'created_at' => $now]);
            } else {
                $count = DB::table('platform_staff_members')->where('user_id', $target)
                    ->where('revision', $revision)->update($record);
                abort_unless($count === 1, 409);
            }

            DB::table('platform_staff_events')->insert([
                'user_id' => $target, 'actor_id' => $actor->id, 'action' => $action,
                'from_status' => $from, 'to_status' => $to, 'revision' => $revision + 1,
                'department' => $unit, 'expires_at' => $expires, 'created_at' => $now,
            ]);
        }, 3);
    }
}
