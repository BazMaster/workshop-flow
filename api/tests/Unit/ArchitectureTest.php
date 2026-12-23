<?php

declare(strict_types=1);

arch('the date calculation knows nothing about Laravel or the database')
    ->expect('App\Scheduling')
    ->toOnlyUse('App\Scheduling');

arch('the date calculation never asks the clock')
    ->expect(['now', 'today', 'time', 'date'])
    ->not->toBeUsedIn('App\Scheduling');

arch('all code uses strict types')
    ->expect('App')
    ->toUseStrictTypes();

arch('no debugging code')
    ->expect(['dd', 'dump', 'var_dump', 'ray'])
    ->not->toBeUsed();
