<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Staff\WorkforceAttendance;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use stdClass;
use Symfony\Component\HttpFoundation\Response;

final class WorkforceAttendanceController
{
    public function __construct(private readonly WorkforceAttendance $workforce) {}

    private function actor(Request $request): User
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        return $actor;
    }

    /** @param array<string, mixed> $props */
    private function page(Request $request, string $component, array $props): Response
    {
        Inertia::encryptHistory();
        $response = Inertia::render($component, $props)->toResponse($request);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }

    /** @return array<string, int|string|null> */
    private function attendanceRow(stdClass $row): array
    {
        return [
            'work_date' => Carbon::parse((string) $row->work_date)->format('d/m/Y'),
            'checked_in_at' => Carbon::parse((string) $row->checked_in_at)->timezone('Asia/Kolkata')->format('d/m/Y H:i'),
            'checked_out_at' => $row->checked_out_at === null ? null : Carbon::parse((string) $row->checked_out_at)->timezone('Asia/Kolkata')->format('d/m/Y H:i'),
            'revision' => (int) $row->revision,
        ];
    }

    /** @return array<string, int|string> */
    private function leaveRow(stdClass $row): array
    {
        return [
            'id' => (int) $row->id,
            'starts_on' => Carbon::parse((string) $row->starts_on)->format('d/m/Y'),
            'ends_on' => Carbon::parse((string) $row->ends_on)->format('d/m/Y'),
            'status' => (string) $row->status,
            'revision' => (int) $row->revision,
        ];
    }

    public function personal(Request $request): Response
    {
        $records = $this->workforce->personalRecords($this->actor($request));

        return $this->page($request, 'staff-workforce', [
            'calendar_day' => now('Asia/Kolkata')->format('d/m/Y'),
            'today' => $records['today'] === null ? null : $this->attendanceRow($records['today']),
            'attendance' => array_map($this->attendanceRow(...), $records['attendance']),
            'leaves' => array_map($this->leaveRow(...), $records['leaves']),
        ]);
    }

    public function queue(Request $request): Response
    {
        $rows = $this->workforce->pendingReview($this->actor($request));

        return $this->page($request, 'operator-workforce', [
            'queue' => array_map(fn (stdClass $row): array => $this->leaveRow($row) + [
                'staff_name' => (string) $row->staff_name,
            ], $rows),
        ]);
    }

    public function checkIn(Request $request): RedirectResponse
    {
        $this->workforce->checkIn($this->actor($request));

        return to_route('staff.workforce');
    }

    public function checkOut(Request $request): RedirectResponse
    {
        $request->validate(['revision' => ['required', 'integer', 'min:1']]);
        $this->workforce->checkOut($this->actor($request), $request->integer('revision'));

        return to_route('staff.workforce');
    }

    public function requestLeave(Request $request): RedirectResponse
    {
        $request->validate([
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d'],
        ]);
        $this->workforce->requestLeave($this->actor($request), $request->string('starts_on')->toString(), $request->string('ends_on')->toString());

        return to_route('staff.workforce');
    }

    public function cancelLeave(Request $request, int $leave): RedirectResponse
    {
        $request->validate(['revision' => ['required', 'integer', 'min:1']]);
        $this->workforce->cancelLeave($this->actor($request), $leave, $request->integer('revision'));

        return to_route('staff.workforce');
    }

    public function reviewLeave(Request $request, int $leave): RedirectResponse
    {
        $request->validate([
            'revision' => ['required', 'integer', 'min:1'],
            'decision' => ['required', 'in:approved,rejected'],
        ]);
        $this->workforce->reviewLeave($this->actor($request), $leave, $request->integer('revision'), $request->string('decision')->toString());

        return to_route('operator.staff.workforce');
    }
}
