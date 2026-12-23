<?php

namespace App\Console\Commands;

use App\Modules\Media\ProcessVideoTracking;
use App\Modules\Media\VideoTrackingRun;
use Illuminate\Console\Command;

class RecoverVideoTracking extends Command
{
    protected $signature = 'tracking:recover';

    protected $description = 'Recover bounded queued analyses and mark expired tracking attempts unavailable';

    public function handle(): int
    {
        VideoTrackingRun::query()->where('status', 'running')->where('updated_at', '<', now()->subMinutes(3))->update(['status' => 'failed', 'bytes' => 0, 'failure_code' => 'tracking_timeout', 'updated_at' => now()]);
        foreach (VideoTrackingRun::query()->where('status', 'queued')->where('updated_at', '<', now()->subMinutes(2))->oldest('id')->limit(20)->get() as $run) {
            if (! ProcessVideoTracking::current($run)) {
                $run->update(['status' => 'cancelled', 'bytes' => 0]);

                continue;
            }
            ProcessVideoTracking::dispatch($run->tenant_id, $run->id)->onQueue('video-tracking');
            $run->touch();
        }

        return 0;
    }
}
