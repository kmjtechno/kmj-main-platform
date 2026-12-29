<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Support\SupportCaseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

final class SupportCaseController
{
    public function __construct(private readonly SupportCaseService $cases) {}

    private function actor(Request $request): User
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        return $actor;
    }

    private function portal(Request $request): string
    {
        return match (true) {
            $request->routeIs('support.owner.*') => 'owner',
            $request->routeIs('support.staff.*') => 'staff',
            default => 'buyer',
        };
    }

    /** @param array<string, mixed> $data */
    private function page(Request $request, string $portal, array $data): Response
    {
        Inertia::encryptHistory();
        $response = Inertia::render($portal === 'owner' ? 'operator-support-cases' : 'support-cases', $data)->toResponse($request);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }

    public function index(Request $request, ?string $caseId = null): Response
    {
        $actor = $this->actor($request);
        $portal = $this->portal($request);
        $this->cases->requirePortal($actor, $portal);
        $selected = $caseId === null ? null : $this->cases->portalView($actor, $caseId, $portal);

        return $this->page($request, $portal, [
            'portal' => $portal, 'cases' => $this->cases->portalCases($actor, $portal),
            'selected' => $selected, 'order' => null, 'requestKey' => null,
            'assignees' => $portal === 'owner' && $selected !== null ? $this->cases->assignees($actor) : [],
        ]);
    }

    public function openForm(Request $request, string $orderId): Response
    {
        $actor = $this->actor($request);
        $order = $this->cases->buyerOrder($actor, $orderId);

        return $this->page($request, 'buyer', [
            'portal' => 'buyer', 'cases' => $this->cases->portalCases($actor, 'buyer'),
            'selected' => null, 'order' => $order, 'requestKey' => (string) Str::uuid(), 'assignees' => [],
        ]);
    }

    public function open(Request $request, string $orderId): RedirectResponse
    {
        $actor = $this->actor($request);
        $this->cases->buyerOrder($actor, $orderId);
        $request->validate(['case_id' => ['required', 'uuid'], 'summary' => ['required', 'string', 'max:1500']]);
        $id = $this->cases->open($actor, $request->string('case_id')->toString(), $orderId, $request->string('summary')->toString());

        return to_route('support.buyer.index', ['caseId' => $id]);
    }

    public function assign(Request $request, string $caseId): RedirectResponse
    {
        $actor = $this->actor($request);
        $this->cases->requirePortal($actor, 'owner');
        $request->validate(['revision' => ['required', 'integer', 'min:1'], 'assignee_id' => ['required', 'integer', 'min:1']]);
        $this->cases->assign($actor, $caseId, $request->integer('revision'), $request->integer('assignee_id'));

        return to_route('support.owner.index', ['caseId' => $caseId]);
    }

    public function transition(Request $request, string $caseId): RedirectResponse
    {
        $actor = $this->actor($request);
        $portal = $this->portal($request);
        $this->cases->portalView($actor, $caseId, $portal);
        $request->validate(['revision' => ['required', 'integer', 'min:1'], 'action' => ['required', 'in:escalate,close']]);
        $this->cases->transition($actor, $caseId, $request->integer('revision'), $request->string('action')->toString());

        return $portal === 'owner'
            ? to_route('support.owner.index', ['caseId' => $caseId])
            : to_route('support.staff.index');
    }
}
