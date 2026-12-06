<?php

namespace App\Modules\Reporting;

use Illuminate\Database\Eloquent\Collection;

class VideoEvidence
{
    /** @param list<int>|null $mediaIds
     * @return Collection<int, ReportVideoAsset>
     */
    public static function assets(int $tenantId, int $reportId, ?array $mediaIds = null): Collection
    {
        $parents = ReportMedia::query()->where('tenant_id', $tenantId)->where('report_id', $reportId)->where('kind', 'video');
        if ($mediaIds === null) {
            $parents->whereNull('retired_at');
        } else {
            $parents->whereIn('id', $mediaIds);
        }

        return ReportVideoAsset::query()->where('tenant_id', $tenantId)->where('report_id', $reportId)->whereIn('media_id', $parents->select('id'))->where('kind', '!=', 'audio')->orderBy('offset_seconds')->get(['id', 'media_id', 'kind', 'offset_seconds']);
    }
}
