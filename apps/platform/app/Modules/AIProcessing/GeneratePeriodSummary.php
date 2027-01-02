<?php

namespace App\Modules\AIProcessing;

use App\Models\User;
use App\Modules\Audit\Audit;
use App\Modules\Identity\Tenant;
use App\Modules\Identity\TenantAccess;
use App\Modules\Media\MediaStore;
use App\Modules\Reporting\PeriodSummary;
use App\Modules\Reporting\ReportStorage;
use Illuminate\Cache\Repository;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class GeneratePeriodSummary implements ShouldQueue
{
    use Queueable;

    // A provider timeout has an unknown billing outcome. Never automatically repeat a paid generation.
    public int $tries = 1;

    public int $timeout = 90;

    public int $lockWait = 0;

    public function __construct(public int $tenantId, public int $summaryId, public int $generation = 1) {}

    public function handle(ReportAI $ai, MediaStore $store): void
    {
        $cache = Cache::store('redis');
        if (! $cache instanceof Repository || ! $cache->getStore() instanceof LockProvider) {
            throw new RuntimeException('summary_lock_unavailable');
        }
        $lock = $cache->getStore()->lock('workforce:'.app()->environment().':summary:'.$this->tenantId.':'.$this->summaryId, 120);
        if (! $lock->get()) {
            // A timed-out worker's lock may outlive it. Do not lose an explicit retry while waiting.
            if ($this->lockWait < 12) {
                $next = new self($this->tenantId, $this->summaryId, $this->generation);
                $next->lockWait = $this->lockWait + 1;
                dispatch($next)->delay(15);
            }

            return;
        }
        $file = null;
        try {
            $summary = PeriodSummary::query()->where('tenant_id', $this->tenantId)->find($this->summaryId);
            if (! $summary || $summary->status === 'ready') {
                return;
            }
            app(TenantAccess::class)->employee(User::query()->findOrFail($summary->requested_by), $this->tenantId, $summary->membership_id);
            $snapshot = $summary->snapshot;
            if ($summary->result === null) {
                if ($summary->status !== 'pending' || $summary->generation_attempts !== $this->generation - 1) {
                    return;
                }
                $summary->update(['status' => 'generating', 'generation_attempts' => $this->generation]);
                $result = $snapshot['sources'] === [] ? new StageResult(['activities' => [], 'uncertainties' => ['No employee text or speech is available for this period.']], 'no-source-policy-v1', [], 'policy') : $ai->run('period_summary', ['data' => ['sources' => $snapshot['sources']]]);
                PeriodSummaryOutput::validate($result->payload, $snapshot['sources']);
                app(TenantAccess::class)->employee(User::query()->findOrFail($summary->requested_by), $this->tenantId, $summary->membership_id);
                // Durable checkpoint before S3 publication. Storage retries reuse these exact bytes.
                $summary->update(['status' => 'publishing', 'result' => [...$snapshot, 'generated_at' => now()->toIso8601String(), 'analysis' => $result->payload, 'provenance' => ['model' => $result->model, 'provider' => $result->provider ?? config('workforce.ai_provider'), 'prompt_version' => 'employee-period-v1', 'schema_version' => '1', 'usage' => $result->usage]]]);
            }
            $bytes = json_encode($summary->result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            $file = tempnam(sys_get_temp_dir(), 'summary-');
            if ($file === false) {
                throw new RuntimeException('summary_storage_failed');
            }
            chmod($file, 0600);
            file_put_contents($file, $bytes);
            $reference = $summary->storage_path ?? $store->reference('summaries/'.$this->tenantId.'/'.$summary->membership_id.'/'.$summary->period_start.'/'.$summary->id.'.json');
            $hash = hash('sha256', $bytes);
            DB::transaction(function () use ($summary, $bytes, $hash): void {
                $tenant = Tenant::query()->lockForUpdate()->findOrFail($this->tenantId);
                $used = ReportStorage::bytes($this->tenantId) - ($summary->bytes ?? 0);
                if ($used + strlen($bytes) > $tenant->storage_limit_mb * 1024 * 1024) {
                    throw new RuntimeException('summary_storage_limit');
                }
                // Reserve bytes under the same tenant lock used by report uploads.
                $summary->update(['bytes' => strlen($bytes), 'sha256' => $hash]);
            });
            $store->publish($file, $reference, strlen($bytes), $hash);
            $summary->update(['status' => 'ready', 'storage_path' => $reference, 'sha256' => $hash, 'bytes' => strlen($bytes), 'failure_code' => null]);
            Audit::record($this->tenantId, $summary->requested_by, 'summary.ready', 'period_summary', $summary->id);
        } catch (Throwable) {
            PeriodSummary::query()->where('tenant_id', $this->tenantId)->whereKey($this->summaryId)->where('generation_attempts', $this->generation)->where('status', '!=', 'ready')->update(['status' => 'failed', 'failure_code' => 'summary_generation_failed']);
            // No provider responses, evidence or credentials in queue exceptions.
            throw new RuntimeException('summary_generation_failed');
        } finally {
            if (is_string($file)) {
                @unlink($file);
            }
            $lock->release();
        }
    }

    public function failed(?Throwable $exception): void
    {
        PeriodSummary::query()->where('tenant_id', $this->tenantId)->whereKey($this->summaryId)->where('generation_attempts', $this->generation)->where('status', '!=', 'ready')->update(['status' => 'failed', 'failure_code' => 'summary_generation_failed']);
    }
}
