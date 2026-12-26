<?php

namespace App\Modules\AIProcessing;

use App\Modules\Audit\Audit;
use App\Modules\Identity\Membership;
use App\Modules\Media\MediaScratch;
use App\Modules\Media\PrepareReportVideo;
use App\Modules\Reporting\Report;
use App\Modules\Reporting\ReportLocks;
use App\Modules\Reporting\ReportOutput;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class ProcessReport implements ShouldQueue
{
    use Queueable;

    public const TEXT_QUEUE = 'report-text';

    public const VIDEO_QUEUE = 'report-video';

    public int $tries = 3;

    public int $timeout = 60;

    public int $sourceVersion = 1;

    public function __construct(public int $tenantId, public int $reportId, int $sourceVersion = 1)
    {
        $this->sourceVersion = $sourceVersion;
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [10, 30, 90];
    }

    public function handle(ReportPipeline $pipeline, ReportAI $ai): void
    {
        $lock = ReportLocks::make($this->tenantId, $this->reportId);
        if (! $lock->get()) {
            $this->release(5);

            return;
        }
        $scratch = null;
        try {
            $report = Report::query()->where('tenant_id', $this->tenantId)->find($this->reportId);
            if (! $report || $report->source_version !== $this->sourceVersion || in_array($report->status, ['ready', 'failed'], true)) {
                return;
            }
            $active = Membership::query()->where('tenant_id', $this->tenantId)->where('active', true)->whereKey($report->membership_id)->exists();
            if (! $active) {
                $report->update(['status' => 'failed', 'failure_code' => 'membership_inactive']);

                return;
            }
            $report->update(['status' => 'processing', 'processing_started_at' => now()]);
            $stage = $pipeline->next($report);
            if ($stage === null) {
                $report->update(['status' => 'ready', 'failure_code' => null, 'processing_started_at' => null]);
                Audit::record($this->tenantId, null, 'report.ready', 'report', $report->id);

                return;
            }
            if (isset($stage['context']['path']) || ! empty($stage['context']['frames'])) {
                $scratch = new MediaScratch;
                if (isset($stage['context']['path'])) {
                    $stage['context']['path'] = $scratch->localize($stage['context']['path']);
                }
                foreach ($stage['context']['frames'] ?? [] as $index => $frame) {
                    $stage['context']['frames'][$index]['path'] = $scratch->localize($frame['path']);
                }
            }
            $started = hrtime(true);
            $result = $stage['kind'] === 'video_prepare'
                ? app(PrepareReportVideo::class)->execute($report, (int) $stage['context']['media_id'])
                : ($report->analysis_mode === 'video' && $stage['kind'] === 'translation' && $pipeline->sources($report) === []
                    ? new StageResult(['english' => '', 'uncertainties' => ['No intelligible employee speech or text is available.']], 'no-video-speech-v1', [], 'policy')
                    : ($stage['kind'] === 'structured' && $pipeline->sources($report) === []
                ? new StageResult(['summary' => 'Image-only submission. Supporting observations require human review; no quantities or completion are established.', 'claims' => [], 'uncertainties' => ['No employee text or speech provides work quantities or completion claims.']], 'image-only-policy-v1', [], 'policy')
                : $ai->run($stage['kind'], $stage['context'])));
            $pipeline->validate($report, $stage['kind'], $result->payload);
            $duration = (int) ((hrtime(true) - $started) / 1000000);
            DB::transaction(function () use ($report, $stage, $result, $duration) {
                $current = Report::query()->where('tenant_id', $this->tenantId)->lockForUpdate()->find($report->id);
                if (! $current || $current->source_version !== $report->source_version || $current->status === 'failed' || ! Membership::query()->where('tenant_id', $this->tenantId)->where('active', true)->whereKey($current->membership_id)->exists()) {
                    return;
                }
                ReportOutput::query()->firstOrCreate(['report_id' => $report->id, 'stage' => $stage['key']], [
                    'tenant_id' => $this->tenantId, 'provider' => $result->provider ?? (string) config('workforce.ai_provider'),
                    'model' => $result->model, 'prompt_version' => str_starts_with($stage['kind'], 'video') ? 'workforce-automotive-video-v1' : ($stage['kind'] === 'translation' ? ($report->reporting_domain === 'automotive' ? 'workforce-automotive-v1' : 'workforce-v2') : 'workforce-v1'), 'schema_version' => $stage['kind'] === 'structured' ? '2' : '1',
                    'payload' => $result->payload, 'usage' => [...$result->usage, 'stage_duration_ms' => $duration],
                ]);
                $current->touch();
            });
        } catch (Throwable $exception) {
            // Queue exception payloads must never contain employee evidence/API responses.
            $safeReason = in_array($exception->getMessage(), ['video_preparation_timeout', 'video_preparation_failed'], true) ? 'report_stage_failed:'.$exception->getMessage() : 'report_stage_failed';
            throw new RuntimeException($safeReason);
        } finally {
            try {
                $scratch?->close();
            } finally {
                $lock->release();
            }
        }
        // One API stage per bounded job; persisted stages survive retries/restarts.
        $continuation = self::dispatch($this->tenantId, $this->reportId, $this->sourceVersion);
        if ($report->analysis_mode === 'video') {
            $continuation->onQueue(self::VIDEO_QUEUE);
        }
        if ($report->analysis_mode === 'text' && in_array($stage['kind'], ['transcript', 'translation'], true)) {
            $continuation->onQueue(self::TEXT_QUEUE);
        }
    }

    public function failed(?Throwable $exception): void
    {
        $changed = Report::query()->where('tenant_id', $this->tenantId)->whereKey($this->reportId)->where('source_version', $this->sourceVersion)->where('status', '!=', 'ready')
            ->update(['status' => 'failed', 'failure_code' => 'processing_failed', 'processing_started_at' => null]);
        if ($changed > 0) {
            Audit::record($this->tenantId, null, 'report.failed', 'report', $this->reportId);
        }
    }
}
