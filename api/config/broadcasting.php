<?php

declare(strict_types=1);

return [
    'default' => env('BROADCAST_CONNECTION', 'reverb'),
    'connections' => [
        // Sends nothing. Used while the demo is being filled.
        'null' => ['driver' => 'null'],

        'reverb' => [
            'driver' => 'reverb',
            'key' => env('REVERB_APP_KEY', ''),
            'secret' => env('REVERB_APP_SECRET', ''),
            'app_id' => env('REVERB_APP_ID', 'workshop-flow'),
            'options' => [
                // The address of Reverb inside the Docker network. Browsers use the public address instead.
                'host' => env('REVERB_HOST', 'reverb'),
                'port' => env('REVERB_PORT', 8080),
                'scheme' => 'http',
                'useTLS' => false,
            ],
            // If Reverb is down, saving must not wait long for it.
            'client_options' => ['connect_timeout' => 1, 'timeout' => 2],
        ],
    ],
];
