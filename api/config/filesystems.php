<?php

declare(strict_types=1);

return [
    'default' => 'local',
    'disks' => [
        // Uploaded files. The folder is not public: files are sent only by FileController.
        'local' => [
            'driver' => 'local',
            'root' => env('FILES_PATH', storage_path('app/private')),
            'serve' => false,
            'throw' => true,
        ],
    ],
    'links' => [],
];
