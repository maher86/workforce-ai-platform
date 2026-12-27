<?php

namespace App\Modules\Reporting;

use App\Modules\Audit\Audit;
use App\Modules\Media\MediaStore;
use Illuminate\Support\Facades\DB;

class PurgeReport
{
    public function execute(int $tenantId, int $reportId, ?int $actorId): void
    {
        ReportLocks::make($tenantId, $reportId)->block(5, function () use ($tenantId, $reportId, $actorId) {
            DB::transaction(function () use ($tenantId, $reportId, $actorId) {
                $report = Report::withTrashed()->where('tenant_id', $tenantId)->lockForUpdate()->findOrFail($reportId);
                $paths = ReportMedia::query()->where('tenant_id', $tenantId)->where('report_id', $reportId)->pluck('path')->all();
                $paths = [...$paths, ...ReportVideoAsset::query()->where('tenant_id', $tenantId)->where('report_id', $reportId)->pluck('path')->all()];
                $moves = DB::table('media_storage_moves')->where('tenant_id', $tenantId)->where(function ($query) use ($tenantId, $reportId) {
                    $query->where(function ($sources) use ($tenantId, $reportId) {
                        $sources->where('entity_type', 'media')->whereIn('entity_id', ReportMedia::query()->select('id')->where('tenant_id', $tenantId)->where('report_id', $reportId));
                    })->orWhere(function ($assets) use ($tenantId, $reportId) {
                        $assets->where('entity_type', 'asset')->whereIn('entity_id', ReportVideoAsset::query()->select('id')->where('tenant_id', $tenantId)->where('report_id', $reportId));
                    });
                })->get();
                // Only the existing authorized hard-purge action may release migration retention pins.
                $paths = array_values(array_unique([...$paths, ...$moves->pluck('local_path')->all(), ...$moves->pluck('remote_path')->all()]));
                app(MediaStore::class)->delete($paths);
                DB::table('media_storage_moves')->where('tenant_id', $tenantId)->whereIn('id', $moves->pluck('id'))->delete();
                $report->forceDelete();
                Audit::record($tenantId, $actorId, 'report.deleted', 'report', $reportId);
            });
        });
    }
}
