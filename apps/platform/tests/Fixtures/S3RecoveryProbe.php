<?php

// CLI-only synthetic recovery fixture for scripts/verify-s3-recovery.ps1.
use App\Models\User;
use App\Modules\Identity\ManageWorkforce;
use App\Modules\Identity\Tenant;
use App\Modules\Identity\UpdateEmployeeProfile;
use App\Modules\Media\BoundedProbe;
use App\Modules\Media\MediaInput;
use App\Modules\Media\MediaInventory;
use App\Modules\Media\MediaStore;
use App\Modules\Media\PrepareReportVideo;
use App\Modules\Reporting\ChangeEmployeeReport;
use App\Modules\Reporting\ReportMedia;
use App\Modules\Reporting\SubmitReport;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
[$script, $phase, $suffix] = $argv;
if (! in_array($phase, ['prepare', 'restore', 'cleanup'], true) || ! preg_match('/^[a-f0-9]{8}$/D', $suffix)
    || ! $app->environment('testing') || DB::connection()->getDriverName() !== 'pgsql' || ! in_array(DB::connection()->getConfig('host'), ['postgres', '127.0.0.1'], true)
    || ! in_array(config('filesystems.disks.reports_s3.endpoint'), ['http://s3:9000', 'http://127.0.0.1:19000'], true)
    || config('filesystems.disks.reports_s3.bucket') !== 'synthetic-media'
    || config('filesystems.disks.reports_s3.key') !== 'synthetic-access'
    || config('filesystems.disks.reports_s3.secret') !== 'synthetic-secret-only'
    || DB::connection()->getDatabaseName() !== ($phase === 'restore' ? 'workforce_restore_'.$suffix : 'workforce_testing')) {
    throw new RuntimeException('Refusing recovery probe outside its disposable test services.');
}
Queue::fake();
$prefix = 'recovery-probe-'.$suffix;
$snapshot = storage_path('app/private/backup-media.probe-'.$suffix);
$scratch = storage_path('app/private/recovery-probe-'.$suffix);
$email = 'recovery-'.$suffix.'@synthetic.invalid';
config(['media.backend' => 's3', 'media.prefix' => $prefix]);
$sourceDisk = Storage::disk('reports_s3');

if ($phase === 'prepare') {
    File::makeDirectory($scratch, 0700, true);
    File::makeDirectory($snapshot, 0700, true);
    $owner = User::factory()->create(['email' => $email]);
    $tenant = app(ManageWorkforce::class)->createTenant($owner, 'Synthetic recovery '.$suffix);
    $member = app(ManageWorkforce::class)->addEmployee($owner, $tenant->id, 'Synthetic recovery reporter');
    $employee = User::query()->findOrFail($member->user_id);
    $video = $scratch.'/source.mp4';
    $image = $scratch.'/source.jpg';
    $audio = $scratch.'/source.m4a';
    BoundedProbe::read(['ffmpeg', '-v', 'error', '-f', 'lavfi', '-i', 'color=c=navy:s=320x180:r=12', '-t', '1', '-c:v', 'libx264', '-preset', 'ultrafast', '-threads', '1', '-y', $video]);
    BoundedProbe::read(['ffmpeg', '-v', 'error', '-f', 'lavfi', '-i', 'color=c=blue:s=320x180', '-frames:v', '1', '-threads', '1', '-y', $image]);
    BoundedProbe::read(['ffmpeg', '-v', 'error', '-f', 'lavfi', '-i', 'sine=frequency=440:sample_rate=24000', '-t', '1', '-threads', '1', '-y', $audio]);
    app(UpdateEmployeeProfile::class)->execute($owner, $tenant->id, $member->id, [], new MediaInput($image, 'image'));
    $report = app(SubmitReport::class)->execute($employee, $tenant->id, (string) Str::uuid(), null, [new MediaInput($video, 'video'), new MediaInput($image, 'image')])->fresh();
    $media = ReportMedia::query()->where('tenant_id', $tenant->id)->where('report_id', $report->id)->where('kind', 'video')->sole();
    app(PrepareReportVideo::class)->execute($report, $media->id);
    app(ChangeEmployeeReport::class)->execute($employee, $tenant->id, $report->id, 1, (string) Str::uuid(), [], [new MediaInput($audio, 'audio')]);
    app(ChangeEmployeeReport::class)->execute($employee, $tenant->id, $report->id, 2, (string) Str::uuid(), [], [], true);
    config(['media.backend' => 'local']);
    app(SubmitReport::class)->execute($employee, $tenant->id, (string) Str::uuid(), 'Synthetic local evidence', [new MediaInput($audio, 'audio')]);
    if (Artisan::call('reports:media-snapshot', ['directory' => $snapshot]) !== 0) {
        throw new RuntimeException('Snapshot failed.');
    }
    echo "Synthetic mixed-backend, retired, withdrawn, derivative and profile snapshot prepared.\n";
} elseif ($phase === 'restore') {
    $bucket = 'synthetic-recovery-'.$suffix;
    $sourceDisk->getClient()->createBucket(['Bucket' => $bucket]);
    config(['filesystems.disks.reports_s3.bucket' => $bucket, 'filesystems.disks.reports.root' => $scratch.'/isolated-local']);
    Storage::forgetDisk(['reports_s3', 'reports']);
    try {
        if (Artisan::call('reports:media-snapshot', ['directory' => $snapshot, '--restore' => true]) !== 0) {
            throw new RuntimeException('Restore failed.');
        }
        $count = 0;
        foreach (MediaInventory::rows() as [$type, $row]) {
            $reference = (string) $row->getAttribute(MediaInventory::column($type));
            $metadata = json_decode((string) file_get_contents($snapshot.'/'.hash('sha256', $reference).'.json'), true, 16, JSON_THROW_ON_ERROR);
            app(MediaStore::class)->verify($reference, $metadata['bytes'], $metadata['sha256']);
            $count++;
        }
        echo 'PASS: restored PostgreSQL references and '.$count." verified byte copies into a distinct S3 bucket and local directory.\n";
    } finally {
        Storage::disk('reports_s3')->deleteDirectory($prefix);
        $sourceDisk->getClient()->deleteBucket(['Bucket' => $bucket]);
    }
} else {
    $owner = User::query()->where('email', $email)->first();
    if ($owner) {
        $tenant = Tenant::query()->where('name', 'Synthetic recovery '.$suffix)->firstOrFail();
        $users = DB::table('memberships')->where('tenant_id', $tenant->id)->pluck('user_id');
        foreach (MediaInventory::rows($tenant->id) as [$type, $row]) {
            app(MediaStore::class)->delete((string) $row->getAttribute(MediaInventory::column($type)));
        }
        $tenant->delete();
        User::query()->whereIn('id', $users)->delete();
    }
    $sourceDisk->deleteDirectory($prefix);
    File::deleteDirectory($snapshot);
    File::deleteDirectory($scratch);
    echo "Synthetic recovery probe data removed.\n";
}
