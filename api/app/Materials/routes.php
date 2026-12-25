<?php

declare(strict_types=1);

use App\Materials\MaterialController;
use Illuminate\Support\Facades\Route;

Route::pattern('stage', '[0-9]{1,18}');
Route::pattern('material', '[0-9]{1,18}');

Route::get('material-names', [MaterialController::class, 'names']);
Route::post('stages/{stage}/materials', [MaterialController::class, 'store']);

// Several materials of several orders at once.
Route::put('materials/arrived', [MaterialController::class, 'arrived']);
Route::put('materials/expected', [MaterialController::class, 'expected']);
Route::post('materials/expected/preview', [MaterialController::class, 'preview']);

Route::put('materials/{material}', [MaterialController::class, 'update']);
Route::delete('materials/{material}', [MaterialController::class, 'destroy']);
