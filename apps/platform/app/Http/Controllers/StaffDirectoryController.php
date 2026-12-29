<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\PlatformOwnerAccess;
use App\Services\Staff\StaffDirectory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

final class StaffDirectoryController
{
    public function __construct(
        private readonly PlatformOwnerAccess $owner,
        private readonly StaffDirectory $directory,
    ) {}

    private function actor(Request $request): User
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        return $actor;
    }

    /** @param array<string, mixed> $data */
    private function page(Request $request, string $name, array $data): Response
    {
        Inertia::encryptHistory();
        $response = Inertia::render($name, $data)->toResponse($request);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }

    public function index(Request $request): Response
    {
        $this->owner->require($this->actor($request));
        $request->validate(['q' => ['nullable', 'string', 'max:80']]);
        $query = trim($request->string('q')->toString());
        $members = DB::table('platform_staff_members as m')->join('users as u', 'u.id', '=', 'm.user_id')
            ->select(['m.user_id', 'm.department', 'm.revision', 'u.name', 'u.email'])
            ->selectRaw("CASE WHEN m.status <> 'revoked' AND m.expires_at <= ? THEN 'expired' ELSE m.status END AS status", [now()])
            ->selectRaw('m.expires_at AS expiry');
        if ($query !== '') {
            $members->where(function ($builder) use ($query): void {
                $builder->where('u.email', $query)->orWhere('m.department', $query)->orWhere('u.name', $query);
            });
        }

        $rows = $members->orderByDesc('m.updated_at')->orderBy('m.user_id')->simplePaginate(25)->withQueryString();
        foreach ($rows->items() as $item) {
            $item->expiry = \Illuminate\Support\Carbon::parse($item->expiry)->timezone('Asia/Kolkata')->format('d/m/Y H:i');
        }
        $events = DB::table('platform_staff_events as e')
            ->join('users as actor', 'actor.id', '=', 'e.actor_id')
            ->join('users as subject', 'subject.id', '=', 'e.user_id')
            ->orderByDesc('e.id')->limit(25)
            ->get(['e.id', 'e.action', 'e.department', 'e.revision', 'e.created_at', 'actor.name as actor', 'subject.name as subject']);

        foreach ($events as $event) {
            $event->created_at = \Illuminate\Support\Carbon::parse($event->created_at)->timezone('Asia/Kolkata')->format('d/m/Y H:i');
        }

        return $this->page($request, 'operator-staff', ['members' => $rows, 'events' => $events, 'query' => $query]);
    }

    public function manage(Request $request): RedirectResponse
    {
        $actor = $this->actor($request);
        $this->owner->require($actor);
        $request->validate([
            'action' => ['required', 'in:invite,suspend,resume,revoke'],
            'revision' => ['required', 'integer', 'min:0'],
            'email' => ['required_if:action,invite', 'nullable', 'email', 'max:255'],
            'user_id' => ['required_unless:action,invite', 'nullable', 'integer', 'min:1'],
            'department' => ['required_if:action,invite', 'nullable', 'string', 'max:80'],
            'days' => ['required_if:action,invite', 'nullable', 'integer', 'min:1', 'max:365'],
        ]);
        $action = $request->string('action')->toString();
        $id = $request->integer('user_id');
        if ($action === 'invite') {
            $target = User::query()->where('email', $request->string('email')->toString())->first();
            if ($target === null || ! $this->directory->eligible($target)) {
                return back()->withErrors(['email' => 'Choose a verified internal account without a customer profile.']);
            }
            $id = $target->id;
        }
        $this->directory->change($actor, $id, $request->integer('revision'), $action,
            $request->string('department')->toString(), $request->integer('days'));

        return to_route('operator.staff');
    }

    public function membership(Request $request): Response
    {
        $actor = $this->actor($request);
        abort_unless($this->directory->eligible($actor), 403);
        $row = DB::table('platform_staff_members')->where('user_id', $actor->id)->first();
        abort_if($row === null || ! in_array($row->status, ['invited', 'active'], true)
            || now()->greaterThanOrEqualTo($row->expires_at), 403);
        abort_if($row->status === 'active' && ! $this->directory->active($actor), 403);

        return $this->page($request, 'staff-membership', [
            'department' => $row->department, 'revision' => $row->revision,
            'status' => $row->status, 'passkey' => $actor->passkeys()->exists(),
        ]);
    }

    public function accept(Request $request): RedirectResponse
    {
        $actor = $this->actor($request);
        $request->validate(['revision' => ['required', 'integer', 'min:1']]);
        $this->directory->change($actor, $actor->id, $request->integer('revision'), 'accept');

        return to_route('staff.membership');
    }
}
