<?php

return [
    'access_token_minutes' => (int) env('WR_ACCESS_TOKEN_MINUTES', 60),
    'refresh_token_days' => (int) env('WR_REFRESH_TOKEN_DAYS', 30),
    // Only enforced in production.
    'force_https' => (bool) env('WR_FORCE_HTTPS', true),

    'sync' => [
        'push_limit' => 100,
        'pull_default' => 500,
        'pull_max' => 1000,
    ],
];
