<?php

declare(strict_types=1);

arch('the date calculation knows nothing about Laravel or the database')
    ->expect('App\Scheduling')
    ->toOnlyUse('App\Scheduling');

arch('the date calculation never asks the clock')
    ->expect(['now', 'today', 'time', 'date'])
    ->not->toBeUsedIn('App\Scheduling');

arch('orders, dates and history do not know the materials module')
    ->expect('App\Materials')
    ->not->toBeUsedIn(['App\Orders', 'App\Scheduling', 'App\Audit']);

arch('modules answer the orders in one place: the forecast')
    ->expect('App\Orders\StageNeeds')
    ->toOnlyBeUsedIn(['App\Orders\Forecast', 'App\Orders\NoStageNeeds', 'App\Materials']);

arch('all code uses strict types')
    ->expect('App')
    ->toUseStrictTypes();

arch('no debugging code')
    ->expect(['dd', 'dump', 'var_dump', 'ray'])
    ->not->toBeUsed();
