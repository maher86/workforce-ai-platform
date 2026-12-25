<?php

namespace App\Modules\Media;

use App\Models\User;
use App\Modules\Identity\Tenant;
use App\Modules\Identity\TenantAccess;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class VideoTrackingFeature
{
    public const WORKER_KEY = 'workforce:video-tracking:worker-v1';

    /** @return array{enabled: bool, available: bool, ready: bool, epoch: int, platform_epoch: int} */
    public function state(int $tenantId): array
    {
        $tenant = Tenant::query()->find($tenantId);
        $platform = DB::table('video_tracking_settings')->where('id', 1)->first();

        return ['enabled' => (bool) $tenant?->getAttribute('video_tracking_enabled'), 'available' => (bool) $platform?->enabled,
            'ready' => (bool) Cache::get(self::WORKER_KEY, false), 'epoch' => (int) $tenant?->getAttribute('video_tracking_epoch'), 'platform_epoch' => (int) $platform?->epoch];
    }

    public function company(User $actor, int $tenantId, bool $enabled): void
    {
        abort_unless(app(TenantAccess::class)->manageTeam($actor, $tenantId)->role === 'owner', 403);
        DB::transaction(function () use ($actor, $tenantId, $enabled): void {
            DB::table('video_tracking_settings')->where('id', 1)->lockForUpdate()->first();
            $tenant = Tenant::query()->whereKey($tenantId)->lock('FOR NO KEY UPDATE')->firstOrFail();
            if ((bool) $tenant->getAttribute('video_tracking_enabled') === $enabled) {
                return;
            }
            $tenant->forceFill(['video_tracking_enabled' => $enabled, 'video_tracking_epoch' => (int) $tenant->getAttribute('video_tracking_epoch') + 1])->save();
            VideoTrackingRun::query()->where('tenant_id', $tenantId)->whereIn('status', ['queued', 'running'])->update(['status' => 'cancelled', 'bytes' => 0, 'updated_at' => now()]);
            DB::table('video_tracking_setting_changes')->insert(['tenant_id' => $tenantId, 'actor_id' => $actor->id, 'enabled' => $enabled, 'created_at' => now()]);
        });
    }

    public function platform(User $actor, bool $enabled): void
    {
        abort_unless($actor->platform_admin && ! $actor->employee_only && $actor->company_id === null && $actor->hasVerifiedEmail() && $actor->hasEnabledTwoFactorAuthentication(), 403);
        DB::transaction(function () use ($actor, $enabled): void {
            $setting = DB::table('video_tracking_settings')->where('id', 1)->lockForUpdate()->first();
            if ((bool) $setting?->enabled === $enabled) {
                return;
            }
            DB::table('video_tracking_settings')->where('id', 1)->update(['enabled' => $enabled, 'epoch' => (int) $setting?->epoch + 1]);
            VideoTrackingRun::query()->whereIn('status', ['queued', 'running'])->update(['status' => 'cancelled', 'bytes' => 0, 'updated_at' => now()]);
            DB::table('video_tracking_setting_changes')->insert(['tenant_id' => null, 'actor_id' => $actor->id, 'enabled' => $enabled, 'created_at' => now()]);
        });
    }
}
