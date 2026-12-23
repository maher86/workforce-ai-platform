<?php

namespace App\Modules\Media;

use App\Models\User;
use App\Modules\Identity\Tenant;
use App\Modules\Identity\TenantAccess;
use App\Modules\Reporting\Report;
use App\Modules\Reporting\ReportActivity;
use App\Modules\Reporting\ReportMedia;
use App\Modules\Reporting\ReportStorage;
use App\Modules\Reporting\ReportVideoAsset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

class RequestVideoTracking
{
    public const MAX_BYTES = 393216;

    /** @param array<string, mixed> $command */
    public function execute(User $actor, int $tenant, int $reportId, array $command): VideoTrackingRun
    {
        app(TenantAccess::class)->manageTeam($actor, $tenant);
        $data = Validator::make($command, ['kind' => 'required|in:hands,object', 'media_id' => 'required|integer|min:1', 'source_version' => 'required|integer|min:1', 'request_key' => 'required|uuid',
            'label' => 'nullable|string|max:80', 'start_ms' => 'required_if:kind,object|integer|min:0|max:59999', 'box' => 'required_if:kind,object|array:x,y,w,h',
            'box.x' => 'required_with:box|numeric|min:0|max:0.98', 'box.y' => 'required_with:box|numeric|min:0|max:0.98', 'box.w' => 'required_with:box|numeric|min:0.02|max:1', 'box.h' => 'required_with:box|numeric|min:0.02|max:1'])->validate();
        $options = $data['kind'] === 'object' ? ['label' => $data['label'] ?? '', 'start_ms' => (int) $data['start_ms'], 'box' => array_map(fn ($value) => round((float) $value, 6), $data['box'])] : [];
        if ($data['kind'] === 'object') {
            $box = $options['box'] ?? [];
            if ($box['x'] + $box['w'] > 1.000001 || $box['y'] + $box['h'] > 1.000001) {
                throw ValidationException::withMessages(['tracking' => 'حدد القطعة داخل الفيديو.']);
            }
        }
        $hash = hash('sha256', json_encode([$actor->id, $reportId, (int) $data['media_id'], (int) $data['source_version'], $data['kind'], $options], JSON_THROW_ON_ERROR));
        $run = DB::transaction(function () use ($actor, $tenant, $reportId, $data, $options, $hash): VideoTrackingRun {
            DB::table('video_tracking_settings')->where('id', 1)->lockForUpdate()->first();
            $company = Tenant::query()->whereKey($tenant)->lock('FOR NO KEY UPDATE')->firstOrFail();
            $state = app(VideoTrackingFeature::class)->state($tenant);
            abort_unless($state['enabled'] && $state['available'] && $state['ready'], 409, 'Video tracking is disabled or its worker is unavailable.');
            $report = Report::query()->where('tenant_id', $tenant)->findOrFail($reportId);
            abort_unless($report->source_version === (int) $data['source_version'], 409);
            $media = ReportMedia::query()->where('tenant_id', $tenant)->where('report_id', $reportId)->where('kind', 'video')->whereNull('retired_at')->findOrFail((int) $data['media_id']);
            abort_unless(ReportVideoAsset::query()->where('tenant_id', $tenant)->where('report_id', $reportId)->where('media_id', $media->id)->where('kind', 'playback')->exists(), 409, 'Video playback is still being prepared.');
            if ($data['kind'] === 'object') {
                abort_unless(($options['start_ms'] ?? 0) < (float) $media->getAttribute('duration') * 1000, 422);
            }
            $existing = VideoTrackingRun::query()->where('tenant_id', $tenant)->where('request_key', $data['request_key'])->first();
            if ($existing) {
                if (! hash_equals($existing->request_hash, $hash)) {
                    throw ValidationException::withMessages(['tracking' => 'استُخدم مفتاح الطلب لمحتوى آخر.']);
                }

                return $existing;
            }
            $runs = VideoTrackingRun::query()->where('tenant_id', $tenant);
            if ((clone $runs)->whereIn('status', ['queued', 'running'])->count() >= 2
                || (clone $runs)->where('report_id', $reportId)->count() >= 20
                || (clone $runs)->where('created_at', '>=', now(ReportActivity::ZONE)->startOfDay()->utc())->count() >= 200
                || ReportStorage::bytes($tenant) + self::MAX_BYTES > $company->storage_limit_mb * 1024 * 1024) {
                throw ValidationException::withMessages(['tracking' => 'وصل التحليل إلى حد الاستخدام أو التخزين. حاول لاحقًا.']);
            }

            return VideoTrackingRun::query()->create(['tenant_id' => $tenant, 'report_id' => $reportId, 'media_id' => $media->id, 'actor_id' => $actor->id, 'source_version' => $report->source_version,
                'tenant_epoch' => $state['epoch'], 'platform_epoch' => $state['platform_epoch'], 'request_key' => $data['request_key'], 'request_hash' => $hash, 'kind' => $data['kind'], 'status' => 'queued', 'options' => $options, 'bytes' => self::MAX_BYTES]);
        });
        if ($run->wasRecentlyCreated && $run->status === 'queued') {
            try {
                ProcessVideoTracking::dispatch($tenant, $run->id)->onQueue('video-tracking');
            } catch (Throwable) { /* Queued rows are recovered by the scheduler. */
            }
        }

        return $run;
    }
}
