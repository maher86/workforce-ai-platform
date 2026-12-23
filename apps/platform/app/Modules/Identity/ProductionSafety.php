<?php

namespace App\Modules\Identity;

use LogicException;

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
        $password = (string) config('database.connections.pgsql.password');
        $connectionUrl = config('database.connections.pgsql.url');
        if (is_string($connectionUrl) && $connectionUrl !== '') {
            $connection = parse_url($connectionUrl);
            $password = is_array($connection) ? rawurldecode((string) ($connection['pass'] ?? '')) : '';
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
        if ($unsafe !== []) {
            throw new LogicException('Unsafe production configuration: '.implode(', ', $unsafe));
        }
    }
}
