<?php

namespace App\Modules\Media;

use App\Models\User;
use App\Modules\Identity\Tenant;
use App\Modules\Identity\TenantAccess;
use App\Modules\Reporting\Report;
use App\Modules\Reporting\ReportMedia;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

class ProcessVideoTracking implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 90;

    public function __construct(public int $tenantId, public int $runId) {}

    public static function current(VideoTrackingRun $run): bool
    {
        $state = app(VideoTrackingFeature::class)->state($run->tenant_id);
        if (! $state['enabled'] || ! $state['available'] || $state['epoch'] !== $run->tenant_epoch || $state['platform_epoch'] !== $run->platform_epoch) {
            return false;
        }
        $actor = User::query()->find($run->actor_id);
        if (! $actor) {
            return false;
        }
        try {
            app(TenantAccess::class)->manageTeam($actor, $run->tenant_id);
        } catch (Throwable) {
            return false;
        }

        return Report::query()->where('tenant_id', $run->tenant_id)->whereKey($run->report_id)->where('source_version', $run->source_version)->exists()
            && ReportMedia::query()->where('tenant_id', $run->tenant_id)->where('report_id', $run->report_id)->whereKey($run->media_id)->where('kind', 'video')->whereNull('retired_at')->exists()
            && VideoTrackingRun::query()->where('tenant_id', $run->tenant_id)->whereKey($run->id)->whereIn('status', ['queued', 'running'])->exists();
    }

    public function handle(TrackingAnalyzer $analyzer): void
    {
        $run = VideoTrackingRun::query()->where('tenant_id', $this->tenantId)->find($this->runId);
        if (! $run || ! in_array($run->status, ['queued', 'running'], true)) {
            return;
        }
        if (! self::current($run)) {
            $this->cancel();

            return;
        }
        // Atomic claim makes duplicate deliveries cheap and avoids duplicate CPU work.
        if (! VideoTrackingRun::query()->where('tenant_id', $this->tenantId)->whereKey($this->runId)->where('status', 'queued')->update(['status' => 'running', 'updated_at' => now()])) {
            return;
        }
        try {
            $result = $analyzer->analyze($run, fn () => self::current($run));
            $result = TrackingResult::validate($run, $result);
            $bytes = strlen(json_encode($result, JSON_THROW_ON_ERROR));
            if ($bytes > RequestVideoTracking::MAX_BYTES) {
                throw new \RuntimeException('tracking_output_limit');
            }
            DB::transaction(function () use ($run, $result, $bytes): void {
                DB::table('video_tracking_settings')->where('id', 1)->lockForUpdate()->first();
                Tenant::query()->whereKey($this->tenantId)->lock('FOR NO KEY UPDATE')->firstOrFail();
                Report::withTrashed()->where('tenant_id', $this->tenantId)->whereKey($run->report_id)->lockForUpdate()->first();
                if (! self::current($run)) {
                    $this->cancel();

                    return;
                }
                VideoTrackingRun::query()->where('tenant_id', $this->tenantId)->whereKey($this->runId)->where('status', 'running')->update(['status' => 'completed', 'result' => json_encode($result, JSON_THROW_ON_ERROR), 'bytes' => $bytes, 'updated_at' => now()]);
            });
        } catch (Throwable) {
            if (! self::current($run)) {
                $this->cancel();

                return;
            }
            VideoTrackingRun::query()->where('tenant_id', $this->tenantId)->whereKey($this->runId)->where('status', 'running')->update(['status' => 'failed', 'failure_code' => 'tracking_unavailable', 'bytes' => 0, 'updated_at' => now()]);
        }
    }

    private function cancel(): void
    {
        VideoTrackingRun::query()->where('tenant_id', $this->tenantId)->whereKey($this->runId)->whereIn('status', ['queued', 'running'])->update(['status' => 'cancelled', 'bytes' => 0, 'updated_at' => now()]);
    }

    public function failed(?Throwable $exception): void
    {
        VideoTrackingRun::query()->where('tenant_id', $this->tenantId)->whereKey($this->runId)->whereIn('status', ['queued', 'running'])->update(['status' => 'failed', 'failure_code' => 'tracking_unavailable', 'bytes' => 0, 'updated_at' => now()]);
    }
}
