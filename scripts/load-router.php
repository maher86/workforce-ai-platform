<?php

// Only the isolated CLI benchmark starts this router; it is not an application route.
use Illuminate\Http\Request;
require __DIR__.'/load-bootstrap.php';
if (PHP_SAPI !== 'cli-server') throw new RuntimeException('HTTP load router requires the isolated server');
[$app, $root, $kernel] = loadBootstrap(true);
$request = Request::capture();
$response = $kernel->handle($request);
$response->headers->set('X-Workforce-Load-Run', (string) getenv('REDIS_PREFIX'));
$response->send();
$kernel->terminate($request, $response);
