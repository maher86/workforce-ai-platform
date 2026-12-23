<?php

namespace App\Console\Commands;

use App\Modules\Media\VideoTrackingFeature;
use Illuminate\Console\Command;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Symfony\Component\Process\Process;

class WorkVideoTracking extends Command
{
    protected $signature = 'tracking:work {--once}';

    protected $description = 'Run the bounded private Python tracking queue with a metadata-only readiness heartbeat';

    public function handle(): int
    {
        $probe = new Process([(string) config('tracking.python'), (string) config('tracking.script'), '--health', (string) config('tracking.model')]);
        $probe->setTimeout(20)->disableOutput();
        try {
            $probe->mustRun();
        } catch (\Throwable) {
            $this->error('Tracking runtime unavailable.');

            return 1;
        }
        $last = 0;
        Event::listen(Looping::class, function () use (&$last): void {
            if (time() - $last >= 5) {
                Cache::put(VideoTrackingFeature::WORKER_KEY, true, 180);
                $last = time();
            }
        });
        Cache::put(VideoTrackingFeature::WORKER_KEY, true, 180);

        return $this->call('queue:work', ['connection' => 'redis', '--queue' => 'video-tracking', '--sleep' => 1, '--tries' => 1, '--timeout' => 90, '--once' => (bool) $this->option('once')]);
    }
}
