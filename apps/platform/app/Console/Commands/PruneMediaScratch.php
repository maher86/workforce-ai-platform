<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class PruneMediaScratch extends Command
{
    protected $signature = 'reports:prune-scratch';

    protected $description = 'Remove only generated scratch scopes abandoned for over an hour';

    public function handle(): int
    {
        $base = (string) config('media.scratch');
        if (! is_dir($base)) {
            return self::SUCCESS;
        }
        foreach (File::directories($base) as $directory) {
            if (! is_link($directory) && preg_match('/^[a-f0-9-]{36}$/D', basename($directory)) && filemtime($directory) < time() - 3600) {
                File::deleteDirectory($directory);
            }
        }

        return self::SUCCESS;
    }
}
