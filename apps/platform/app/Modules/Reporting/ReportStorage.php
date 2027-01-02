<?php

namespace App\Modules\Reporting;

use App\Modules\Media\VideoTrackingRun;

class ReportStorage
{
    public static function bytes(int $tenantId): int
    {
        return (int) ReportMedia::query()->where('tenant_id', $tenantId)->sum('bytes')
            + (int) ReportVideoAsset::query()->where('tenant_id', $tenantId)->sum('bytes')
            + (int) VideoTrackingRun::query()->where('tenant_id', $tenantId)->sum('bytes')
            + (int) PeriodSummary::query()->where('tenant_id', $tenantId)->sum('bytes');
    }
}
