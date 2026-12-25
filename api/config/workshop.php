<?php

declare(strict_types=1);

return [
    'name' => env('WORKSHOP_NAME', 'Workshop Flow'),

    // Decides which day is "today".
    'timezone' => env('WORKSHOP_TIMEZONE', 'UTC'),

    // Only for the update from v0.1: the migration moves these days into the database once. Now they are set on a screen.
    'holidays' => array_values(array_filter(array_map(trim(...), explode(',', (string) env('WORKSHOP_HOLIDAYS', ''))))),

    // The module "materials and deliveries". When it is off, its data stays in the database and the dates ignore it.
    'materials' => (bool) env('WORKSHOP_MATERIALS', true),

    // Addresses of HTTPS proxies whose X-Forwarded-For is believed, separated by commas, or "*".
    'trusted_proxies' => env('TRUSTED_PROXIES') ?: null,

    // One-click sign-in for demo people. Never turn it on where real data lives.
    'demo' => (bool) env('DEMO_MODE', false),

    'files' => [
        'max_bytes' => 10 * 1024 * 1024,

        // File extension => types that the content may have. SVG and HTML can carry scripts, so they are not here.
        'types' => [
            'pdf' => ['application/pdf'],
            'png' => ['image/png'],
            'jpg' => ['image/jpeg'],
            'jpeg' => ['image/jpeg'],
            'webp' => ['image/webp'],
            'dxf' => ['text/plain', 'image/vnd.dxf'],
        ],
    ],
];
