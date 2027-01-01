<?php

namespace App\Modules\Identity;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string $reporting_domain
 * @property int $daily_report_limit
 * @property int $storage_limit_mb
 * @property int $retention_days
 * @property Carbon|null $suspended_at
 */
class Tenant extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['suspended_at' => 'datetime'];
    }

    public static function ensureActive(int $tenantId): void
    {
        $company = static::query()->findOrFail($tenantId);
        abort_if($company->suspended_at !== null, 423, 'Company access is temporarily suspended. Contact the platform administrator.');
    }
}
