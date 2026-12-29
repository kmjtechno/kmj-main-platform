<?php

declare(strict_types=1);

namespace App\Services\Support;

use App\Models\User;
use App\Services\PlatformOwnerAccess;
use App\Services\Staff\StaffDirectory;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use KMJ\MainPlatform\Organizations\Services\OrganizationCapabilityContext;
use stdClass;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Backend-only case lifecycle. A case assignment is an explicit,
 * revision-bound delegation to one active internal staff member.
 * No change to customer roles, commerce, mail or general staff authority.
 */
final class SupportCaseService
{
    public function __construct(
        private readonly PlatformOwnerAccess $owner,
        private readonly StaffDirectory $staff,
        private readonly OrganizationCapabilityContext $organizations,
    ) {}

    public function open(User $actor, string $caseId, string $orderId, string $summary): string
    {
        $summary = trim($summary);
        $caseId = strtolower($caseId);
        $orderId = strtolower($orderId);
        abort_unless(Str::isUuid($caseId) && Str::isUuid($orderId)
            && $summary !== '' && mb_strlen($summary) <= 1500, 422);

        try {
            return DB::transaction(function () use ($actor, $caseId, $orderId, $summary): string {
                $order = $this->order($orderId);
                $buyer = $this->currentUser($actor->id);
                abort_unless($this->buyerCanRead($buyer, $order), 404);
                $existing = DB::table('platform_support_cases')->where('id', $caseId)->first();
                if ($existing !== null) {
                    abort_unless($existing->order_id === $orderId
                        && $existing->organization_id === $order->organization_id
                        && (int) $existing->requester_user_id === $buyer->id, 404);
                    abort_unless(Crypt::decryptString($existing->encrypted_summary) === $summary, 409);

                    return $caseId;
                }

                $now = now();
                DB::table('platform_support_cases')->insert([
                    'id' => $caseId, 'organization_id' => $order->organization_id,
                    'order_id' => $orderId, 'requester_user_id' => $buyer->id,
                    'encrypted_summary' => Crypt::encryptString($summary),
                    'status' => 'open', 'revision' => 1, 'created_at' => $now, 'updated_at' => $now,
                ]);
                $this->event($caseId, $buyer->id, 'open', null, 'open', 1, null);

                return $caseId;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            // A collision from a different concurrent order is never accepted.
            abort(409);
        }
    }

    /** @return array<string, mixed> */
    public function view(User $actor, string $caseId): array
    {
        return DB::transaction(function () use ($actor, $caseId): array {
            $case = $this->case($caseId);
            $order = $this->scopedOrder($case);
            $user = $this->currentUser($actor->id);
            $isOwner = $this->owner->allows($user);
            abort_unless($isOwner || $this->buyerCanRead($user, $order) || $this->assigned($user, $case), 404);

            $columns = ['action', 'from_status', 'to_status', 'revision', 'created_at'];
            if ($isOwner) {
                $columns = [...$columns, 'actor_id', 'assignee_user_id'];
            }

            return [
                'id' => $case->id, 'organization_id' => $case->organization_id,
                'order_id' => $case->order_id, 'status' => $case->status,
                'revision' => (int) $case->revision,
                'summary' => Crypt::decryptString($case->encrypted_summary),
                'product_id' => $order->product_id, 'order_status' => $order->status,
                'history' => DB::table('platform_support_case_events')->where('case_id', $caseId)
                    ->orderByDesc('revision')->limit(100)->get($columns)->all(),
            ];
        }, 3);
    }

    public function assign(User $actor, string $caseId, int $revision, int $assigneeId): void
    {
        // Deny unprivileged callers before resolving case identifiers.
        $this->owner->require(User::query()->findOrFail($actor->id));
        DB::transaction(function () use ($actor, $caseId, $revision, $assigneeId): void {
            $case = $this->case($caseId);
            $this->scopedOrder($case);
            $owner = $this->currentUser($actor->id);
            $this->owner->require($owner);
            abort_unless((int) $case->revision === $revision && $case->status !== 'closed', 409);
            $assignee = $this->currentUser($assigneeId);
            $member = $this->activeMember($assignee);
            abort_if($member === null, 422);

            $this->change($case, $owner->id, 'assign', 'assigned', $assignee->id, (int) $member->revision);
        }, 3);
    }

    public function transition(User $actor, string $caseId, int $revision, string $action): void
    {
        abort_unless(in_array($action, ['escalate', 'close'], true), 422);
        DB::transaction(function () use ($actor, $caseId, $revision, $action): void {
            $case = $this->case($caseId);
            $this->scopedOrder($case);
            $user = $this->currentUser($actor->id);
            $owner = $this->owner->allows($user);
            abort_unless($owner || ($case->status === 'assigned' && $this->assigned($user, $case)), 404);
            abort_unless((int) $case->revision === $revision && $case->status !== 'closed', 409);

            if ($action === 'escalate') {
                abort_unless($case->status === 'assigned', 409);
                // Forward to the owner; previous delegation is withdrawn.
                $this->change($case, $user->id, 'escalate', 'escalated', null, null);

                return;
            }

            $this->change($case, $user->id, 'close', 'closed', null, null);
        }, 3);
    }

    /** @return array{id: string, status: string} */
    public function buyerOrder(User $actor, string $orderId): array
    {
        return DB::transaction(function () use ($actor, $orderId): array {
            $order = $this->order($orderId);
            $buyer = $this->currentUser($actor->id);
            abort_unless($this->buyerCanRead($buyer, $order), 404);

            return ['id' => (string) $order->id, 'status' => (string) $order->status];
        }, 3);
    }

    public function requirePortal(User $actor, string $portal): void
    {
        $user = User::query()->findOrFail((int) $actor->id);
        abort_unless(match ($portal) {
            'owner' => $this->owner->allows($user),
            'staff' => $this->staff->active($user),
            'buyer' => $user->hasVerifiedEmail(),
            default => false,
        }, 403);
    }

    /** @return array<string, mixed> */
    public function portalView(User $actor, string $caseId, string $portal): array
    {
        $this->requirePortal($actor, $portal);

        return DB::transaction(function () use ($actor, $caseId, $portal): array {
            $case = $this->case($caseId);
            $order = $this->scopedOrder($case);
            $user = $this->currentUser($actor->id);
            abort_unless($this->portalAllows($user, $case, $order, $portal), 404);

            // The existing service remains the authority for detail and audit visibility.
            $data = $this->view($user, $caseId);
            if ($portal === 'owner') {
                $data['assignee_user_id'] = $case->assignee_user_id === null ? null : (int) $case->assignee_user_id;
            } else {
                // A buyer who is also the platform owner should not receive owner history here.
                $data['history'] = DB::table('platform_support_case_events')->where('case_id', $caseId)
                    ->orderByDesc('revision')->limit(100)->get(['action', 'from_status', 'to_status', 'revision', 'created_at'])->all();
            }

            return $data;
        }, 3);
    }

    /** @return array{data: list<array{id: string, order_id: string, status: string}>, next_page_url: ?string, prev_page_url: ?string} */
    public function portalCases(User $actor, string $portal): array
    {
        $this->requirePortal($actor, $portal);
        $query = DB::table('platform_support_cases');
        if ($portal === 'buyer') {
            $query->where('requester_user_id', $actor->id);
        } elseif ($portal === 'staff') {
            $query->where('assignee_user_id', $actor->id)->where('status', 'assigned');
        }
        $rows = $query->orderByDesc('updated_at')->orderBy('id')->simplePaginate(25, ['id']);
        $data = [];
        foreach ($rows->items() as $row) {
            // These are candidate identifiers only. Recheck current scope before projecting.
            try {
                $item = DB::transaction(function () use ($actor, $portal, $row): array {
                    $case = $this->case((string) $row->id);
                    $order = $this->scopedOrder($case);
                    $user = $this->currentUser($actor->id);
                    abort_unless($this->portalAllows($user, $case, $order, $portal), 404);

                    return ['id' => (string) $case->id, 'order_id' => (string) $case->order_id, 'status' => (string) $case->status];
                }, 3);
                $data[] = $item;
            } catch (HttpExceptionInterface $error) {
                if ($error->getStatusCode() !== 404) {
                    throw $error;
                }
            }
        }

        return ['data' => $data, 'next_page_url' => $rows->nextPageUrl(), 'prev_page_url' => $rows->previousPageUrl()];
    }

    /** @return list<array{id: int, name: string, department: string}> */
    public function assignees(User $actor): array
    {
        $this->requirePortal($actor, 'owner');
        $members = DB::table('platform_staff_members')->where('status', 'active')
            ->where('expires_at', '>', now())->orderBy('user_id')->limit(100)->get(['user_id', 'department']);
        $data = [];
        foreach ($members as $member) {
            $user = User::query()->find((int) $member->user_id);
            if ($user !== null && $this->staff->active($user)) {
                $data[] = ['id' => $user->id, 'name' => $user->name, 'department' => (string) $member->department];
            }
        }

        return $data;
    }

    private function portalAllows(User $user, stdClass $case, stdClass $order, string $portal): bool
    {
        return match ($portal) {
            'owner' => $this->owner->allows($user),
            'staff' => $this->assigned($user, $case),
            'buyer' => $this->buyerCanRead($user, $order),
            default => false,
        };
    }

    private function currentUser(int $id): User
    {
        return User::query()->lockForUpdate()->findOrFail($id);
    }

    private function order(string $id): stdClass
    {
        abort_unless(Str::isUuid($id), 404);
        $order = DB::table('commerce_orders')->where('id', $id)->lockForUpdate()
            ->first(['id', 'organization_id', 'requester_user_id', 'product_id', 'status']);
        abort_if($order === null, 404);

        return $order;
    }

    private function case(string $id): stdClass
    {
        abort_unless(Str::isUuid($id), 404);
        $case = DB::table('platform_support_cases')->where('id', $id)->lockForUpdate()->first();
        abort_if($case === null, 404);

        return $case;
    }

    private function scopedOrder(stdClass $case): stdClass
    {
        $order = $this->order($case->order_id);
        abort_unless($case->organization_id === $order->organization_id
            && (int) $case->requester_user_id === (int) $order->requester_user_id, 404);

        return $order;
    }

    private function buyerCanRead(User $user, stdClass $order): bool
    {
        return $user->hasVerifiedEmail() && $user->id === (int) $order->requester_user_id
            && $this->organizations->allows($user->id, $order->organization_id, 'commerce.purchase');
    }

    private function activeMember(User $user): ?stdClass
    {
        $member = DB::table('platform_staff_members')->where('user_id', $user->id)->lockForUpdate()->first();

        return $member !== null && $this->staff->active($user) ? $member : null;
    }

    private function assigned(User $user, stdClass $case): bool
    {
        if ($case->status !== 'assigned' || (int) $case->assignee_user_id !== $user->id) {
            return false;
        }

        $member = $this->activeMember($user);

        // Revocation, suspension and re-invitation never revive an old delegation.
        return $member !== null && (int) $member->revision === (int) $case->assignee_revision;
    }

    private function change(stdClass $case, int $actorId, string $action, string $status, ?int $assigneeId, ?int $assigneeRevision): void
    {
        $revision = (int) $case->revision + 1;
        $changed = DB::table('platform_support_cases')->where('id', $case->id)
            ->where('revision', $case->revision)->update([
                'status' => $status, 'revision' => $revision, 'updated_at' => now(),
                'assignee_user_id' => $assigneeId, 'assignee_revision' => $assigneeRevision,
            ]);
        abort_unless($changed === 1, 409);
        $this->event($case->id, $actorId, $action, $case->status, $status, $revision, $assigneeId);
    }

    private function event(string $caseId, int $actorId, string $action, ?string $from, string $to, int $revision, ?int $assigneeId): void
    {
        DB::table('platform_support_case_events')->insert([
            'case_id' => $caseId, 'actor_id' => $actorId, 'action' => $action,
            'from_status' => $from, 'to_status' => $to, 'revision' => $revision,
            'assignee_user_id' => $assigneeId, 'created_at' => now(),
        ]);
    }
}
