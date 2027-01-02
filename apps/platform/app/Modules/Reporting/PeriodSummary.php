<?php

namespace App\Modules\Reporting;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $membership_id
 * @property int $requested_by
 * @property string $period
 * @property string $period_start
 * @property string $period_end
 * @property string $source_hash
 * @property string $status
 * @property int $generation_attempts
 * @property array<string,mixed> $snapshot
 * @property array<string,mixed>|null $result
 * @property string|null $storage_path
 * @property string|null $sha256
 * @property int|null $bytes
 */
class PeriodSummary extends Model
{
    protected $table = 'employee_period_summaries';

    protected $guarded = [];

    protected $hidden = ['snapshot', 'result', 'storage_path'];

    protected function casts(): array
    {
        return ['snapshot' => 'encrypted:array', 'result' => 'encrypted:array', 'generation_attempts' => 'integer'];
    }
}
