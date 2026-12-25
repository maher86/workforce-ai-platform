<?php

namespace App\Http\Controllers;

use App\Modules\Identity\TenantAccess;
use App\Modules\Media\RequestVideoTracking;
use App\Modules\Media\VideoTrackingFeature;
use App\Modules\Media\VideoTrackingRun;
use App\Modules\Reporting\Report;
use App\Modules\Reporting\ReportMedia;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class VideoTrackingController extends Controller
{
    public function company(Request $request, int $tenant, VideoTrackingFeature $feature): RedirectResponse
    {
        $data = $request->validate(['enabled' => 'required|boolean']);
        $feature->company($request->user(), $tenant, (bool) $data['enabled']);

        return back();
    }

    public function platform(Request $request, VideoTrackingFeature $feature): RedirectResponse
    {
        $data = $request->validate(['enabled' => 'required|boolean']);
        $feature->platform($request->user(), (bool) $data['enabled']);

        return back();
    }

    public function store(Request $request, int $tenant, int $report, RequestVideoTracking $tracking): JsonResponse
    {
        $run = $tracking->execute($request->user(), $tenant, $report, $request->all());

        return response()->json(['id' => $run->id, 'status' => $run->status], 202);
    }

    public function index(Request $request, int $tenant, int $report, VideoTrackingFeature $feature): JsonResponse
    {
        app(TenantAccess::class)->manageTeam($request->user(), $tenant);
        $item = Report::query()->where('tenant_id', $tenant)->findOrFail($report);
        $data = $request->validate(['media_id' => 'required|integer|min:1', 'source_version' => 'required|integer|min:1', 'since' => 'nullable|string|size:64']);
        abort_unless($item->source_version === (int) $data['source_version'], 409);
        ReportMedia::query()->where('tenant_id', $tenant)->where('report_id', $report)->whereKey($data['media_id'])->where('kind', 'video')->whereNull('retired_at')->firstOrFail();
        $state = $feature->state($tenant);
        $query = VideoTrackingRun::query()->where('tenant_id', $tenant)->where('report_id', $report)->where('media_id', $data['media_id'])->where('source_version', $item->source_version);
        $ids = (clone $query)->selectRaw('MAX(id)')->groupBy('kind');
        $metadata = $state['enabled'] && $state['available'] ? (clone $query)->whereIn('id', $ids)->get(['id', 'status', 'updated_at']) : collect();
        $revision = hash('sha256', json_encode([$state, $metadata->toArray()], JSON_THROW_ON_ERROR));
        $pending = $metadata->contains(fn ($run) => in_array($run->status, ['queued', 'running'], true));
        if (isset($data['since']) && hash_equals($revision, $data['since'])) {
            return response()->json(['feature' => $state, 'revision' => $revision, 'pending' => $pending, 'unchanged' => true])->withHeaders(['Cache-Control' => 'no-store, private']);
        }
        $runs = $metadata->isNotEmpty() ? (clone $query)->whereIn('id', $metadata->pluck('id'))->latest('id')->get(['id', 'media_id', 'kind', 'status', 'options', 'result', 'failure_code', 'created_at']) : [];

        return response()->json(['feature' => $state, 'revision' => $revision, 'pending' => $pending, 'runs' => $runs])->withHeaders(['Cache-Control' => 'no-store, private']);
    }
}
