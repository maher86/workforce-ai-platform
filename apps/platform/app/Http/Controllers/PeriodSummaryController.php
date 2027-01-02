<?php

namespace App\Http\Controllers;

use App\Modules\AIProcessing\GeneratePeriodSummary;
use App\Modules\Audit\Audit;
use App\Modules\Identity\TenantAccess;
use App\Modules\Media\MediaStore;
use App\Modules\Reporting\PeriodSummary;
use App\Modules\Reporting\SummarySnapshot;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PeriodSummaryController extends Controller
{
    public function index(Request $request, int $tenant, int $membership, TenantAccess $access): Response
    {
        $member = $access->employee($request->user(), $tenant, $membership);

        return Inertia::render('company/summaries', ['tenantId' => $tenant, 'employee' => ['id' => $member->id, 'name' => $member->display_name, 'phone' => $member->phone], 'summaries' => PeriodSummary::query()->where('tenant_id', $tenant)->where('membership_id', $membership)->latest('id')->paginate(15)->through(fn ($row) => $row->only(['id', 'period', 'period_start', 'period_end', 'status', 'created_at']))]);
    }

    public function store(Request $request, int $tenant, int $membership, TenantAccess $access, SummarySnapshot $capture): RedirectResponse
    {
        $member = $access->employee($request->user(), $tenant, $membership);
        $data = $request->validate(['period' => 'required|in:day,week,month', 'date' => 'required|date_format:Y-m-d', 'refresh' => 'sometimes|boolean']);
        $period = $capture->period($data['period'], $data['date']);
        $existing = PeriodSummary::query()->where('tenant_id', $tenant)->where('membership_id', $membership)->where('period', $data['period'])->where('period_start', $period['from'])->latest('id')->first();
        if ($existing && ! $request->boolean('refresh')) {
            if ($existing->status === 'pending') {
                GeneratePeriodSummary::dispatch($tenant, $existing->id, $existing->generation_attempts + 1);
            }

            return redirect('/tenants/'.$tenant.'/summaries/'.$existing->id, 303);
        }
        $snapshot = $capture->capture($member, $period);
        $summary = DB::transaction(function () use ($request, $tenant, $membership, $capture, $data, $period, $snapshot): PeriodSummary {
            // Serializes clicks before allocating the immutable version. Unique constraint is the final guard.
            DB::table('memberships')->where('tenant_id', $tenant)->where('id', $membership)->lockForUpdate()->first();
            if (! $request->boolean('refresh')) {
                $saved = PeriodSummary::query()->where('tenant_id', $tenant)->where('membership_id', $membership)->where('period', $data['period'])->where('period_start', $period['from'])->latest('id')->first();
                if ($saved) {
                    return $saved;
                }
            }

            return PeriodSummary::query()->firstOrCreate(['tenant_id' => $tenant, 'membership_id' => $membership, 'period' => $data['period'], 'period_start' => $period['from'], 'source_hash' => $capture->hash($snapshot)], ['period_end' => $period['to'], 'requested_by' => $request->user()->id, 'snapshot' => $snapshot, 'status' => 'pending']);
        });
        if ($summary->status === 'pending' || ($summary->status === 'failed' && $summary->result !== null)) {
            GeneratePeriodSummary::dispatch($tenant, $summary->id, $summary->result === null ? $summary->generation_attempts + 1 : $summary->generation_attempts);
        }

        return redirect('/tenants/'.$tenant.'/summaries/'.$summary->id, 303);
    }

    public function show(Request $request, int $tenant, int $summary, TenantAccess $access, SummarySnapshot $capture, MediaStore $store): Response
    {
        $access->manageTeam($request->user(), $tenant);
        $row = PeriodSummary::query()->where('tenant_id', $tenant)->findOrFail($summary);
        $member = $access->employee($request->user(), $tenant, $row->membership_id);
        $payload = null;
        if ($row->status === 'ready') {
            // Read the actual saved JSON object; never generate AI on a GET.
            $store->verify($row->storage_path, $row->bytes, $row->sha256);
            [$disk, $key] = $store->resolve($row->storage_path);
            $payload = json_decode($disk->get($key), true, 64, JSON_THROW_ON_ERROR);
        }
        try {
            $current = $capture->capture($member, ['from' => $row->period_start, 'to' => $row->period_end]);
            $stale = ! hash_equals($row->source_hash, $capture->hash($current));
        } catch (ValidationException) {
            // An expanded current period must not block access to an older valid saved version.
            $stale = true;
        }
        Audit::record($tenant, $request->user()->id, 'summary.viewed', 'period_summary', $row->id);

        return Inertia::render('company/summary', ['tenantId' => $tenant, 'summary' => $row->only(['id', 'membership_id', 'period', 'period_start', 'period_end', 'status', 'created_at', 'generation_attempts']), 'document' => $payload, 'stale' => $stale, 'canResumePublication' => $row->status === 'failed' && $row->result !== null]);
    }

    public function resume(Request $request, int $tenant, int $summary, TenantAccess $access): RedirectResponse
    {
        $access->manageTeam($request->user(), $tenant);
        $row = PeriodSummary::query()->where('tenant_id', $tenant)->findOrFail($summary);
        $access->employee($request->user(), $tenant, $row->membership_id);
        abort_unless($row->result !== null && $row->status === 'failed', 409);
        GeneratePeriodSummary::dispatch($tenant, $summary, $row->generation_attempts);

        return back(303);
    }

    public function retry(Request $request, int $tenant, int $summary, TenantAccess $access): RedirectResponse
    {
        $access->manageTeam($request->user(), $tenant);
        $data = $request->validate(['confirmed' => 'required|accepted', 'expected_attempts' => 'required|integer|between:1,2']);
        $generation = DB::transaction(function () use ($request, $tenant, $summary, $access, $data): int {
            $row = PeriodSummary::query()->where('tenant_id', $tenant)->lockForUpdate()->findOrFail($summary);
            $access->employee($request->user(), $tenant, $row->membership_id);
            abort_unless($row->status === 'failed' && $row->result === null && $row->generation_attempts === (int) $data['expected_attempts'], 409);
            $row->update(['status' => 'pending', 'failure_code' => null]);
            Audit::record($tenant, $request->user()->id, 'summary.generation_retry_requested', 'period_summary', $summary);

            return $row->generation_attempts + 1;
        });
        GeneratePeriodSummary::dispatch($tenant, $summary, $generation);

        return back(303);
    }
}
