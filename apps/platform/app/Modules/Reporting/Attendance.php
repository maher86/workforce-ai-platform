<?php

namespace App\Modules\Reporting;

use App\Models\User;
use App\Modules\Audit\Audit;
use App\Modules\Identity\Membership;
use App\Modules\Identity\Tenant;
use App\Modules\Identity\TenantAccess;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class Attendance
{
    /** @return array<string, mixed>|null */
    public function schedule(int $tenant): ?array
    {
        $row = DB::table('company_work_schedules')->where('tenant_id', $tenant)->first();

        return $row ? ['days' => json_decode($row->days, true, 8, JSON_THROW_ON_ERROR), 'starts_at' => $row->starts_at, 'ends_at' => $row->ends_at, 'grace_minutes' => (int) $row->grace_minutes] : null;
    }

    /** @param array<string, mixed> $data */
    public function saveSchedule(User $actor, int $tenant, array $data): void
    {
        app(TenantAccess::class)->manageTeam($actor, $tenant);
        Validator::make($data, ['days' => 'required|array|min:1|max:7', 'days.*' => 'required|integer|between:1,7|distinct', 'starts_at' => 'required|date_format:H:i', 'ends_at' => 'required|date_format:H:i|different:starts_at', 'grace_minutes' => 'required|integer|between:0,120'])->validate();
        DB::transaction(function () use ($actor, $tenant, $data): void {
            DB::table('company_work_schedules')->updateOrInsert(['tenant_id' => $tenant], ['days' => json_encode(array_values($data['days']), JSON_THROW_ON_ERROR), 'starts_at' => $data['starts_at'], 'ends_at' => $data['ends_at'], 'grace_minutes' => $data['grace_minutes'], 'updated_at' => now(), 'created_at' => now()]);
            Audit::record($tenant, $actor->id, 'attendance.schedule_updated', 'tenant', $tenant);
        });
    }

    public function clock(Membership $employee, string $action, string $key): void
    {
        DB::transaction(function () use ($employee, $action, $key): void {
            Tenant::ensureActive($employee->tenant_id);
            $member = Membership::query()->where('tenant_id', $employee->tenant_id)->where('active', true)->where('role', 'employee')->lockForUpdate()->findOrFail($employee->id);
            $sessions = AttendanceSession::query()->where('tenant_id', $member->tenant_id)->where('membership_id', $member->id);
            $open = (clone $sessions)->whereNull('clocked_out_at')->first();
            if ($action === 'out') {
                // Repeated checkout cannot affect a later session: bind it to its clock-in key.
                $target = (clone $sessions)->where('request_key', $key)->firstOrFail();
                if ($target->clocked_out_at === null) {
                    if ($target->clocked_in_at->diffInHours(now()) > 36) {
                        throw ValidationException::withMessages(['attendance' => 'تسجيل الدخول قديم. اطلب من المدير تصحيح وقت الخروج.']);
                    }
                    $target->update(['clocked_out_at' => now()]);
                    Audit::record($member->tenant_id, $member->user_id, 'attendance.out', 'attendance', $target->id);
                }

                return;
            }
            if ((clone $sessions)->where('request_key', $key)->exists()) {
                return;
            }
            if ($open) {
                throw ValidationException::withMessages(['attendance' => 'يوجد دخول مفتوح. سجّل الخروج أولًا أو اطلب التصحيح من المدير.']);
            }
            $schedule = $this->schedule($member->tenant_id);
            $now = CarbonImmutable::now(ReportActivity::ZONE);
            $day = $now->startOfDay();
            if ($schedule && $schedule['ends_at'] < $schedule['starts_at'] && $now->format('H:i') < $schedule['ends_at']) {
                $day = $day->subDay();
            }
            $scheduled = $schedule && in_array($day->isoWeekday(), $schedule['days'], true);
            $first = ! (clone $sessions)->where('work_date', $day->toDateString())->exists();
            $late = $scheduled ? ($first ? max(0, (int) floor($day->setTimeFromTimeString($schedule['starts_at'])->addMinutes($schedule['grace_minutes'])->diffInSeconds($now, false) / 60)) : 0) : null;
            $session = AttendanceSession::query()->create(['tenant_id' => $member->tenant_id, 'membership_id' => $member->id, 'work_date' => $day->toDateString(), 'request_key' => $key, 'clocked_in_at' => $now->utc(), 'schedule_snapshot' => $schedule ?? [], 'late_minutes' => $late]);
            Audit::record($member->tenant_id, $member->user_id, 'attendance.in', 'attendance', $session->id);
        });
    }

    /** @return array<string, mixed> */
    public function state(Membership $employee): array
    {
        $open = AttendanceSession::query()->where('tenant_id', $employee->tenant_id)->where('membership_id', $employee->id)->whereNull('clocked_out_at')->first();

        return ['open' => $open ? ['key' => $open->request_key, 'at' => $open->clocked_in_at->toIso8601String()] : null, 'scheduled' => $this->schedule($employee->tenant_id) !== null];
    }

    /** @param array<string, mixed> $data */
    public function correct(User $actor, int $tenant, int $id, array $data): void
    {
        app(TenantAccess::class)->manageTeam($actor, $tenant);
        Validator::make($data, ['clocked_in_at' => 'required|date', 'clocked_out_at' => 'required|date|after_or_equal:clocked_in_at', 'reason' => 'required|string|min:10|max:500'])->validate();
        $in = CarbonImmutable::parse($data['clocked_in_at'], ReportActivity::ZONE)->utc();
        $out = CarbonImmutable::parse($data['clocked_out_at'], ReportActivity::ZONE)->utc();
        Validator::make(['hours' => $in->diffInHours($out), 'out' => $out->timestamp], ['hours' => 'numeric|max:36', 'out' => 'numeric|max:'.now()->timestamp])->validate();
        DB::transaction(function () use ($actor, $tenant, $id, $data, $in, $out): void {
            $target = AttendanceSession::query()->where('tenant_id', $tenant)->findOrFail($id);
            Membership::query()->where('tenant_id', $tenant)->lockForUpdate()->findOrFail($target->membership_id);
            $session = AttendanceSession::query()->where('tenant_id', $tenant)->lockForUpdate()->findOrFail($id);
            // Preserve the work-day and first-entry assignment; corrections cannot move attendance into another day.
            abort_unless($in->setTimezone(ReportActivity::ZONE)->toDateString() === CarbonImmutable::parse($session->clocked_in_at)->setTimezone(ReportActivity::ZONE)->toDateString(), 422);
            $other = AttendanceSession::query()->where('tenant_id', $tenant)->where('membership_id', $session->membership_id)->where('id', '!=', $id)->where('clocked_in_at', '<', $out)->where(fn ($q) => $q->whereNull('clocked_out_at')->orWhere('clocked_out_at', '>', $in))->exists();
            if ($other) {
                throw ValidationException::withMessages(['attendance' => 'الفترة تتداخل مع تسجيل حضور آخر.']);
            }
            $before = $session->only(['clocked_in_at', 'clocked_out_at', 'late_minutes']);
            $snapshot = $session->schedule_snapshot;
            $first = ! AttendanceSession::query()->where('tenant_id', $tenant)->where('membership_id', $session->membership_id)->where('work_date', $session->work_date)->where('id', '<', $id)->exists();
            $late = $session->late_minutes === null ? null : ($first ? max(0, (int) floor(CarbonImmutable::parse($session->work_date.' '.$snapshot['starts_at'], ReportActivity::ZONE)->addMinutes($snapshot['grace_minutes'])->diffInSeconds($in, false) / 60)) : 0);
            $session->update(['clocked_in_at' => $in, 'clocked_out_at' => $out, 'late_minutes' => $late]);
            DB::table('attendance_revisions')->insert(['tenant_id' => $tenant, 'session_id' => $id, 'actor_id' => $actor->id, 'payload' => Crypt::encryptString(json_encode(['before' => $before, 'after' => $session->only(['clocked_in_at', 'clocked_out_at', 'late_minutes']), 'reason' => $data['reason']], JSON_THROW_ON_ERROR)), 'created_at' => now()]);
            Audit::record($tenant, $actor->id, 'attendance.corrected', 'attendance', $id);
        });
    }
}
