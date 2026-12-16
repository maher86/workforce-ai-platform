<?php

require __DIR__.'/load-bootstrap.php';
[$app, $root, $kernel] = loadBootstrap();
exit($kernel->call('queue:work', ['connection' => 'redis', '--queue' => $argv[1], '--sleep' => 1, '--tries' => 3, '--timeout' => 60, '--max-time' => 360]));
