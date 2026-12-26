<?php

namespace App\Modules\Reporting;

use App\Models\User;
use App\Modules\Audit\Audit;
use App\Modules\Identity\Tenant;
use App\Modules\Identity\TenantAccess;
use App\Modules\Media\MediaInput;
use App\Modules\Media\MediaStore;
use App\Modules\Media\PreparedMedia;
use App\Modules\Media\PrepareMedia;
use App\Modules\WorkManagement\WorkItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class SubmitReport
{
    public function __construct(private TenantAccess $access, private PrepareMedia $media) {}

    /** @param list<MediaInput> $inputs */
    public function execute(User $actor, int $tenantId, string $submissionKey, ?string $text, array $inputs, ?int $projectId = null, ?int $taskId = null): Report
    {
        $member = $this->access->member($actor, $tenantId);
        $text = trim($text ?? '');
        $this->valid(Str::isUuid($submissionKey) && mb_strlen($text) <= 10000 && ($text !== '' || count($inputs) > 0), 'أضف صوتًا أو صورة أو نصًا.');
        $videos = count(array_filter($inputs, fn (MediaInput $input) => $input->kind === 'video'));
        $audioCount = count(array_filter($inputs, fn (MediaInput $input) => $input->kind === 'audio'));
        $this->valid(count($inputs) <= 4 && $audioCount + $videos <= 1 && count(array_filter($inputs, fn (MediaInput $input) => $input->kind === 'image')) <= 3, 'يمكن إرسال صوت واحد أو فيديو واحد، وثلاث صور اختيارية.');
        $hasAudio = count(array_filter($inputs, fn (MediaInput $input) => $input->kind === 'audio')) > 0;
        $hasImages = count(array_filter($inputs, fn (MediaInput $input) => $input->kind === 'image')) > 0;
        $this->valid(! $hasImages || $hasAudio || $videos === 1, 'أضف تسجيلًا صوتيًا أو فيديو مع الصور. الصور مرفقات اختيارية ولا تُرسل وحدها.');
        $sourceHashes = array_map(fn (MediaInput $input) => [$input->kind, hash_file('sha256', $input->sourcePath)], $inputs);
        $identity = [$text, $sourceHashes, $projectId, $taskId];
        $hash = hash('sha256', json_encode($identity, JSON_THROW_ON_ERROR));
        $existing = Report::withTrashed()->where('tenant_id', $tenantId)->where('membership_id', $member->id)->where('submission_key', $submissionKey)->first();
        if ($existing) {
            $this->valid(! $existing->trashed(), 'هذا التقرير محذوف. أرسل تقريرًا جديدًا بمفتاح جديد.');
            $this->valid(hash_equals($existing->content_hash, $hash), 'استُخدم مفتاح الإرسال لمحتوى مختلف.');

            return $existing;
        }
        $prepared = [];
        $paths = [];
        try {
            foreach ($inputs as $input) {
                $prepared[] = $this->media->prepare($input);
                $paths[] = $prepared[array_key_last($prepared)]->path;
            }

            return DB::transaction(function () use ($actor, $tenantId, $submissionKey, $text, $hash, $projectId, $taskId, $prepared, $videos, &$paths) {
                $tenant = Tenant::query()->lockForUpdate()->findOrFail($tenantId);
                $member = $this->access->member($actor, $tenantId);
                $existing = Report::withTrashed()->where('tenant_id', $tenantId)->where('membership_id', $member->id)->where('submission_key', $submissionKey)->first();
                if ($existing) {
                    $this->valid(! $existing->trashed(), 'هذا التقرير محذوف. أرسل تقريرًا جديدًا بمفتاح جديد.');
                    $this->valid(hash_equals($existing->content_hash, $hash), 'استُخدم مفتاح الإرسال لمحتوى مختلف.');
                    app(MediaStore::class)->delete($paths);

                    return $existing;
                }
                $this->valid(Report::withTrashed()->where('tenant_id', $tenantId)->where('created_at', '>=', now(ReportActivity::ZONE)->startOfDay()->utc())->count() < $tenant->daily_report_limit, 'وصلت المؤسسة إلى حد التقارير اليومي.');
                $bytes = array_sum(array_map(fn (PreparedMedia $media) => $media->bytes, $prepared));
                $this->valid(ReportStorage::bytes($tenantId) + $bytes <= $tenant->storage_limit_mb * 1024 * 1024, 'وصلت المؤسسة إلى حد التخزين.');
                $projectId = $this->validateWork($tenantId, $projectId, $taskId);
                $report = Report::query()->create([
                    'tenant_id' => $tenantId, 'membership_id' => $member->id, 'submission_key' => $submissionKey,
                    'content_hash' => $hash, 'source_text' => $text ?: null, 'project_id' => $projectId, 'task_id' => $taskId,
                    'analysis_mode' => $videos === 1 ? 'video' : config('workforce.report_analysis'),
                    'reporting_domain' => $videos === 1 ? 'automotive' : $tenant->reporting_domain,
                ]);
                foreach ($prepared as $media) {
                    $path = app(MediaStore::class)->reference($tenantId.'/'.$report->id.'/'.basename($media->path));
                    $paths[] = $path;
                    app(MediaStore::class)->publish(Storage::disk('reports')->path($media->path), $path, $media->bytes, $media->sha256);
                    ReportMedia::query()->create([
                        'tenant_id' => $tenantId, 'report_id' => $report->id, 'path' => $path,
                        'kind' => $media->kind, 'mime' => $media->mime, 'bytes' => $media->bytes,
                        'duration' => $media->duration, 'sha256' => $media->sha256,
                    ]);
                }
                Audit::record($tenantId, $actor->id, 'report.submitted', 'report', $report->id);
                event(new ReportSubmitted($tenantId, $report->id, $report->source_version ?? 1, $report->analysis_mode));

                return $report;
            });
        } catch (Throwable $exception) {
            app(MediaStore::class)->delete($paths);
            throw $exception;
        } finally {
            Storage::disk('reports')->delete(array_map(fn (PreparedMedia $media) => $media->path, $prepared));
        }
    }

    public function validateWork(int $tenantId, ?int $projectId, ?int $taskId): ?int
    {
        if ($projectId !== null) {
            WorkItem::query()->where('tenant_id', $tenantId)->where('kind', 'project')->where('active', true)->findOrFail($projectId);
        }
        if ($taskId !== null) {
            $task = WorkItem::query()->where('tenant_id', $tenantId)->where('kind', 'task')->where('active', true)->findOrFail($taskId);
            if ($task->project_id !== null) {
                WorkItem::query()->where('tenant_id', $tenantId)->where('kind', 'project')->where('active', true)->findOrFail($task->project_id);
            }
            $this->valid($projectId === null || $task->project_id === null || $task->project_id === $projectId, 'المهمة لا تتبع المشروع المحدد.');
            $projectId ??= $task->project_id;
        }

        return $projectId;
    }

    private function valid(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['report' => $message]);
        }
    }
}
