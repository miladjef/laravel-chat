<?php

return [
    'check_reverb' => (bool) env('HEALTH_CHECK_REVERB', false),
    'reverb_host' => env('HEALTH_REVERB_HOST', env('REVERB_BACKEND_HOST', '127.0.0.1')),
    'reverb_port' => (int) env('HEALTH_REVERB_PORT', env('REVERB_BACKEND_PORT', env('REVERB_SERVER_PORT', 8080))),
    'reverb_scheme' => env('HEALTH_REVERB_SCHEME', env('REVERB_BACKEND_SCHEME', 'http')),
    'reverb_path' => trim((string) env('HEALTH_REVERB_PATH', env('REVERB_BACKEND_PATH', env('REVERB_SERVER_PATH', ''))), '/'),
    'reverb_origin' => env('HEALTH_REVERB_ORIGIN', env('APP_URL', 'http://localhost')),
    'socket_timeout_seconds' => (float) env('HEALTH_SOCKET_TIMEOUT', 1.0),

    'check_worker' => (bool) env('HEALTH_CHECK_WORKER', false),
    'check_scheduler' => (bool) env('HEALTH_CHECK_SCHEDULER', false),
    'check_broadcast_queue' => (bool) env('HEALTH_CHECK_BROADCAST_QUEUE', false),
    'heartbeat_max_age_seconds' => (int) env('HEALTH_HEARTBEAT_MAX_AGE', 180),
    'broadcast_failure_window_seconds' => (int) env('HEALTH_BROADCAST_FAILURE_WINDOW', 300),

    // Keep detailed dependency state private. Public /ready returns only {"ok": bool}.
    'details_token' => env('HEALTH_DETAILS_TOKEN'),
];
