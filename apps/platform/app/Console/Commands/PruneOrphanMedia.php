<?php

namespace App\Console\Commands;

use App\Modules\Identity\Membership;
use App\Modules\Reporting\ReportMedia;
use App\Modules\Reporting\ReportVideoAsset;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PruneOrphanMedia extends Command
{
    protected $signature = 'reports:prune-orphans {--apply : Delete old unreferenced generated files}';

    protected $description = 'Clean interrupted uploads without touching referenced report media';

    public function handle(): int
    {
        $disk = Storage::disk('reports');
        $count = 0;
        foreach ($disk->allFiles() as $path) {
            // Migration rollback pins local evidence, including retired/withdrawn versions.
            $ownerTenant = (int) explode('/', $path)[str_starts_with($path, 'profiles/') ? 1 : 0];
            if ($ownerTenant > 0 && DB::table('media_storage_moves')->where('tenant_id', $ownerTenant)->where('local_path', $path)->exists()) {
                continue;
            }
            if (! preg_match('~^(?:(?:\.incoming|[0-9]+/[0-9]+)/[0-9a-f-]{36}\.(?:jpg|m4a|video)|profiles/[0-9]+/[0-9]+/[0-9a-f-]{36}\.jpg|[0-9]+/[0-9]+/video-[0-9a-f-]{36}/(?:playback\.mp4|speech\.m4a|frame-[0-5]\.jpg))$~', $path) || $disk->lastModified($path) >= now()->subDay()->getTimestamp()) {
                continue;
            }
            if (str_starts_with($path, 'profiles/')) {
                $profileTenant = (int) explode('/', $path)[1];
                if (Membership::query()->where('tenant_id', $profileTenant)->where('profile_photo_path', $path)->exists()) {
                    continue;
                }
            }
            $tenantId = (int) explode('/', $path)[0];
            if (! str_starts_with($path, '.incoming/') && (ReportMedia::query()->where('tenant_id', $tenantId)->where('path', $path)->exists() || ReportVideoAsset::query()->where('tenant_id', $tenantId)->where('path', $path)->exists())) {
                continue;
            }
            $count++;
            if ($this->option('apply')) {
                $disk->delete($path);
            }
            if ($count >= 1000) {
                break;
            }
        }
        $this->info(($this->option('apply') ? 'Deleted orphans' : 'Dry run; orphan candidates').': '.$count);

        return self::SUCCESS;
    }
}
