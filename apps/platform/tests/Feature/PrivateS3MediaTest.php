<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\AIProcessing\GeneratePeriodSummary;
use App\Modules\AIProcessing\ProcessReport;
use App\Modules\AIProcessing\ReportAI;
use App\Modules\AIProcessing\ReportPipeline;
use App\Modules\Identity\EmployeeActivation;
use App\Modules\Identity\ManageWorkforce;
use App\Modules\Identity\Membership;
use App\Modules\Identity\Tenant;
use App\Modules\Identity\UpdateEmployeeProfile;
use App\Modules\Media\MediaInput;
use App\Modules\Media\MediaScratch;
use App\Modules\Media\MediaStore;
use App\Modules\Media\PrepareReportVideo;
use App\Modules\Media\PythonTrackingAnalyzer;
use App\Modules\Media\VideoTrackingRun;
use App\Modules\Reporting\ChangeEmployeeReport;
use App\Modules\Reporting\PeriodSummary;
use App\Modules\Reporting\PurgeReport;
use App\Modules\Reporting\Report;
use App\Modules\Reporting\ReportActivity;
use App\Modules\Reporting\ReportMedia;
use App\Modules\Reporting\ReportOutput;
use App\Modules\Reporting\ReportStorage;
use App\Modules\Reporting\ReportVideoAsset;
use App\Modules\Reporting\SubmitReport;
use Aws\CommandInterface;
use Aws\S3\S3Client;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Flysystem\UnableToReadFile;
use PHPUnit\Framework\AssertionFailedError;
use Psr\Http\Message\RequestInterface;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/** Uses the real AWS SDK/Flysystem adapter against an isolated S3-compatible service. */
class PrivateS3MediaTest extends TestCase
{
    use RefreshDatabase;

    private string $temporary;

    protected function setUp(): void
    {
        parent::setUp();
        if (! getenv('MEDIA_S3_INTEGRATION')) {
            $this->markTestSkipped('Set MEDIA_S3_INTEGRATION=1 with the isolated S3 service.');
        }
        if (! in_array(config('filesystems.disks.reports_s3.endpoint'), ['http://s3:9000', 'http://127.0.0.1:19000'], true)
            || config('filesystems.disks.reports_s3.bucket') !== 'synthetic-media'
            || config('filesystems.disks.reports_s3.key') !== 'synthetic-access'
            || config('filesystems.disks.reports_s3.secret') !== 'synthetic-secret-only') {
            throw new RuntimeException('Refusing S3 integration tests outside the isolated synthetic service.');
        }
        $this->withoutVite();
        Queue::fake();
        Storage::fake('reports');
        $this->temporary = sys_get_temp_dir().'/synthetic-s3-'.Str::uuid();
        mkdir($this->temporary, 0700);
        config(['media.backend' => 's3', 'media.prefix' => 'synthetic-'.Str::uuid(), 'media.scratch' => $this->temporary.'/scratch']);
        $client = new S3Client([
            'version' => 'latest', 'region' => config('filesystems.disks.reports_s3.region'),
            'endpoint' => config('filesystems.disks.reports_s3.endpoint'), 'use_path_style_endpoint' => true,
            'credentials' => ['key' => config('filesystems.disks.reports_s3.key'), 'secret' => config('filesystems.disks.reports_s3.secret')],
        ]);
        $bucket = (string) config('filesystems.disks.reports_s3.bucket');
        if (! $client->doesBucketExistV2($bucket)) {
            $client->createBucket(['Bucket' => $bucket]);
        }
    }

    protected function tearDown(): void
    {
        if (isset($this->temporary)) {
            Storage::disk('reports_s3')->deleteDirectory((string) config('media.prefix'));
            File::deleteDirectory($this->temporary);
        }
        parent::tearDown();
    }

    /** @return array{User, Tenant, Membership, User} */
    private function workforce(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ManageWorkforce::class)->createTenant($owner, 'Synthetic S3 company');
        $member = app(ManageWorkforce::class)->addEmployee($owner, $tenant->id, 'Synthetic S3 reporter');

