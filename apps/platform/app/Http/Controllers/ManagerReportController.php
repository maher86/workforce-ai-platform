<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Modules\Audit\Audit;
use App\Modules\Identity\Membership;
use App\Modules\Identity\TenantAccess;
use App\Modules\Media\VideoTrackingFeature;
use App\Modules\Reporting\PurgeReport;
use App\Modules\Reporting\Report;
use App\Modules\Reporting\ReportActivity;
use App\Modules\Reporting\ReportMedia;
use App\Modules\Reporting\ReportOutput;
use App\Modules\Reporting\ReportRevision;
use App\Modules\Reporting\ReportServiceFact;
use App\Modules\Reporting\ReportSourceChange;
use App\Modules\Reporting\ReportSubmitted;
use App\Modules\Reporting\ReportVideoAsset;
use App\Modules\Reporting\ReviewReport;
use App\Modules\Reporting\VideoEvidence;
use App\Modules\WorkManagement\WorkItem;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ManagerReportController extends Controller
{
    public function __construct(private TenantAccess $access) {}

    /** @return Builder<Report> */
    private function query(Request $request, int $tenant): Builder
    {
        $this->access->manageTeam($request->user(), $tenant);
        $data = $request->validate([
            'status' => 'nullable|in:submitted,processing,ready,failed', 'review_status' => 'nullable|in:pending,approved,changes_requested',
            'employee' => 'nullable|integer', 'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d',
        ]);
        if (! empty($data['from']) && ! empty($data['to']) && $data['to'] < $data['from']) {
            throw ValidationException::withMessages(['to' => 'نهاية الفترة يجب أن تكون بعد بدايتها.']);
        }
        $query = Report::query()->where('tenant_id', $tenant);
        foreach (['status', 'review_status'] as $field) {
            if (! empty($data[$field])) {
                $query->where($field, $data[$field]);
            }
        }
        if (! empty($data['employee'])) {
            Membership::query()->where('tenant_id', $tenant)->where('role', 'employee')->findOrFail((int) $data['employee']);
            $query->where('membership_id', (int) $data['employee']);
        }
        if (! empty($data['from'])) {
            $query->where('created_at', '>=', CarbonImmutable::parse($data['from'], ReportActivity::ZONE)->startOfDay()->utc());
        }
        if (! empty($data['to'])) {
            $query->where('created_at', '<', CarbonImmutable::parse($data['to'], ReportActivity::ZONE)->startOfDay()->addDay()->utc());
        }

        return $query;
    }

    public function index(Request $request, int $tenant): Response
    {
        return app(ManagerOverviewController::class)->index($request, $tenant);
    }

    public function show(Request $request, int $tenant, int $report): Response
    {
        $actor = $this->access->manageTeam($request->user(), $tenant);
        $item = Report::withTrashed()->where('tenant_id', $tenant)->findOrFail($report);
        $member = Membership::query()->where('tenant_id', $tenant)->findOrFail($item->membership_id);

        return Inertia::render('reports/show', [
            'report' => $item, 'employeeName' => $member->display_name ?? User::query()->findOrFail($member->user_id)->name,
            'employeePhone' => $member->phone,
            'employeePhotoUrl' => $member->profile_photo_path ? '/tenants/'.$tenant.'/employees/'.$member->id.'/photo?v='.substr(hash('sha256', $member->profile_photo_path), 0, 16) : null,
            'media' => ReportMedia::query()->whereNull('retired_at')->where('tenant_id', $tenant)->where('report_id', $report)->get(['id', 'kind', 'mime', 'bytes', 'duration']),
            'outputs' => ReportOutput::query()->where('tenant_id', $tenant)->where('report_id', $report)->where(fn ($query) => $query->whereIn('stage', ['translation', 'video_items'])->orWhere('stage', 'like', 'transcript:%'))->orderBy('id')->get(['stage', 'payload']),
            'videoAssets' => VideoEvidence::assets($tenant, $report),
            'employeeProfileUrl' => $member->role === 'employee' ? '/tenants/'.$tenant.'/employees/'.$member->id.'/reports' : null,
            'revisions' => ReportRevision::query()->where('source_version', $item->source_version)->where('tenant_id', $tenant)->where('report_id', $report)->latest('version')->get(),
            'currentServiceFact' => ReportServiceFact::query()->where('tenant_id', $tenant)->where('report_id', $report)->latest('version')->first(),
            'serviceFacts' => ReportServiceFact::query()->where('tenant_id', $tenant)->where('report_id', $report)->latest('version')->paginate(10, ['*'], 'facts_page')->withQueryString(),
            'aiMode' => config('workforce.ai_provider'),
            'sourceChanges' => ReportSourceChange::query()->where('tenant_id', $tenant)->where('report_id', $report)->latest('source_version')->paginate(5, ['id', 'source_version', 'kind', 'created_at'], 'sources_page')->withQueryString(),
            'canDelete' => $actor->role === 'owner' && ! $item->trashed(),
            'videoTrackingFeature' => app(VideoTrackingFeature::class)->state($tenant),
        ]);
    }

    public function sourceHistory(Request $request, int $tenant, int $report, int $change): JsonResponse
    {
        $this->access->manageTeam($request->user(), $tenant);
        Report::withTrashed()->where('tenant_id', $tenant)->findOrFail($report);

        $snapshot = ReportSourceChange::query()->where('tenant_id', $tenant)->where('report_id', $report)->findOrFail($change);

        return response()->json([...$snapshot->toArray(), 'videoAssets' => VideoEvidence::assets($tenant, $report, $snapshot->getAttribute('media_ids')), 'reviews' => ReportRevision::query()->where('tenant_id', $tenant)->where('report_id', $report)->where('source_version', $snapshot->getAttribute('source_version'))->latest('version')->get()]);
    }

    public function destroy(Request $request, int $tenant, int $report, PurgeReport $purge): RedirectResponse
    {
        $actor = $this->access->manageTeam($request->user(), $tenant);
        abort_unless($actor->role === 'owner', 403);
        $purge->execute($tenant, $report, $request->user()->id);

        return redirect('/tenants/'.$tenant.'/reports');
    }

    public function day(Request $request, int $tenant, ReportActivity $activity): JsonResponse
    {
        $request->validate(['day' => 'required|date_format:Y-m-d']);

        return response()->json($activity->reports($this->query($request, $tenant), (string) $request->query('day')));
    }

    public function media(Request $request, int $tenant, int $report, int $media): BinaryFileResponse
    {
        $this->access->manageTeam($request->user(), $tenant);
        Report::withTrashed()->where('tenant_id', $tenant)->findOrFail($report);
        $item = ReportMedia::query()->where('tenant_id', $tenant)->where('report_id', $report)->findOrFail($media);

        return response()->file(Storage::disk('reports')->path($item->path), ['Content-Type' => $item->mime, 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function videoAsset(Request $request, int $tenant, int $report, int $media, int $asset): BinaryFileResponse
    {
        $this->access->manageTeam($request->user(), $tenant);
        Report::withTrashed()->where('tenant_id', $tenant)->findOrFail($report);
        ReportMedia::query()->where('tenant_id', $tenant)->where('report_id', $report)->where('kind', 'video')->findOrFail($media);
        $item = ReportVideoAsset::query()->where('tenant_id', $tenant)->where('report_id', $report)->where('media_id', $media)->where('kind', '!=', 'audio')->findOrFail($asset);

        return response()->file(Storage::disk('reports')->path($item->path), ['Content-Type' => $item->mime, 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function review(Request $request, int $tenant, int $report, ReviewReport $review): RedirectResponse
    {
        $data = $request->validate(['version' => 'required|integer|min:1', 'english_report' => 'required|string|max:30000', 'reason' => 'required|string|max:2000', 'status' => 'required|in:approved,changes_requested']);
        $review->execute($request->user(), $tenant, $report, (int) $data['version'], $data['english_report'], $data['reason'], $data['status']);

        return back();
    }

    public function retry(Request $request, int $tenant, int $report): RedirectResponse
    {
        $this->access->manageTeam($request->user(), $tenant);
        DB::transaction(function () use ($request, $tenant, $report) {
            $item = Report::query()->where('tenant_id', $tenant)->lockForUpdate()->findOrFail($report);
            abort_unless($item->status === 'failed', 409);
            $item->update(['status' => 'submitted', 'review_status' => 'pending', 'failure_code' => null, 'processing_started_at' => null]);
            Audit::record($tenant, $request->user()->id, 'report.retry', 'report', $report);
            event(new ReportSubmitted($tenant, $report, $item->source_version, $item->analysis_mode));
        });

        return back();
    }

    public function work(Request $request, int $tenant): RedirectResponse
    {
        $this->access->manageTeam($request->user(), $tenant);
        $data = $request->validate(['name' => 'required|string|max:180', 'kind' => 'required|in:project,task', 'project_id' => 'nullable|integer']);
        if (isset($data['project_id'])) {
            WorkItem::query()->where('tenant_id', $tenant)->where('kind', 'project')->where('active', true)->findOrFail((int) $data['project_id']);
        }
        abort_if($data['kind'] === 'project' && isset($data['project_id']), 422);
        $item = WorkItem::query()->create(['tenant_id' => $tenant, ...$data]);
        Audit::record($tenant, $request->user()->id, 'work.created', 'work_item', $item->id);

        return back();
    }

    public function closeWork(Request $request, int $tenant, int $work): RedirectResponse
    {
        $this->access->manageTeam($request->user(), $tenant);
        $item = WorkItem::query()->where('tenant_id', $tenant)->findOrFail($work);
        DB::transaction(function () use ($item, $tenant, $request, $work) {
            $item->update(['active' => false]);
            if ($item->kind === 'project') {
                WorkItem::query()->where('tenant_id', $tenant)->where('project_id', $item->id)->update(['active' => false]);
            }
            Audit::record($tenant, $request->user()->id, 'work.closed', 'work_item', $work);
        });

        return back();
    }

    public function export(Request $request, int $tenant): StreamedResponse
    {
        $query = $this->query($request, $tenant);
        $query->select('reports.*')
            ->selectSub(DB::table('memberships')->join('users', 'users.id', '=', 'memberships.user_id')->selectRaw('COALESCE(memberships.display_name, users.name)')->whereColumn('memberships.id', 'reports.membership_id')->whereColumn('memberships.tenant_id', 'reports.tenant_id')->limit(1), 'export_employee')
            ->selectSub(ReportRevision::query()->whereColumn('source_version', 'reports.source_version')->select('english_report')->whereColumn('report_id', 'reports.id')->whereColumn('tenant_id', 'reports.tenant_id')->latest('version')->limit(1), 'export_review')
            ->selectSub(ReportOutput::query()->selectRaw("payload->>'summary'")->whereColumn('report_id', 'reports.id')->whereColumn('tenant_id', 'reports.tenant_id')->where('stage', 'structured')->limit(1), 'export_summary')
            ->selectSub(ReportOutput::query()->selectRaw("payload->>'english'")->whereColumn('report_id', 'reports.id')->whereColumn('tenant_id', 'reports.tenant_id')->where('stage', 'translation')->limit(1), 'export_english')
            ->selectSub(ReportOutput::query()->selectRaw("payload->>'text'")->whereColumn('report_id', 'reports.id')->whereColumn('tenant_id', 'reports.tenant_id')->where('stage', 'like', 'transcript:%')->limit(1), 'export_transcript')
            ->selectSub(ReportOutput::query()->select('provider')->whereColumn('report_id', 'reports.id')->whereColumn('tenant_id', 'reports.tenant_id')->whereIn('stage', ['translation', 'structured'])->orderByRaw("CASE WHEN stage = 'translation' THEN 0 ELSE 1 END")->limit(1), 'export_provider');
        Audit::record($tenant, $request->user()->id, 'report.export', 'tenant', $tenant);

        return response()->streamDownload(function () use ($query) {
            $stream = fopen('php://output', 'wb');
            if ($stream === false) {
                return;
            }
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, ['ID', 'Employee', 'Submitted UTC', 'Processing', 'Review', 'AI provider', 'Original text', 'English report'], escape: '');
            foreach ($query->lazyById(200) as $report) {
                $english = (string) ($report->getAttribute('export_english') ?? $report->getAttribute('export_review') ?? $report->getAttribute('export_summary') ?? '');
                $original = implode("\n\n", array_filter([$report->source_text, $report->getAttribute('export_transcript')], fn ($value) => is_string($value) && $value !== ''));
                $values = [(string) $report->id, (string) $report->getAttribute('export_employee'), $report->created_at->toIso8601String(), $report->status, $report->review_status, (string) ($report->getAttribute('export_provider') ?? 'pending'), $original, $english];
                $safe = array_map(fn (string $value) => preg_match('/^[\s\x00-\x1F]*[=+@-]/u', $value) ? "'".$value : $value, $values);
                fputcsv($stream, $safe, escape: '');
            }
            fclose($stream);
        }, 'reports.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store, private']);
    }
}
