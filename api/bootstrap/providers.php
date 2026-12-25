<?php

declare(strict_types=1);

use App\Materials\MaterialsServiceProvider;
use App\Workshop\WorkshopServiceProvider;

return [
    WorkshopServiceProvider::class,
    MaterialsServiceProvider::class,
];
