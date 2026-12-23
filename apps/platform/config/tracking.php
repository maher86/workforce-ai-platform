<?php

return [
    'demo' => env('WORKFORCE_TRACKING_DEMO', false),
    'python' => env('WORKFORCE_TRACKING_PYTHON', '/opt/workforce-tracking/bin/python'),
    'script' => base_path('tracking/track.py'),
    'model' => env('WORKFORCE_TRACKING_MODEL', '/opt/workforce-tracking/hand_landmarker.task'),
    'timeout' => 75,
    'sample_fps' => 5,
];