        return [$owner, $tenant, $member, User::query()->findOrFail($member->user_id)];
    }

    private function fixture(string $kind, bool $speech = false): MediaInput
    {
        $path = $this->temporary.'/'.Str::uuid().match ($kind) {
            'video' => '.mp4', 'image' => '.jpg', default => '.m4a'
        };
        $command = ['ffmpeg', '-v', 'error', '-f', 'lavfi', '-i', $kind === 'audio' ? 'sine=frequency=440:sample_rate=24000' : 'color=c=navy:size=320x180:rate=12'];
        if ($kind === 'video' && $speech) {
            $command = [...$command, '-f', 'lavfi', '-i', 'sine=frequency=440:sample_rate=24000'];
        }
        $command = $kind === 'image' ? [...$command, '-frames:v', '1'] : [...$command, '-t', '1'];
        (new Process([...$command, '-threads', '1', '-y', $path]))->setTimeout(15)->mustRun();

        return new MediaInput($path, $kind);
    }

    public function test_real_s3_audio_images_profile_and_legacy_reads_survive_backend_switch(): void
    {
        [$owner, $tenant, $member, $employee] = $this->workforce();
        $report = app(SubmitReport::class)->execute($employee, $tenant->id, (string) Str::uuid(), 'Synthetic evidence', [$this->fixture('audio'), $this->fixture('image')]);
        $media = ReportMedia::query()->where('tenant_id', $tenant->id)->get();
        $this->assertCount(2, $media);
        foreach ($media as $item) {
            $this->assertStringStartsWith('s3:synthetic-', $item->path);
            app(MediaStore::class)->verify($item->path, $item->bytes, $item->sha256);
            $this->assertSame('private', Storage::disk('reports_s3')->getVisibility(substr($item->path, 3)));
            $this->actingAs($owner)->get('/tenants/'.$tenant->id.'/reports/'.$report->id.'/media/'.$item->id)->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertHeader('X-Content-Type-Options', 'nosniff');
        }
        app(UpdateEmployeeProfile::class)->execute($owner, $tenant->id, $member->id, [], $this->fixture('image'));
        $this->actingAs($owner)->get('/tenants/'.$tenant->id.'/employees/'.$member->id.'/photo')->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        config(['media.backend' => 'local']);
        $this->get('/tenants/'.$tenant->id.'/reports/'.$report->id.'/media/'.$media[0]->id)->assertOk();
        $prefix = config('media.prefix');
        config(['media.prefix' => '']);
        try {
            $legacy = app(SubmitReport::class)->execute($employee, $tenant->id, (string) Str::uuid(), null, [$this->fixture('audio')]);
        } finally {
            config(['media.prefix' => $prefix]);
        }
        $legacyMedia = ReportMedia::query()->where('report_id', $legacy->id)->sole();
        $this->assertFalse(str_starts_with($legacyMedia->path, 's3:'));
        config(['media.backend' => 's3']);
        $this->get('/tenants/'.$tenant->id.'/reports/'.$legacy->id.'/media/'.$legacyMedia->id)->assertOk();
        $this->assertSame([], Storage::disk('reports')->allFiles('.incoming'));
    }

    public function test_video_derivatives_ranges_and_denials_happen_before_storage_access(): void
    {
        [$owner, $tenant, $member, $employee] = $this->workforce();
        [$foreignOwner, $foreign] = $this->workforce();
        $report = app(SubmitReport::class)->execute($employee, $tenant->id, (string) Str::uuid(), null, [$this->fixture('video', true)]);
        $media = ReportMedia::query()->where('report_id', $report->id)->sole();
        app(PrepareReportVideo::class)->execute($report->fresh(), $media->id);
        $assets = ReportVideoAsset::query()->where('report_id', $report->id)->get();
        $this->assertCount(8, $assets);
        $playback = $assets->firstWhere('kind', 'playback');
        $url = '/tenants/'.$tenant->id.'/reports/'.$report->id.'/media/'.$media->id.'/assets/'.$playback->id;
        $firstRange = $this->actingAs($owner)->get($url, ['Range' => 'bytes=0-9'])->assertStatus(206)->assertHeader('Content-Length', '10');
        $etag = $firstRange->headers->get('ETag');
        $modified = $firstRange->headers->get('Last-Modified');
        $this->assertNotNull($etag);
        $this->assertNotNull($modified);
        $this->get($url, ['Range' => 'bytes=10-19', 'If-Range' => $etag])->assertStatus(206)->assertHeader('Content-Length', '10');
        $this->get($url, ['Range' => 'bytes=10-19', 'If-Range' => $modified])->assertStatus(206)->assertHeader('Content-Length', '10');
        $this->get($url, ['Range' => 'bytes=-10'])->assertStatus(206)->assertHeader('Content-Length', '10');
        $this->get($url, ['Range' => 'bytes=999999999-'])->assertStatus(416);
        $this->assertSame($media->bytes + (int) $assets->sum('bytes'), ReportStorage::bytes($tenant->id));
        $again = app(PrepareReportVideo::class)->execute($report->fresh(), $media->id);
        $this->assertCount(8, $again->payload['assets']);
        $grant = app(EmployeeActivation::class)->consume(app(EmployeeActivation::class)->issue($owner, $tenant->id, $member->id));
        $this->actingAs($employee)->withCookie('workforce_device', $grant['token'])->withSession(['employee_device_id' => $grant['device']->id]);
        $this->get('/employee/reports/'.$report->id.'/media/'.$media->id.'/assets/'.$playback->id)->assertOk();
        $coworker = app(ManageWorkforce::class)->addEmployee($owner, $tenant->id, 'Synthetic coworker');
        $otherGrant = app(EmployeeActivation::class)->consume(app(EmployeeActivation::class)->issue($owner, $tenant->id, $coworker->id));
        $this->actingAs(User::query()->findOrFail($coworker->user_id))->withCookie('workforce_device', $otherGrant['token'])->withSession(['employee_device_id' => $otherGrant['device']->id]);
        // No object operation, even HEAD, is allowed for rejected callers.
        $filesystem = Storage::getFacadeRoot();
        Storage::shouldReceive('disk')->never();
        $this->get('/employee/reports/'.$report->id.'/media/'.$media->id.'/assets/'.$playback->id)->assertNotFound();
        $this->actingAs($foreignOwner)->get($url)->assertNotFound();
        $this->get('/tenants/'.$foreign->id.'/reports/'.$report->id.'/media/'.$media->id)->assertNotFound();
        $this->get('/tenants/'.$tenant->id.'/employees/'.$member->id.'/photo')->assertNotFound();
        // Release the facade mock so teardown can clean only this synthetic prefix.
        Storage::swap($filesystem);
    }

    public function test_verified_migration_is_resumable_and_rollback_pins_local_retired_evidence(): void
    {
        [, $tenant, , $employee] = $this->workforce();
        config(['media.backend' => 'local']);
        $report = app(SubmitReport::class)->execute($employee, $tenant->id, (string) Str::uuid(), null, [$this->fixture('video')]);
        $media = ReportMedia::query()->where('report_id', $report->id)->sole();
        $local = $media->path;
        app(PrepareReportVideo::class)->execute($report->fresh(), $media->id);
        config(['media.backend' => 's3']);
        $this->artisan('reports:migrate-media', ['--tenant' => $tenant->id])->assertSuccessful();
        $this->assertSame($local, $media->fresh()->path);
        $this->artisan('reports:migrate-media', ['--tenant' => $tenant->id, '--apply' => true])->assertSuccessful();
        $remote = $media->fresh()->path;
        $this->assertStringStartsWith('s3:', $remote);
        $this->artisan('reports:migrate-media', ['--tenant' => $tenant->id, '--apply' => true])->assertSuccessful();
        $this->assertSame(8, DB::table('media_storage_moves')->where('tenant_id', $tenant->id)->count());
        Storage::disk('reports')->setVisibility($local, 'private');
        touch(Storage::disk('reports')->path($local), time() - 172800);
        $orphans = ['.incoming/'.Str::uuid().'.video', $tenant->id.'/'.$report->id.'/video-'.Str::uuid().'/frame-0.jpg'];
        foreach ($orphans as $orphan) {
            Storage::disk('reports')->put($orphan, 'synthetic abandoned preparation');
            touch(Storage::disk('reports')->path($orphan), time() - 172800);
        }
        $this->artisan('reports:prune-orphans', ['--apply' => true])->assertSuccessful();
        Storage::disk('reports')->assertExists($local);
        foreach ($orphans as $orphan) {
            Storage::disk('reports')->assertMissing($orphan);
        }
        $this->artisan('reports:migrate-media', ['--tenant' => $tenant->id, '--apply' => true, '--rollback' => true])->assertSuccessful();
        $this->assertSame($local, $media->fresh()->path);
        app(MediaStore::class)->verify($remote, $media->bytes, $media->sha256);
        app(PurgeReport::class)->execute($tenant->id, $report->id, null);
        Storage::disk('reports')->assertMissing($local);
        $this->assertFalse(Storage::disk('reports_s3')->exists(substr($remote, 3)));
        $this->assertSame(0, DB::table('media_storage_moves')->where('tenant_id', $tenant->id)->count());
    }

    public function test_snapshot_restores_remote_bytes_and_retains_withdrawn_quota(): void
    {
        [, $tenant, , $employee] = $this->workforce();
        $report = app(SubmitReport::class)->execute($employee, $tenant->id, (string) Str::uuid(), null, [$this->fixture('video')]);
        $media = ReportMedia::query()->where('report_id', $report->id)->sole();
        app(PrepareReportVideo::class)->execute($report->fresh(), $media->id);
        $bytes = ReportStorage::bytes($tenant->id);
        app(ChangeEmployeeReport::class)->execute($employee, $tenant->id, $report->id, 1, (string) Str::uuid(), [], [], true);
        $this->assertSame($bytes, ReportStorage::bytes($tenant->id));
        $snapshot = storage_path('app/private/backup-media.'.Str::uuid());
        mkdir($snapshot, 0700, true);
        try {
            $this->artisan('reports:media-snapshot', ['directory' => $snapshot])->assertSuccessful();
            $store = app(MediaStore::class);
            $store->delete($media->path);
            $this->artisan('reports:media-snapshot', ['directory' => $snapshot, '--restore' => true])->assertSuccessful();
            $store->verify($media->path, $media->bytes, $media->sha256);
        } finally {
            File::deleteDirectory($snapshot);
        }
        $this->assertSame([], glob($this->temporary.'/scratch/*'));
    }

    public function test_processing_downloads_are_scoped_and_cleaned_and_missing_objects_fail_closed(): void
    {
        [, $tenant, , $employee] = $this->workforce();
        $report = app(SubmitReport::class)->execute($employee, $tenant->id, (string) Str::uuid(), null, [$this->fixture('audio')]);
        (new ProcessReport($tenant->id, $report->id))->handle(app(ReportPipeline::class), app(ReportAI::class));
        $this->assertSame([], glob($this->temporary.'/scratch/*'));
        $media = ReportMedia::query()->where('report_id', $report->id)->sole();
        app(MediaStore::class)->delete($media->path);
        try {
            (new ProcessReport($tenant->id, $report->id))->handle(app(ReportPipeline::class), app(ReportAI::class));
        } catch (RuntimeException) {
            // A persisted transcript can skip the original; test a fresh scratch read explicitly.
        }
        $scratch = new MediaScratch;
        try {
            $scratch->localize($media->path);
            $this->fail('A missing object must not silently use local storage.');
        } catch (UnableToReadFile) {
            $this->assertTrue(true);
        } finally {
            $scratch->close();
        }
        $this->assertSame([], glob($this->temporary.'/scratch/*'));
    }

    public function test_uploaded_but_unverified_object_cannot_publish_success_and_retry_is_safe(): void
    {
        [, $tenant, , $employee] = $this->workforce();
        $disk = Storage::disk('reports_s3');
        $this->assertInstanceOf(AwsS3V3Adapter::class, $disk);
        $handlers = $disk->getClient()->getHandlerList();
        $handlers->appendInit(function (callable $next): callable {
            return function (CommandInterface $command, ?RequestInterface $request = null) use ($next) {
                if ($command->getName() === 'GetObject') {
                    throw new RuntimeException('synthetic_verification_transport_failure');
                }

                return $next($command, $request);
            };
        }, 'synthetic-verification-failure');
        $key = (string) Str::uuid();
        $input = $this->fixture('audio');
        try {
            app(SubmitReport::class)->execute($employee, $tenant->id, $key, null, [$input]);
            $this->fail('Unverified storage must not commit a successful report.');
        } catch (\Throwable $exception) {
            $this->assertNotInstanceOf(AssertionFailedError::class, $exception);
        } finally {
            $handlers->remove('synthetic-verification-failure');
        }
        $this->assertSame(0, Report::withTrashed()->where('tenant_id', $tenant->id)->count());
        $this->assertSame([], $disk->allFiles((string) config('media.prefix')));
        $this->assertSame([], Storage::disk('reports')->allFiles('.incoming'));
        $report = app(SubmitReport::class)->execute($employee, $tenant->id, $key, null, [$input]);
        $same = app(SubmitReport::class)->execute($employee, $tenant->id, $key, null, [$input]);
        $this->assertSame($report->id, $same->id);
    }

    public function test_remote_corrections_keep_retired_bytes_and_stale_jobs_cannot_change_new_sources(): void
    {
        [, $tenant, , $employee] = $this->workforce();
        $report = app(SubmitReport::class)->execute($employee, $tenant->id, (string) Str::uuid(), null, [$this->fixture('video')]);
        $old = ReportMedia::query()->where('report_id', $report->id)->sole();
        app(PrepareReportVideo::class)->execute($report->fresh(), $old->id);
        $before = ReportStorage::bytes($tenant->id);
        $changed = app(ChangeEmployeeReport::class)->execute($employee, $tenant->id, $report->id, 1, (string) Str::uuid(), [], [$this->fixture('audio')]);
        $this->assertNotNull($old->fresh()->getAttribute('retired_at'));
        app(MediaStore::class)->verify($old->path, $old->bytes, $old->sha256);
        $this->assertGreaterThan($before, ReportStorage::bytes($tenant->id));
        (new ProcessReport($tenant->id, $report->id, 1))->handle(app(ReportPipeline::class), app(ReportAI::class));
        (new ProcessReport($tenant->id, $report->id, 1))->failed(new RuntimeException('synthetic_old_job'));
        $this->assertSame(2, $changed->fresh()->source_version);
        $this->assertSame('submitted', $changed->fresh()->status);
        $this->assertSame([], glob($this->temporary.'/scratch/*'));
    }

    public function test_scratch_is_bounded_and_integrity_mismatch_fails(): void
    {
        $path = '1/1/'.Str::uuid().'.video';
        Storage::disk('reports')->put($path, 'synthetic');
        try {
            app(MediaStore::class)->publish(Storage::disk('reports')->path($path), app(MediaStore::class)->reference($path), 9, str_repeat('0', 64));
            $this->fail('Prepared evidence metadata must match bytes before publication.');
        } catch (RuntimeException $exception) {
            $this->assertSame('media_source_integrity_failed', $exception->getMessage());
        }
        try {
            app(MediaStore::class)->verify($path, 9, str_repeat('0', 64));
            $this->fail('A hash mismatch must fail.');
        } catch (RuntimeException $exception) {
            $this->assertSame('media_integrity_failed', $exception->getMessage());
        }
        $stream = fopen(Storage::disk('reports')->path($path), 'wb');
        for ($i = 0; $i < 801; $i++) {
            fwrite($stream, str_repeat('s', 65536));
        }
        fclose($stream);
        $scratch = new MediaScratch;
        try {
            $scratch->localize($path);
            $this->fail('An oversized object must not consume unbounded scratch.');
        } catch (RuntimeException $exception) {
            $this->assertSame('media_scratch_limit', $exception->getMessage());
        } finally {
            $scratch->close();
        }
        $this->assertSame([], glob($this->temporary.'/scratch/*'));
    }

    public function test_optional_python_tracking_reads_remote_playback_only_through_private_scratch(): void
    {
        if (! is_executable((string) config('tracking.python'))) {
            $this->markTestSkipped('Optional tracking runtime is not installed in the plain PHP image.');
        }
        [, $tenant, , $employee] = $this->workforce();
        $report = app(SubmitReport::class)->execute($employee, $tenant->id, (string) Str::uuid(), null, [$this->fixture('video')])->fresh();
        $media = ReportMedia::query()->where('report_id', $report->id)->sole();
        app(PrepareReportVideo::class)->execute($report, $media->id);
        $run = new VideoTrackingRun(['tenant_id' => $tenant->id, 'report_id' => $report->id, 'media_id' => $media->id, 'kind' => 'hands', 'options' => []]);
        $result = app(PythonTrackingAnalyzer::class)->analyze($run, fn () => true);
        $this->assertSame('hands', $result['kind']);
        $this->assertNotEmpty($result['samples']);
        $this->assertSame('pending', $report->fresh()->review_status);
        app(MediaStore::class)->verify($media->path, $media->bytes, $media->sha256);
        $this->assertSame([], glob($this->temporary.'/scratch/*'));
    }

    public function test_text_only_processing_does_not_require_media_scratch(): void
    {
        [, $tenant, , $employee] = $this->workforce();
        $unavailable = $this->temporary.'/unavailable';
        file_put_contents($unavailable, 'synthetic filesystem unavailable');
        config(['media.scratch' => $unavailable]);
        $report = app(SubmitReport::class)->execute($employee, $tenant->id, (string) Str::uuid(), 'Synthetic text only evidence', [])->fresh();
        (new ProcessReport($tenant->id, $report->id))->handle(app(ReportPipeline::class), app(ReportAI::class));
        $this->assertTrue(ReportOutput::query()->where('tenant_id', $tenant->id)->where('report_id', $report->id)->where('stage', 'translation')->exists());
    }

    public function test_saved_period_json_is_private_integrity_checked_and_included_in_backup_restore(): void
    {
        [$owner, $tenant, $member] = $this->workforce();
        $this->actingAs($owner)->post('/tenants/'.$tenant->id.'/employees/'.$member->id.'/summaries', ['period' => 'day', 'date' => now(ReportActivity::ZONE)->toDateString()])->assertRedirect();
        $summary = PeriodSummary::query()->sole();
        $ai = \Mockery::mock(ReportAI::class);
        $ai->shouldNotReceive('run'); // Empty evidence is handled deterministically, not billed.
        (new GeneratePeriodSummary($tenant->id, $summary->id))->handle($ai, app(MediaStore::class));
        $summary->refresh();
        $this->assertSame('ready', $summary->status);
        $this->assertStringStartsWith('s3:', $summary->storage_path);
        app(MediaStore::class)->verify($summary->storage_path, $summary->bytes, $summary->sha256);
        [, $objectKey] = app(MediaStore::class)->resolve($summary->storage_path);
        $anonymous = Http::get(config('filesystems.disks.reports_s3.endpoint').'/'.config('filesystems.disks.reports_s3.bucket').'/'.$objectKey);
        $this->assertSame(403, $anonymous->status());
        $this->get('/tenants/'.$tenant->id.'/summaries/'.$summary->id)->assertOk();
        $directory = storage_path('app/private/backup-media.'.Str::uuid());
        mkdir($directory, 0700, true);
        try {
            $this->artisan('reports:media-snapshot', ['directory' => $directory])->assertExitCode(0);
            $this->assertFileExists($directory.'/complete');
            app(MediaStore::class)->delete($summary->storage_path);
            $this->artisan('reports:media-snapshot', ['directory' => $directory, '--restore' => true])->assertExitCode(0);
            app(MediaStore::class)->verify($summary->storage_path, $summary->bytes, $summary->sha256);
        } finally {
            File::deleteDirectory($directory);
        }
    }
}
