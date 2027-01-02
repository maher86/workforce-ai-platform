<?php

namespace App\Http\Controllers;

use App\Modules\Identity\EmployeeContext;
use App\Modules\Identity\Membership;
use App\Modules\Identity\TenantAccess;
use App\Modules\Reporting\Attendance;
use App\Modules\Reporting\AttendanceSession;
use App\Modules\Reporting\ReportActivity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AttendanceController extends Controller
{
    public function index(Request $request, int $tenant, TenantAccess $access, Attendance $attendance): Response
    {
        $access->manageTeam($request->user(), $tenant);
        $data = $request->validate(['date' => 'sometimes|date_format:Y-m-d']);
        $day = $data['date'] ?? now(ReportActivity::ZONE)->toDateString();
        $sessions = AttendanceSession::query()->where('tenant_id', $tenant)->where('work_date', $day)->orderBy('id')->get();
        $employees = Membership::query()->where('tenant_id', $tenant)->where('role', 'employee')->where(fn ($q) => $q->where('active', true)->orWhereIn('id', $sessions->pluck('membership_id')))->orderBy('id')->paginate(30);

        return Inertia::render('company/attendance', ['tenantId' => $tenant, 'date' => $day, 'schedule' => $attendance->schedule($tenant), 'employees' => $employees->through(fn (Membership $member) => ['id' => $member->id, 'name' => $member->display_name, 'phone' => $member->phone, 'sessions' => $sessions->where('membership_id', $member->id)->values()->map(fn ($s) => ['id' => $s->id, 'in' => $s->clocked_in_at->toIso8601String(), 'out' => $s->clocked_out_at?->toIso8601String(), 'late_minutes' => $s->late_minutes, 'seconds' => $s->clocked_out_at ? (int) $s->clocked_in_at->diffInSeconds($s->clocked_out_at) : null])])->withQueryString()]);
    }

    public function schedule(Request $request, int $tenant, Attendance $attendance): RedirectResponse
    {
        $attendance->saveSchedule($request->user(), $tenant, $request->only(['days', 'starts_at', 'ends_at', 'grace_minutes']));

        return back(303)->with('schedule_saved', true);
    }

    public function clock(Request $request, EmployeeContext $context, Attendance $attendance): RedirectResponse
    {
        $member = $context->resolve($request->user(), (int) $request->session()->get('employee_device_id'));
        $data = $request->validate(['action' => 'required|in:in,out', 'key' => 'required|uuid']);
        $attendance->clock($member, $data['action'], $data['key']);

        return redirect('/employee', 303);
    }

    public function correct(Request $request, int $tenant, int $session, Attendance $attendance): RedirectResponse
    {
        $attendance->correct($request->user(), $tenant, $session, $request->only(['clocked_in_at', 'clocked_out_at', 'reason']));

        return back(303);
    }
}
