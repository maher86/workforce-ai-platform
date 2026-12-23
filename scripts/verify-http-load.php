<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use App\Modules\Identity\DeviceKey;
use App\Modules\Identity\EmployeeActivation;
use App\Modules\Identity\ManageWorkforce;
use App\Modules\Reporting\Report;
use App\Modules\Reporting\ReportOutput;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

// Fail before Laravel touches a connection, and never inherit a paid-provider key.
if (getenv('WORKFORCE_HTTP_LOAD') !== '1' || getenv('APP_ENV') !== 'testing' || getenv('DB_DATABASE') !== 'workforce_testing'
    || (string) getenv('DB_URL') !== '' || getenv('REDIS_DB') !== '3' || getenv('REDIS_CACHE_DB') !== '4'
    || getenv('WORKFORCE_AI_PROVIDER') !== 'demo' || (string) getenv('OPENAI_API_KEY') !== '') {
    exit("Load raw environment guard failed\n");
}
$run = bin2hex(random_bytes(16));
$temporary = sys_get_temp_dir().'/workforce-load-'.$run;
mkdir($temporary, 0700);
mkdir($temporary.'/media', 0700);
$environment = [
    'REDIS_PREFIX' => 'load_'.$run.'_', 'REDIS_URL' => '', 'REDIS_CACHE_DB' => '4', 'REDIS_DB' => '3',
    'WORKFORCE_LOAD_ROOT' => $temporary, 'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)), 'APP_PREVIOUS_KEYS' => '',
    'APP_URL' => 'http://127.0.0.1:19876', 'APP_DEBUG' => 'false', 'SESSION_DRIVER' => 'redis',
    'SESSION_COOKIE' => 'load_'.$run, 'SESSION_SECURE_COOKIE' => 'false', 'SESSION_DOMAIN' => '',
    'CACHE_STORE' => 'redis', 'QUEUE_CONNECTION' => 'redis', 'MAIL_MAILER' => 'array',
    'BCRYPT_ROUNDS' => '4', 'WORKFORCE_REPORT_ANALYSIS' => 'text', 'LOG_CHANNEL' => 'stderr',
];
foreach ($environment as $name => $value) { putenv($name.'='.$value); $_ENV[$name] = $_SERVER[$name] = $value; }
require __DIR__.'/load-bootstrap.php';
[$app, $applicationRoot] = loadBootstrap();
$processes = [];
$tenants = [];
$users = [];
$sessionIds = [];
$success = false;
$stage = 'seed';
$ownsLock = in_array(DB::selectOne("SELECT pg_try_advisory_lock(74100100) AS acquired")->acquired, [true, 1, 't'], true);
if (! $ownsLock) exit("Another HTTP load probe is running\n");
try {
    $socket = @stream_socket_server('tcp://127.0.0.1:19876', $socketError, $socketMessage);
    if (! $socket) throw new RuntimeException('Benchmark port unavailable');
    fclose($socket);
    $work = app(ManageWorkforce::class);
    $activation = app(EmployeeActivation::class);
    $clients = [];
    $labels = [];
    $historicalReports = [];
    $store = app('session')->driver();
    $encryptCookie = fn (string $name, string $value): string => rawurlencode(app('encrypter')->encrypt(CookieValuePrefix::create($name, app('encrypter')->getKey()).$value, false));
    $addClient = function (User $user, int $tenant, string $label, ?array $grant = null, ?string $key = null, int $index = 0) use (&$clients, &$sessionIds, $store, $encryptCookie): void {
        $id = Str::random(40);
        $store->setId($id); $store->start(); $store->flush(); $store->regenerateToken();
        $store->put(Auth::guard('web')->getName(), $user->id);
        $store->put('password_hash_web', $user->password);
        if ($grant) $store->put('employee_device_id', $grant['device']->id);
        $csrf = $store->token(); $store->save(); $sessionIds[] = $id;
        $cookie = config('session.cookie').'='.$encryptCookie(config('session.cookie'), $id);
        if ($grant) $cookie .= '; workforce_device='.$encryptCookie('workforce_device', $grant['token']);
        $clients[] = ['id'=>$user->id, 'tenant'=>$tenant, 'label'=>$label, 'device'=>$grant['device']->id ?? null, 'key'=>$key, 'cookie'=>$cookie, 'csrf'=>$csrf, 'index'=>$index];
    };
    $employeeIndex = 0;
    for ($t = 0; $t < 5; $t++) {
        $label = 'Synthetic load '.$run.' T'.$t;
        $labels[] = $label;
        $owner = User::factory()->create(['name'=>$label.' owner']); $users[] = $owner->id;
        $tenant = $work->createTenant($owner, $label); $tenants[] = $tenant->id;
        $addClient($owner, $tenant->id, $label);
        for ($i = 0; $i < 19; $i++) {
            $member = $work->addEmployee($owner, $tenant->id, $label.' employee '.$i); $users[] = $member->user_id;
            $private = openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_EC, 'curve_name'=>'prime256v1']);
            openssl_pkey_export($private, $pem);
            $public = preg_replace('/-----[^-]+-----|\s/', '', openssl_pkey_get_details($private)['key']);
            $invitation = $activation->issue($owner, $tenant->id, $member->id, 'android');
            openssl_sign(DeviceKey::activationMessage($invitation, $public), $signature, $private, OPENSSL_ALGO_SHA256);
            $grant = $activation->consume($invitation, $public, base64_encode($signature));
            $addClient($grant['user'], $tenant->id, $label, $grant, $pem, $employeeIndex++);
            for ($h = 0; $h < 100; $h++) {
                $historicalReports[] = ['tenant_id'=>$tenant->id,'membership_id'=>$member->id,'submission_key'=>(string)Str::uuid(),'content_hash'=>str_repeat('a',64),'source_text'=>$label.' synthetic history','status'=>'ready','analysis_mode'=>'text','created_at'=>now()->subDays(2+$h%25),'updated_at'=>now()->subDays(2+$h%25)];
            }
        }
    }
    foreach (array_chunk($historicalReports, 500) as $batch) DB::table('reports')->insert($batch);
    $history = Report::query()->whereIn('tenant_id',$tenants)->get(['id','tenant_id']);
    $outputs = [];
    foreach ($history as $report) $outputs[] = ['tenant_id'=>$report->tenant_id,'report_id'=>$report->id,'stage'=>'translation','provider'=>'demo','model'=>'synthetic-load','prompt_version'=>'synthetic','schema_version'=>'1','payload'=>json_encode(['english'=>'Synthetic history only; no verified completion.']),'usage'=>'{}','created_at'=>now(),'updated_at'=>now()];
    foreach (array_chunk($outputs,500) as $batch) DB::table('report_outputs')->insert($batch);
    $foreignReports = $foreignTenants = [];
    foreach ($tenants as $i=>$tenant) {
        $foreignTenants[$tenant] = $tenants[($i+1)%5];
        $foreignReports[$tenant] = $history->firstWhere('tenant_id',$foreignTenants[$tenant])->id;
    }
    $stage = 'synthetic_media';
    foreach ([
        ['ffmpeg','-nostdin','-v','error','-f','lavfi','-i','sine=frequency=440:sample_rate=24000','-t','2','-y',$temporary.'/audio.wav'],
        ['ffmpeg','-nostdin','-v','error','-f','lavfi','-i','testsrc2=size=320x180:rate=12','-f','lavfi','-i','sine=frequency=440:sample_rate=24000','-t','3','-c:v','libx264','-preset','ultrafast','-threads','1','-c:a','aac','-y',$temporary.'/video.mp4'],
        ['ffmpeg','-nostdin','-v','error','-f','lavfi','-i','color=c=navy:size=64x64','-frames:v','1','-threads','1','-y',$temporary.'/photo.jpg'],
    ] as $command) (new Process($command))->setTimeout(30)->mustRun();
    $version = app(HandleInertiaRequests::class)->version(Request::create('/'));
    if (! $version) throw new RuntimeException('Build frontend before HTTP load');
    file_put_contents($temporary.'/clients.json',json_encode(['origin'=>'http://127.0.0.1:19876','root'=>$temporary,'run'=>$environment['REDIS_PREFIX'],'users'=>$clients,'labels'=>$labels,'version'=>$version,'foreignReports'=>$foreignReports,'foreignTenants'=>$foreignTenants],JSON_THROW_ON_ERROR));
    chmod($temporary.'/clients.json',0600);
    $stage = 'server_start';
    $server = new Process(['setsid','php','-d','opcache.enable_cli=1','-d','opcache.validate_timestamps=0','-S','127.0.0.1:19876',__DIR__.'/load-router.php'],$applicationRoot,['PHP_CLI_SERVER_WORKERS'=>'4']);
    $server->disableOutput(); $server->setTimeout(null); $server->start(); $processes[] = $server;
    $deadline = microtime(true)+25;
    do {
        $up = @file_get_contents('http://127.0.0.1:19876/up',false,stream_context_create(['http'=>['timeout'=>1]]));
        if ($up !== false) break;
        usleep(100000);
    } while ($server->isRunning() && microtime(true)<$deadline);
    if ($up === false) throw new RuntimeException('Isolated HTTP server did not start');
    foreach (['report-text,default','report-text,default','report-video'] as $queue) {
        $worker = new Process(['setsid','php',__DIR__.'/load-worker.php',$queue],$applicationRoot);
        $worker->disableOutput(); $worker->setTimeout(null); $worker->start(); $processes[] = $worker;
    }
    $before = DB::table('failed_jobs')->count();
    $clock = microtime(true);
    $stage = 'http_client';
    $client = new Process(['node',__DIR__.'/load-client.mjs',$temporary.'/clients.json'],$applicationRoot);
    $client->setTimeout(300); $client->disableOutput();
    $submittedAfter = now()->subSecond();
    $client->start(); $processes[] = $client;
    $readyAt = $httpAt = null;
    do {
        if (! $client->isRunning() && $httpAt === null) $httpAt = microtime(true);
        $current = Report::query()->whereIn('tenant_id',$tenants)->where('created_at','>=',$submittedAfter);
        if ($readyAt === null && (clone $current)->where('status','ready')->count() === 95) $readyAt = microtime(true);
        if ($httpAt !== null && ! $client->isSuccessful()) break;
        if ($httpAt !== null && $readyAt !== null) break;
        if (microtime(true)-$clock>300) throw new RuntimeException('Scenario deadline exceeded');
        usleep(250000);
    } while (true);
    $result = json_decode(file_get_contents($temporary.'/client-result.json'),true,512,JSON_THROW_ON_ERROR);
    $reports = array_column($result['reports'],'id');
    if (! $result['success'] || count($reports)!==95) throw new RuntimeException('HTTP scenario assertions failed');
    if (Report::query()->whereIn('tenant_id',$tenants)->where('created_at','>=',$submittedAfter)->count() !== 95) throw new RuntimeException('Duplicate submissions were stored');
    $stage = 'queue_readiness';
    do {
        $ready = Report::query()->whereIn('tenant_id',$tenants)->whereIn('id',$reports)->where('status','ready')->count();
        if ($ready===95) break;
        if (microtime(true)-$clock>300) throw new RuntimeException('Queue deadline exceeded');
        usleep(250000);
    } while (true);
    $foreign = ReportOutput::query()->join('reports','reports.id','=','report_outputs.report_id')->whereIn('reports.id',$reports)->whereColumn('report_outputs.tenant_id','!=','reports.tenant_id')->count();
    $remaining = Queue::size('default')+Queue::size('report-text')+Queue::size('report-video');
    $failures = DB::table('failed_jobs')->count()-$before;
    if ($foreign || $remaining || $failures) throw new RuntimeException('Queue ownership or readiness failed');
    $result['ready_reports']=$ready; $result['cross_tenant_outputs']=$foreign; $result['remaining_jobs']=$remaining; $result['new_failed_jobs']=$failures;
    $result['all_ready_from_scenario_start_s']=round(($readyAt ?? microtime(true))-$clock,2);
    $result['queue_wait_after_http_s']=round(max(0,($readyAt ?? microtime(true))-($httpAt ?? microtime(true))),2);
    $result['historical_reports']=count($historicalReports);
    $result['runtime']='PHP CLI-server / 4 workers, 2 text workers, 1 video worker, colocated Node client';
    $result['provider']='demo'; $result['real_provider_or_device_sla']=false; $result['opcache_available']=extension_loaded('Zend OPcache');
    $result['diagnostics'] = is_file($temporary.'/diagnostics.ndjson') ? array_map(fn ($line) => json_decode($line,true),array_filter(explode("\n", file_get_contents($temporary.'/diagnostics.ndjson')))) : [];
    unset($result['reports']);
    // Correctness and generous CI regression budgets, not production SLAs.
    $result['budgets_passed'] = $result['groups']['initial_read']['p95_ms']<15000 && $result['groups']['steady_read']['p95_ms']<15000 && $result['groups']['steady_read']['requests']>=1000 && max($result['groups']['submit_audio']['p95_ms'],$result['groups']['submit_video']['p95_ms'],$result['groups']['submit_text']['p95_ms'])<30000;
    $success=$result['budgets_passed'];
    File::ensureDirectoryExists($applicationRoot.'/storage/app/benchmarks');
    file_put_contents($applicationRoot.'/storage/app/benchmarks/latest.json',json_encode($result,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
    echo json_encode($result,JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable $error) {
    if (is_file($temporary.'/client-result.json')) {
        $safe=json_decode(file_get_contents($temporary.'/client-result.json'),true); unset($safe['reports']);
        $safe['success']=false; $safe['failure_stage']=$stage;
        $safe['diagnostics'] = is_file($temporary.'/diagnostics.ndjson') ? array_map(fn ($line) => json_decode($line,true),array_filter(explode("\n", file_get_contents($temporary.'/diagnostics.ndjson')))) : [];
        File::ensureDirectoryExists($applicationRoot.'/storage/app/benchmarks');
        file_put_contents($applicationRoot.'/storage/app/benchmarks/latest.json',json_encode($safe,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
        echo json_encode($safe).PHP_EOL;
    }
    echo 'Isolated HTTP load benchmark failed at '.$stage.' ('.$error::class."); details redacted.\n";
} finally {
    foreach (array_reverse($processes) as $process) if ($process->isRunning()) {
        $pid = $process->getPid();
        if ($pid && function_exists('posix_getpgid') && posix_getpgid($pid) === $pid) posix_kill(-$pid, SIGTERM);
        $process->stop(3);
    }
    foreach (['default','report-text','report-video'] as $queue) Queue::connection('redis')->clear($queue);
    foreach ($sessionIds as $id) app('session')->driver()->getHandler()->destroy($id);
    foreach ($tenants as $id) DB::table('tenants')->where('id',$id)->where('name','like','Synthetic load '.$run.'%')->delete();
    User::query()->whereIn('id',$users)->delete();
    File::deleteDirectory($temporary);
    DB::select('SELECT pg_advisory_unlock(74100100)');
    echo "Only synthetic load fixtures, private client credentials and isolated queues cleaned.\n";
}
exit($success?0:1);
