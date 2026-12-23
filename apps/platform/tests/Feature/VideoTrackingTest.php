<?php

namespace Tests\Feature;

use App\Http\Middleware\EmployeeDeviceAccess;
use App\Models\User;
use App\Modules\Identity\ManageWorkforce;
use App\Modules\Identity\Membership;
use App\Modules\Media\ProcessVideoTracking;
use App\Modules\Media\PythonTrackingAnalyzer;
use App\Modules\Media\RequestVideoTracking;
use App\Modules\Media\TrackingAnalyzer;
use App\Modules\Media\TrackingResult;
use App\Modules\Media\VideoTrackingFeature;
use App\Modules\Media\VideoTrackingRun;
use App\Modules\Reporting\PurgeReport;
use App\Modules\Reporting\Report;
use App\Modules\Reporting\ReportMedia;
use App\Modules\Reporting\ReportStorage;
use App\Modules\Reporting\ReportVideoAsset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class VideoTrackingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Queue::fake();
        Storage::fake('reports');
        Cache::put(VideoTrackingFeature::WORKER_KEY, true, 180);
    }

    private function fixture(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ManageWorkforce::class)->createTenant($owner, 'Synthetic tracking company');
        $member = app(ManageWorkforce::class)->addEmployee($owner, $tenant->id, 'Synthetic tracking employee');
        $report = Report::query()->create(['tenant_id' => $tenant->id, 'membership_id' => $member->id, 'submission_key' => (string) Str::uuid(), 'content_hash' => str_repeat('a', 64), 'analysis_mode' => 'video'])->fresh();
        $media = ReportMedia::query()->create(['tenant_id' => $tenant->id, 'report_id' => $report->id, 'kind' => 'video', 'mime' => 'video/mp4', 'path' => $tenant->id.'/'.$report->id.'/synthetic-original.mp4', 'bytes' => 16, 'duration' => 1, 'sha256' => str_repeat('a', 64)]);
        $playback = ReportVideoAsset::query()->create(['tenant_id' => $tenant->id, 'report_id' => $report->id, 'media_id' => $media->id, 'kind' => 'playback', 'path' => $tenant->id.'/'.$report->id.'/synthetic-playback.mp4', 'mime' => 'video/mp4', 'bytes' => 16, 'offset_seconds' => 0]);
        Storage::disk('reports')->put($media->path, 'synthetic source');
        Storage::disk('reports')->put($playback->path, 'synthetic playback');

        return [$owner, $tenant, $member, $report, $media];
    }

    private function command(ReportMedia $media): array
    {
        return ['kind' => 'hands', 'media_id' => $media->id, 'source_version' => 1, 'request_key' => (string) Str::uuid()];
    }

    private static function trackingOutput(int $both = 4): array
    {
        $samples = [];
        for ($i = 0; $i < 5; $i++) {
            $samples[] = ['t' => $i * 200, 'hands' => $i < $both ? [array_fill(0, 21, [0.2, 0.3]), array_fill(0, 21, [0.6, 0.3])] : [array_fill(0, 21, [0.2, 0.3])], 'box' => null, 'both' => $i < $both];
        }

        return ['schema' => 'tracking-v1', 'kind' => 'hands', 'duration_ms' => 1000, 'step_ms' => 200, 'samples' => $samples];
    }

    public function test_default_off_and_only_company_owner_can_reverse_the_setting(): void
    {
        [$owner, $tenant, $member, $report, $media] = $this->fixture();
        $url = '/tenants/'.$tenant->id.'/video-tracking';
        $this->assertFalse(app(VideoTrackingFeature::class)->state($tenant->id)['enabled']);
        $this->actingAs($owner)->postJson('/tenants/'.$tenant->id.'/reports/'.$report->id.'/tracking', $this->command($media))->assertConflict();
        $employee = User::query()->findOrFail($member->user_id);
        // Exercise the management authorization beyond the device-login redirect.
        $this->withoutMiddleware(EmployeeDeviceAccess::class);
        $employee->forceFill(['email_verified_at' => now()])->save();
        $this->actingAs($employee)->postJson($url, ['enabled' => true])->assertForbidden();
        $manager = User::factory()->create(['company_id' => $tenant->id]);
        Membership::query()->create(['tenant_id' => $tenant->id, 'user_id' => $manager->id, 'role' => 'manager']);
        $this->actingAs($manager)->postJson($url, ['enabled' => true])->assertForbidden();
        $this->actingAs($owner)->post($url, ['enabled' => true])->assertRedirect();
        $run = app(RequestVideoTracking::class)->execute($owner, $tenant->id, $report->id, $this->command($media));
        $this->post($url, ['enabled' => false])->assertRedirect();
        $this->assertSame('cancelled', $run->fresh()->status);
        $this->assertSame(0, (int) $run->fresh()->getAttribute('bytes'));
        $this->assertSame('synthetic source', Storage::disk('reports')->get($media->path));
        $this->assertDatabaseHas('video_tracking_setting_changes', ['tenant_id' => $tenant->id, 'actor_id' => $owner->id, 'enabled' => false]);
        $this->post($url, ['enabled' => true])->assertRedirect();
        $this->assertSame('cancelled', $run->fresh()->status);
    }

    public function test_cross_company_foreign_media_employee_and_stale_source_requests_are_denied(): void
    {
        [$owner, $tenant, $member, $report, $media] = $this->fixture();
        [, $foreign, , $foreignReport, $foreignMedia] = $this->fixture();
        app(VideoTrackingFeature::class)->company($owner, $tenant->id, true);
        $this->actingAs($owner)->postJson('/tenants/'.$foreign->id.'/reports/'.$foreignReport->id.'/tracking', $this->command($foreignMedia))->assertNotFound();
        $base = '/tenants/'.$tenant->id.'/reports/'.$report->id.'/tracking';
        $this->postJson($base, $this->command($foreignMedia))->assertNotFound();
        $this->getJson($base.'?media_id='.$foreignMedia->id.'&source_version=1')->assertNotFound();
        $this->postJson($base, [...$this->command($media), 'source_version' => 2])->assertConflict();
        $employee = User::query()->findOrFail($member->user_id);
        $employee->forceFill(['email_verified_at' => now()])->save();
        $this->withoutMiddleware(EmployeeDeviceAccess::class);
        $this->actingAs($employee)->postJson($base, $this->command($media))->assertForbidden();
        $this->assertDatabaseCount('video_tracking_runs', 0);
    }

    public function test_idempotency_storage_reservation_limits_and_forged_worker_scope(): void
    {
        [$owner, $tenant, , $report, $media] = $this->fixture();
        app(VideoTrackingFeature::class)->company($owner, $tenant->id, true);
        $command = $this->command($media);
        $run = app(RequestVideoTracking::class)->execute($owner, $tenant->id, $report->id, $command);
        $again = app(RequestVideoTracking::class)->execute($owner, $tenant->id, $report->id, $command);
        $this->assertSame($run->id, $again->id);
        Queue::assertPushed(ProcessVideoTracking::class);
        $this->assertSame(32 + RequestVideoTracking::MAX_BYTES, ReportStorage::bytes($tenant->id));
        $analyzer = new class implements TrackingAnalyzer
        {
            public function analyze(VideoTrackingRun $run, callable $current): array
            {
                throw new \LogicException('Must not run');
            }
        };
        (new ProcessVideoTracking($tenant->id + 1000, $run->id))->handle($analyzer);
        $this->assertSame('queued', $run->fresh()->status);
        app(RequestVideoTracking::class)->execute($owner, $tenant->id, $report->id, $this->command($media));
        $this->expectException(ValidationException::class);
        app(RequestVideoTracking::class)->execute($owner, $tenant->id, $report->id, $this->command($media));
    }

    public function test_both_hands_time_coverage_threshold_is_exact_and_does_not_approve_reports(): void
    {
        [$owner, $tenant, , $report, $media] = $this->fixture();
        app(VideoTrackingFeature::class)->company($owner, $tenant->id, true);
        $run = app(RequestVideoTracking::class)->execute($owner, $tenant->id, $report->id, $this->command($media));
        $accepted = TrackingResult::validate($run, self::trackingOutput(4));
        $rejected = TrackingResult::validate($run, self::trackingOutput(3));
        $this->assertSame(80.0, $accepted['coverage_percent']);
        $this->assertTrue($accepted['accepted']);
        $this->assertSame(60.0, $rejected['coverage_percent']);
        $this->assertFalse($rejected['accepted']);
        $analyzer = new class implements TrackingAnalyzer
        {
            public array $output = [];

            public function analyze(VideoTrackingRun $run, callable $current): array
            {
                return $this->output;
            }
        };
        $analyzer->output = self::trackingOutput(4);
        (new ProcessVideoTracking($tenant->id, $run->id))->handle($analyzer);
        $this->assertSame('completed', $run->fresh()->status);
        $this->assertSame('pending', $report->fresh()->review_status);
        $this->assertSame('submitted', $report->fresh()->status);
        $this->assertDatabaseCount('report_service_facts', 0);
        $this->assertSame('synthetic source', Storage::disk('reports')->get($media->path));
        $url = '/tenants/'.$tenant->id.'/reports/'.$report->id.'/tracking?media_id='.$media->id.'&source_version=1';
        $response = $this->actingAs($owner)->getJson($url)->assertOk()->assertJsonPath('runs.0.result.accepted', true);
        $this->getJson($url.'&since='.$response->json('revision'))->assertOk()->assertJsonPath('unchanged', true)->assertJsonMissingPath('runs');
        app(VideoTrackingFeature::class)->company($owner, $tenant->id, false);
        $this->getJson($url)->assertOk()->assertJsonCount(0, 'runs');
        $this->assertNotNull($run->fresh()->result);
        app(PurgeReport::class)->execute($tenant->id, $report->id, $owner->id);
        $this->assertDatabaseMissing('video_tracking_runs', ['id' => $run->id]);
    }

    public function test_feature_disable_during_processing_discards_late_result(): void
    {
        [$owner, $tenant, , $report, $media] = $this->fixture();
        app(VideoTrackingFeature::class)->company($owner, $tenant->id, true);
        $run = app(RequestVideoTracking::class)->execute($owner, $tenant->id, $report->id, $this->command($media));
        $analyzer = new class implements TrackingAnalyzer
        {
            public $disable;

            public array $output = [];

            public function analyze(VideoTrackingRun $run, callable $current): array
            {
                ($this->disable)();

                return $this->output;
            }
        };
        $analyzer->disable = fn () => app(VideoTrackingFeature::class)->company($owner, $tenant->id, false);
        $analyzer->output = self::trackingOutput();
        (new ProcessVideoTracking($tenant->id, $run->id))->handle($analyzer);
        $this->assertSame('cancelled', $run->fresh()->status);
        $this->assertNull($run->fresh()->result);
    }

    public function test_source_edit_withdrawal_and_invalid_output_never_produce_a_false_acceptance(): void
    {
        [$owner, $tenant, , $report, $media] = $this->fixture();
        app(VideoTrackingFeature::class)->company($owner, $tenant->id, true);
        $run = app(RequestVideoTracking::class)->execute($owner, $tenant->id, $report->id, $this->command($media));
        $report->update(['source_version' => 2]);
        $analyzer = new class implements TrackingAnalyzer
        {
            public function analyze(VideoTrackingRun $run, callable $current): array
            {
                throw new \LogicException('Must not run');
            }
        };
        (new ProcessVideoTracking($tenant->id, $run->id))->handle($analyzer);
        $this->assertSame('cancelled', $run->fresh()->status);
        $next = app(RequestVideoTracking::class)->execute($owner, $tenant->id, $report->id, [...$this->command($media), 'source_version' => 2]);
        $bad = new class implements TrackingAnalyzer
        {
            public function analyze(VideoTrackingRun $run, callable $current): array
            {
                return ['accepted' => true, 'coverage_percent' => 100];
            }
        };
        (new ProcessVideoTracking($tenant->id, $next->id))->handle($bad);
        $this->assertSame('failed', $next->fresh()->status);
        $this->assertNull($next->fresh()->result);
        $last = app(RequestVideoTracking::class)->execute($owner, $tenant->id, $report->id, [...$this->command($media), 'source_version' => 2]);
        $report->delete();
        (new ProcessVideoTracking($tenant->id, $last->id))->handle($analyzer);
        $this->assertSame('cancelled', $last->fresh()->status);
    }

    public function test_platform_kill_switch_requires_mfa_and_password_and_is_audited_without_impersonation(): void
    {
        [$owner, $tenant, , $report, $media] = $this->fixture();
        app(VideoTrackingFeature::class)->company($owner, $tenant->id, true);
        $run = app(RequestVideoTracking::class)->execute($owner, $tenant->id, $report->id, $this->command($media));
        $this->actingAs($owner)->post('/platform/video-tracking', ['enabled' => false])->assertForbidden();
        $admin = User::factory()->create(['platform_admin' => true]);
        $this->actingAs($admin)->post('/platform/video-tracking', ['enabled' => false])->assertRedirect('/settings/security');
        $admin->forceFill(['two_factor_secret' => encrypt('SYNTHETICSECRET'), 'two_factor_confirmed_at' => now()])->save();
        $this->actingAs($admin->fresh())->post('/platform/video-tracking', ['enabled' => false])->assertRedirect(route('password.confirm'));
        $this->withSession(['auth.password_confirmed_at' => now()->timestamp])->post('/platform/video-tracking', ['enabled' => false])->assertRedirect();
        $this->assertFalse(app(VideoTrackingFeature::class)->state($tenant->id)['available']);
        $this->assertSame('cancelled', $run->fresh()->status);
        $this->assertDatabaseHas('video_tracking_setting_changes', ['tenant_id' => null, 'actor_id' => $admin->id, 'enabled' => false]);
        $this->assertSame($admin->id, auth()->id());
        $this->assertDatabaseMissing('memberships', ['user_id' => $admin->id]);
    }

    public function test_real_python_adapter_processes_a_synthetic_clip_without_approving_the_report(): void
    {
        if (! is_executable((string) config('tracking.python'))) {
            $this->markTestSkipped('The optional tracking Python runtime is not installed in this PHP container.');
        }
        [$owner, $tenant, , $report, $media] = $this->fixture();
        $asset = ReportVideoAsset::query()->where('tenant_id', $tenant->id)->where('media_id', $media->id)->where('kind', 'playback')->firstOrFail();
        $encoder = new Process(['ffmpeg', '-nostdin', '-v', 'error', '-y', '-f', 'lavfi', '-i', 'color=c=black:s=320x180:r=24:d=1', '-c:v', 'libx264', '-threads', '1', '-pix_fmt', 'yuv420p', Storage::disk('reports')->path($asset->path)]);
        $encoder->setTimeout(20)->mustRun();
        app(VideoTrackingFeature::class)->company($owner, $tenant->id, true);
        $run = app(RequestVideoTracking::class)->execute($owner, $tenant->id, $report->id, $this->command($media));
        (new ProcessVideoTracking($tenant->id, $run->id))->handle(app(PythonTrackingAnalyzer::class));
        $this->assertSame('completed', $run->fresh()->status);
        $this->assertSame(0.0, (float) $run->fresh()->result['coverage_percent']);
        $this->assertFalse($run->fresh()->result['accepted']);
        $this->assertSame('pending', $report->fresh()->review_status);
        $this->assertSame('synthetic source', Storage::disk('reports')->get($media->path));
    }

    public function test_adapter_bounds_output_time_and_cancellation_and_redacts_failures(): void
    {
        [$owner, $tenant, , $report, $media] = $this->fixture();
        app(VideoTrackingFeature::class)->company($owner, $tenant->id, true);
        $run = app(RequestVideoTracking::class)->execute($owner, $tenant->id, $report->id, $this->command($media));
        $script = Storage::disk('reports')->path('synthetic-tracking-probe.php');
        foreach (['output', 'cancel', 'timeout'] as $case) {
            file_put_contents($script, $case === 'output' ? '<?php echo str_repeat("x", 450000);' : '<?php usleep(2000000);');
            config(['tracking.python' => PHP_BINARY, 'tracking.script' => $script, 'tracking.timeout' => $case === 'timeout' ? 0.2 : 5]);
            $started = microtime(true);
            try {
                app(PythonTrackingAnalyzer::class)->analyze($run, fn () => $case !== 'cancel');
                $this->fail('The bounded adapter must reject '.$case);
            } catch (\RuntimeException $exception) {
                $this->assertSame('tracking_unavailable', $exception->getMessage());
                $this->assertNull($exception->getPrevious());
            }
            $this->assertLessThan(5, microtime(true) - $started);
        }
    }

    public function test_public_fixture_preview_is_opt_in_and_unavailable_in_production(): void
    {
        $disk = Storage::disk('reports');
        $disk->put('isolated-demo/app/tracking-demo/demo.json', json_encode(['sourceName' => 'Synthetic public fixture', 'runs' => []], JSON_THROW_ON_ERROR));
        $storage = storage_path();
        $this->app->useStoragePath($disk->path('isolated-demo'));
        try {
            $this->app->instance('env', 'local');
            config(['tracking.demo' => false]);
            $this->getJson('http://localhost/demo/tracking')->assertNotFound();
            config(['tracking.demo' => true]);
            $this->app->instance('env', 'production');
            $this->getJson('http://localhost/demo/tracking')->assertNotFound();
            $this->getJson('http://localhost/demo/tracking/video')->assertNotFound();
            $this->app->instance('env', 'local');
            $this->get('http://localhost/demo/tracking')->assertOk()->assertInertia(fn (Assert $page) => $page->component('demo/tracking')->where('demo.sourceName', 'Synthetic public fixture'));
        } finally {
            $this->app->useStoragePath($storage);
            $this->app->instance('env', 'testing');
        }
    }
}
