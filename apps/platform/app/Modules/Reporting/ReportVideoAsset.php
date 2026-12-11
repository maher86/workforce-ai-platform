<?php

namespace App\Modules\Reporting;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $report_id
 * @property int $media_id
 * @property string $kind
 * @property string $path
 * @property string $mime
 * @property int $bytes
 * @property float $offset_seconds
 */
class ReportVideoAsset extends Model
{
    protected $guarded = [];

    protected $hidden = ['path'];

    protected function casts(): array
    {
        return ['offset_seconds' => 'float'];
    }
}
