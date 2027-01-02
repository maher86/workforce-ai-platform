<?php

namespace App\Modules\Media;

use App\Modules\Identity\Membership;
use App\Modules\Reporting\PeriodSummary;
use App\Modules\Reporting\ReportMedia;
use App\Modules\Reporting\ReportVideoAsset;
use Illuminate\Database\Eloquent\Model;

final class MediaInventory
{
    /** Includes withdrawn reports, retired sources, derivatives and profile photos. */
    public const TYPES = ['media' => ReportMedia::class, 'asset' => ReportVideoAsset::class, 'profile' => Membership::class, 'summary' => PeriodSummary::class];

    public static function column(string $type): string
    {
        return match ($type) {
            'profile' => 'profile_photo_path', 'summary' => 'storage_path', default => 'path'
        };
    }

    /** @return iterable<array{string, Model}> */
    public static function rows(?int $tenantId = null): iterable
    {
        foreach (self::TYPES as $type => $model) {
            $query = $model::query()->whereNotNull(self::column($type));
            if ($tenantId !== null) {
                $query->where('tenant_id', $tenantId);
            }
            foreach ($query->lazyById(100) as $row) {
                yield [$type, $row];
            }
        }
    }
}
