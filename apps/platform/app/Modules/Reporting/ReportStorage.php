<?php

namespace App\Modules\Reporting;

class ReportStorage
{
    public static function bytes(int $tenantId): int
    {
        return (int) ReportMedia::query()->where('tenant_id', $tenantId)->sum('bytes')
            + (int) ReportVideoAsset::query()->where('tenant_id', $tenantId)->sum('bytes');
    }
}
