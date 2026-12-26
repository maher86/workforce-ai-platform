<?php

namespace App\Modules\Identity;

use Illuminate\Database\ConfigurationUrlParser;
use LogicException;
use Throwable;

final class ProductionSafety
{
    public static function check(): void
    {
        $unsafe = [];
        if (config('app.debug')) {
            $unsafe[] = 'APP_DEBUG';
        }
        $url = parse_url((string) config('app.url'));
        if (! is_array($url) || ($url['scheme'] ?? '') !== 'https' || empty($url['host']) || in_array($url['host'], ['localhost', '127.0.0.1', '::1'], true)) {
            $unsafe[] = 'APP_URL';
        }
        if (! config('session.secure') || ! config('session.http_only') || ! in_array(config('session.same_site'), ['lax', 'strict'], true)) {
            $unsafe[] = 'SESSION_COOKIE_SETTINGS';
        }
        if (! in_array(config('session.driver'), ['redis', 'database'], true)) {
            $unsafe[] = 'SESSION_DRIVER';
        }
        if (config('database.default') !== 'pgsql') {
            $unsafe[] = 'DB_CONNECTION';
        }
        try {
            $connection = (new ConfigurationUrlParser)->parseConfiguration(config('database.connections.pgsql'));
            $password = (string) ($connection['password'] ?? '');
        } catch (Throwable) {
            $password = '';
        }
        if (in_array(strtolower($password), ['', 'local-development-only', 'password', 'secret', 'workforce'], true)) {
            $unsafe[] = 'DB_CREDENTIALS';
        }
        if (config('queue.default') !== 'redis') {
            $unsafe[] = 'QUEUE_CONNECTION';
        }
        if (config('cache.default') !== 'redis') {
            $unsafe[] = 'CACHE_STORE';
        }
        if (! in_array(config('media.backend'), ['local', 's3'], true)) {
            $unsafe[] = 'REPORTS_BACKEND';
        }
        if (config('media.backend') === 's3') {
            $endpoint = config('filesystems.disks.reports_s3.endpoint');
            if (! config('filesystems.disks.reports_s3.bucket') || ! preg_match('/^[a-zA-Z0-9_-]{1,64}$/D', (string) config('media.prefix')) || ($endpoint && parse_url((string) $endpoint, PHP_URL_SCHEME) !== 'https')) {
                $unsafe[] = 'REPORTS_S3_SETTINGS';
            }
        }
        if ($unsafe !== []) {
            throw new LogicException('Unsafe production configuration: '.implode(', ', $unsafe));
        }
    }
}
