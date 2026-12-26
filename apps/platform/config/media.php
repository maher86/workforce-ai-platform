<?php

return [
    'backend' => env('REPORTS_BACKEND', 'local'),
    // This prefix is durable once objects are written. Use a separate bucket per environment.
    'prefix' => env('REPORTS_S3_PREFIX', 'media'),
    'scratch' => storage_path('app/private/media-scratch'),
];
