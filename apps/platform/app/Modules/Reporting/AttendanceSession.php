<?php

namespace App\Modules\Reporting;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $membership_id
 * @property string $work_date
 * @property string $request_key
 * @property CarbonImmutable $clocked_in_at
 * @property CarbonImmutable|null $clocked_out_at
 * @property array<string,mixed> $schedule_snapshot
 * @property int|null $late_minutes
 */
class AttendanceSession extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['clocked_in_at' => 'immutable_datetime', 'clocked_out_at' => 'immutable_datetime', 'schedule_snapshot' => 'array', 'late_minutes' => 'integer'];
    }
}
