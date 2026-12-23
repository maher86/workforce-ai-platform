<?php

use App\Modules\AIProcessing\DemoReportAI;
use App\Modules\AIProcessing\ReportAI;
use Illuminate\Support\Facades\DB;

function loadBootstrap(bool $http = false): array
{
    $root = realpath(__DIR__.'/../apps/platform') ?: '/var/www/html';
    require_once $root.'/vendor/autoload.php';
    $app = require $root.'/bootstrap/app.php';
    $kernel = $app->make($http ? Illuminate\Contracts\Http\Kernel::class : Illuminate\Contracts\Console\Kernel::class);
    $kernel->bootstrap();
    $mediaRoot = (string) getenv('WORKFORCE_LOAD_ROOT');
    if (getenv('WORKFORCE_HTTP_LOAD') !== '1' || ! app()->environment('testing')
        || DB::connection()->getDatabaseName() !== 'workforce_testing' || DB::connection()->getDriverName() !== 'pgsql'
        || ! in_array(DB::connection()->getConfig('host'), ['postgres', 'localhost', '127.0.0.1'], true)
        || ! preg_match('/^load_[a-f0-9]{32}_$/D', (string) config('database.redis.options.prefix'))
        || (int) config('database.redis.default.database') !== 3 || (int) config('database.redis.cache.database') !== 4
        || config('queue.default') !== 'redis' || config('session.driver') !== 'redis'
        || filled(config('workforce.openai_key')) || ! (app(ReportAI::class) instanceof DemoReportAI)
        || ! str_starts_with($mediaRoot, sys_get_temp_dir().'/workforce-load-') || ! is_dir($mediaRoot)) {
        throw new RuntimeException('Load environment guard failed');
    }
    config(['filesystems.disks.reports.root' => $mediaRoot.'/media']);
    // Benchmark-only diagnostics: no SQL/bindings, headers, paths or exception
    // messages. Keep enough metadata to diagnose an unexpected HTTP 500.
    $operation = 'unknown';
    DB::connection()->beforeExecuting(function (string $sql) use (&$operation): void {
        $operation = preg_match('/^\s*(insert into|update|delete from)\s+"?([a-z_]+)"?/i', $sql, $match)
            ? strtolower($match[1].':'.$match[2]) : 'read_or_other';
    });
    $app['events']->listen(\Illuminate\Log\Events\MessageLogged::class, function ($event) use ($mediaRoot, &$operation): void {
        $exception = $event->context['exception'] ?? null;
        if (! $exception instanceof Throwable && $event->message !== 'database_operation_failed') return;
        $entry = ['operation' => $operation, 'exception' => $exception instanceof Throwable ? $exception::class : 'database_operation_failed',
            'sqlstate' => preg_match('/^[A-Z0-9]{5}$/D', (string) ($event->context['sqlstate'] ?? '')) ? $event->context['sqlstate'] : null,
            'source' => $exception instanceof Throwable ? basename($exception->getFile()).':'.$exception->getLine() : null];
        file_put_contents($mediaRoot.'/diagnostics.ndjson', json_encode($entry, JSON_THROW_ON_ERROR).PHP_EOL, FILE_APPEND | LOCK_EX);
    });
    return [$app, $root, $kernel];
}
