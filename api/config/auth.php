<?php

declare(strict_types=1);
use App\Access\Person;

return [
    'defaults' => ['guard' => 'web', 'passwords' => null],
    'guards' => [
        'web' => ['driver' => 'session', 'provider' => 'people'],
    ],
    'providers' => [
        'people' => ['driver' => 'eloquent', 'model' => Person::class],
    ],
];
