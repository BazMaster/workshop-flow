<?php

declare(strict_types=1);

return [
    'name' => 'Workshop Flow',
    'env' => env('APP_ENV', 'production'),
    'debug' => (bool) env('APP_DEBUG', false),
    'url' => env('APP_URL', 'http://localhost:8150'),

    // Moments are saved in UTC. The day of the workshop comes from config/workshop.php.
    'timezone' => 'UTC',
    'locale' => 'en',
    'fallback_locale' => 'en',

    'cipher' => 'AES-256-CBC',
    'key' => env('APP_KEY'),
    'previous_keys' => [],
];
