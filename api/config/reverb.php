<?php

declare(strict_types=1);

return [
    'default' => 'reverb',
    'servers' => [
        'reverb' => [
            'host' => '0.0.0.0',
            'port' => 8080,
            'path' => '',
            'hostname' => null,
            'options' => ['tls' => []],
            'max_request_size' => 10_000,
            'scaling' => ['enabled' => false],
            'pulse_ingest_interval' => 15,
            'telescope_ingest_interval' => 15,
        ],
    ],
    'apps' => [
        'provider' => 'config',
        'apps' => [
            [
                'key' => env('REVERB_APP_KEY', ''),
                'secret' => env('REVERB_APP_SECRET', ''),
                'app_id' => env('REVERB_APP_ID', 'workshop-flow'),
                'options' => [],
                // Host names only, without scheme and port.
                'allowed_origins' => explode(',', (string) env('REVERB_ALLOWED_ORIGINS', 'localhost')),
                'ping_interval' => 60,
                'activity_timeout' => 30,
                'max_connections' => null,
                'max_message_size' => 10_000,
                // Browsers only listen. They change data through the API, which checks permissions.
                'accept_client_events_from' => 'none',
            ],
        ],
    ],
];
