<?php

namespace App\Modules\Reporting;

use App\Modules\AIProcessing\ReportPipeline;
use App\Modules\Identity\Membership;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

final class SummarySnapshot
{
    /** @return array{from:string,to:string} */
    public function period(string $period, string $date): array
    {
        Validator::make(compact('period', 'date'), ['period' => 'required|in:day,week,month', 'date' => 'required|date_format:Y-m-d|before_or_equal:'.now(ReportActivity::ZONE)->toDateString()])->validate();
        $day = CarbonImmutable::parse($date, ReportActivity::ZONE);
        $start = match ($period) {
            'week' => $day->startOfWeek(CarbonImmutable::MONDAY), 'month' => $day->startOfMonth(), default => $day
        };
        $end = match ($period) {
            'week' => $start->addDays(6), 'month' => $start->endOfMonth(), default => $start
        };

        return ['from' => $start->toDateString(), 'to' => $end->toDateString()];
    }

    /** @param array{from:string,to:string} $period
     * @return array<string,mixed>
     */
    public function capture(Membership $member, array $period): array
    {
        return DB::transaction(fn () => $this->lockedCapture($member, $period));
    }

    /** @param array{from:string,to:string} $period
     * @return array<string,mixed>
     */
    private function lockedCapture(Membership $member, array $period): array
    {
        $reports = app(ReportActivity::class)->during(Report::query()->where('tenant_id', $member->tenant_id)->where('membership_id', $member->id), $period)->orderBy('id')->limit(501)->sharedLock()->get();
        Validator::make(['reports' => $reports->count()], ['reports' => 'integer|max:500'])->validate();
        $sources = [];
        $originals = [];
        $vector = [];
        $bytes = 0;
        $outputsByReport = ReportOutput::query()->where('tenant_id', $member->tenant_id)->whereIn('report_id', $reports->pluck('id'))->orderBy('id')->get()->groupBy('report_id');
        foreach ($reports as $report) {
            $reportOutputs = $outputsByReport->get($report->id) ?? (new ReportOutput)->newCollection();
            $evidence = app(ReportPipeline::class)->sources($report, $reportOutputs);
            $outputs = $reportOutputs->firstWhere('stage', 'translation');
            $vector[] = [$report->id, $report->source_version, $report->status, $report->updated_at->format('Y-m-d H:i:s.u'), $outputs?->id];
            $originals[] = ['report_id' => $report->id, 'source_version' => $report->source_version, 'created_at' => $report->created_at->toIso8601String(), 'original' => $evidence, 'english_translation' => $outputs?->payload['english'] ?? null, 'status' => $report->status];
            foreach ($evidence as $id => $text) {
                $sources['report:'.$report->id.':v'.$report->source_version.':'.$id] = $text;
                $bytes += strlen($text);
            }
        }
        Validator::make(['bytes' => $bytes], ['bytes' => 'integer|max:180000'])->validate();
        $sessions = AttendanceSession::query()->where('tenant_id', $member->tenant_id)->where('membership_id', $member->id)->whereBetween('work_date', [$period['from'], $period['to']])->orderBy('id')->sharedLock()->get();
        $presence = 0;
        $missing = 0;
        $attendance = [];
        foreach ($sessions as $session) {
            $duration = $session->clocked_out_at ? (int) $session->clocked_in_at->diffInSeconds($session->clocked_out_at) : null;
            $presence += $duration ?? 0;
            $missing += $duration === null ? 1 : 0;
            $attendance[] = ['id' => $session->id, 'day' => $session->work_date, 'in' => $session->clocked_in_at->toIso8601String(), 'out' => $session->clocked_out_at?->toIso8601String(), 'recorded_seconds' => $duration, 'late_minutes' => $session->late_minutes, 'schedule' => $session->schedule_snapshot];
        }

        return ['schema_version' => 'employee-summary-v1', 'employee' => ['id' => $member->id, 'name' => $member->display_name ?? '', 'phone' => $member->phone], 'period' => $period, 'period_complete' => CarbonImmutable::parse($period['to'], ReportActivity::ZONE)->endOfDay()->isPast(), 'timezone' => ReportActivity::ZONE,
            'metrics' => ['submitted_reports' => $reports->count(), 'completed_tasks' => null, 'closed_session_seconds' => $presence, 'recorded_presence_seconds' => $missing || $sessions->isEmpty() ? null : $presence, 'missing_checkouts' => $missing, 'late_minutes' => $sessions->whereNotNull('late_minutes')->isEmpty() ? null : $sessions->sum('late_minutes'), 'attendance_days' => $sessions->pluck('work_date')->unique()->count()],
            'report_vector' => $vector, 'sources' => $sources, 'reports' => $originals, 'attendance' => $attendance];
    }

    /** @param array<string,mixed> $snapshot */
    public function hash(array $snapshot): string
    {
        return hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }
}
