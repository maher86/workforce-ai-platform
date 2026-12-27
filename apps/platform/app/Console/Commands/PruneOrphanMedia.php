<?php

namespace App\Console\Commands;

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
            $ownerTenant = (int) explode('/', $path)[str_starts_with($path, 'profiles/') ? 1 : 0];
            if (! preg_match('~^(?:(?:\.incoming|[0-9]+/[0-9]+)/[0-9a-f-]{36}\.(?:jpg|m4a|video)|profiles/[0-9]+/[0-9]+/[0-9a-f-]{36}\.jpg|[0-9]+/[0-9]+/video-[0-9a-f-]{36}/(?:playback\.mp4|speech\.m4a|frame-[0-5]\.jpg))$~', $path) || $disk->lastModified($path) >= now()->subDay()->getTimestamp()) {
                continue;
            }
            if (! str_starts_with($path, '.incoming/')) {
                if ($ownerTenant < 1) {
                    continue;
                }
                // One PostgreSQL statement sees a coherent snapshot of references AND retention pins.
                // Separate exists() calls can miss both sides of a concurrent relocation commit.
                $references = DB::table('media_storage_moves')->select('id')->where('tenant_id', $ownerTenant)->where('local_path', $path);
                foreach (['report_media' => 'path', 'report_video_assets' => 'path', 'memberships' => 'profile_photo_path'] as $table => $column) {
                    $references->unionAll(DB::table($table)->select('id')->where('tenant_id', $ownerTenant)->where($column, $path));
                }
                if ($references->exists()) {
                    continue;
                }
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
