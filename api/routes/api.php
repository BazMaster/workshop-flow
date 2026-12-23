<?php

declare(strict_types=1);

use App\Access\SessionController;
use App\Audit\HistoryController;
use App\Files\FileController;
use App\Orders\OrderController;
use App\Orders\StageController;
use Illuminate\Support\Facades\Route;

Route::get('session', [SessionController::class, 'show']);
Route::post('session', [SessionController::class, 'store'])->middleware('throttle:sign-in');
Route::post('demo-session', [SessionController::class, 'storeDemo'])->middleware('throttle:sign-in');

Route::middleware('auth')->group(function (): void {
    Route::delete('session', [SessionController::class, 'destroy']);

    Route::get('orders', [OrderController::class, 'index']);
    Route::post('orders', [OrderController::class, 'store']);
    Route::get('orders/{order}', [OrderController::class, 'show'])->whereNumber('order');
    Route::put('orders/{order}', [OrderController::class, 'update'])->whereNumber('order');
    Route::post('orders/{order}/cancel', [OrderController::class, 'cancel'])->whereNumber('order');
    Route::post('orders/{order}/restore', [OrderController::class, 'restore'])->whereNumber('order');
    Route::get('orders/{order}/history', HistoryController::class)->whereNumber('order');

    Route::post('stages/{stage}/start', [StageController::class, 'start'])->whereNumber('stage');
    Route::post('stages/{stage}/finish', [StageController::class, 'finish'])->whereNumber('stage');
    Route::post('stages/{stage}/step-back', [StageController::class, 'stepBack'])->whereNumber('stage');
    Route::put('stages/{stage}/delay', [StageController::class, 'delay'])->whereNumber('stage');
    Route::put('stages/{stage}/hold', [StageController::class, 'hold'])->whereNumber('stage');

    Route::post('orders/{order}/files', [FileController::class, 'store'])->whereNumber('order');
    Route::post('files/{file}/versions', [FileController::class, 'storeVersion'])->whereNumber('file');
    Route::get('file-versions/{version}/download', [FileController::class, 'download'])->whereNumber('version');
});
