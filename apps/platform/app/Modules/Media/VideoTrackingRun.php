<?php

namespace App\Modules\Media;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $report_id
 * @property int $media_id
 * @property int|null $actor_id
 * @property int $source_version
 * @property int $tenant_epoch
 * @property int $platform_epoch
 * @property string $kind
 * @property string $status
 * @property string $request_hash
 * @property array<string, mixed> $options
 * @property array<string, mixed>|null $result
 */
class VideoTrackingRun extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['options' => 'array', 'result' => 'array'];
    }
}
