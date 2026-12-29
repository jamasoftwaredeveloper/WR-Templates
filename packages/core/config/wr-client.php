<?php

return [
    'api_url' => env('WR_API_URL', 'http://127.0.0.1:8000'),
    'timeout' => (int) env('WR_API_TIMEOUT', 20),
    'connect_timeout' => 5,
    'push_batch' => 100,
    'pull_limit' => 1000,
    'platform' => 'desktop',
    // Per-installation key that encrypts the session tokens.
    'key_path' => null,
];
