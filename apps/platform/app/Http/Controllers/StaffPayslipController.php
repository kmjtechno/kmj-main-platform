<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\PlatformOwnerAccess;
use App\Services\Staff\PayslipStatementPdf;
use App\Services\Staff\StaffPayslips;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

final class StaffPayslipController
{
    public function __construct(
        private readonly StaffPayslips $payslips,
        private readonly PlatformOwnerAccess $owner,
    ) {}

    private function actor(Request $request): User
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        return $actor;
    }

    private function privateResponse(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }

    public function ownerWorkspace(Request $request): Response
    {
        $data = $this->payslips->ownerWorkspace($this->actor($request));
        Inertia::encryptHistory();

        return $this->privateResponse(Inertia::render('operator-payroll', $data)->toResponse($request));
    }

    public function staffWorkspace(Request $request): Response
    {
        $statements = $this->payslips->ownPublished($this->actor($request));
        Inertia::encryptHistory();

        return $this->privateResponse(Inertia::render('staff-payslips', ['statements' => $statements])->toResponse($request));
    }

    public function createWorkspaceDraft(Request $request): Response
    {
        $this->create($request);

        return $this->privateResponse(to_route('operator.payroll.workspace', [], 303));
    }

    public function publishWorkspaceDraft(Request $request, int $statement): Response
    {
        $this->publish($request, $statement);

        return $this->privateResponse(to_route('operator.payroll.workspace', [], 303));
    }

    public function create(Request $request): Response
    {
        $actor = $this->actor($request);
        $this->owner->require($actor);
        $request->validate([
            'staff_user_id' => ['required', 'integer', 'min:1'],
            'period' => ['required', 'date_format:Y-m'],
            'gross_minor' => ['required', 'integer', 'min:0', 'max:100000000'],
            'deduction_minor' => ['required', 'integer', 'min:0', 'max:100000000'],
        ]);
        $id = $this->payslips->createDraft($actor, $request->integer('staff_user_id'),
            $request->string('period')->toString(), $request->integer('gross_minor'), $request->integer('deduction_minor'));

        return $this->privateResponse(new JsonResponse(['id' => $id, 'status' => 'draft', 'revision' => 1], 201));
    }

    public function publish(Request $request, int $statement): Response
    {
        $actor = $this->actor($request);
        $this->owner->require($actor);
        $request->validate(['revision' => ['required', 'integer', 'min:1']]);
        $this->payslips->publish($actor, $statement, $request->integer('revision'));

        return $this->privateResponse(new JsonResponse(['status' => 'published']));
    }

    public function index(Request $request): Response
    {
        return $this->privateResponse(new JsonResponse(['statements' => $this->payslips->ownPublished($this->actor($request))]));
    }

    public function show(Request $request, int $statement): Response
    {
        return $this->privateResponse(new JsonResponse($this->payslips->ownStatement($this->actor($request), $statement)));
    }

    public function download(Request $request, int $statement, PayslipStatementPdf $pdf): Response
    {
        $data = $this->payslips->ownStatement($this->actor($request), $statement);

        return $this->privateResponse(response($pdf->render($data), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="payslip-'.$data['period'].'.pdf"',
        ]));
    }
}
