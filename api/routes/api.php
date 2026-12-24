<?php

declare(strict_types=1);

use App\Access\SessionController;
use App\Audit\HistoryController;
use App\Files\FileController;
use App\Orders\OrderController;
use App\Orders\StageController;
use App\Workshop\ClosedDayController;
use Illuminate\Support\Facades\Route;

// Longer numbers do not fit into the database. They are "not found", not an error.
foreach (['order', 'stage', 'file', 'version'] as $id) {
    Route::pattern($id, '[0-9]{1,18}');
}

Route::get('session', [SessionController::class, 'show']);
Route::post('session', [SessionController::class, 'store'])->middleware('throttle:sign-in');
Route::post('demo-session', [SessionController::class, 'storeDemo'])->middleware('throttle:60,1');

Route::middleware('auth')->group(function (): void {
    Route::delete('session', [SessionController::class, 'destroy']);

    Route::get('orders', [OrderController::class, 'index']);
    Route::post('orders', [OrderController::class, 'store']);
    Route::get('orders/{order}', [OrderController::class, 'show']);
    Route::put('orders/{order}', [OrderController::class, 'update']);
    Route::post('orders/{order}/cancel', [OrderController::class, 'cancel']);
    Route::post('orders/{order}/restore', [OrderController::class, 'restore']);
    Route::get('orders/{order}/history', HistoryController::class);

    Route::post('stages/{stage}/start', [StageController::class, 'start']);
    Route::post('stages/{stage}/finish', [StageController::class, 'finish']);
    Route::post('stages/{stage}/step-back', [StageController::class, 'stepBack']);
    Route::put('stages/{stage}/delay', [StageController::class, 'delay']);
    Route::put('stages/{stage}/hold', [StageController::class, 'hold']);
    Route::put('stages/{stage}/dates', [StageController::class, 'correctDates']);

    Route::get('closed-days', [ClosedDayController::class, 'index']);
    Route::post('closed-days', [ClosedDayController::class, 'store']);
    Route::delete('closed-days/{day}', [ClosedDayController::class, 'destroy'])->where('day', '[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}');

    Route::post('orders/{order}/files', [FileController::class, 'store']);
    Route::post('files/{file}/versions', [FileController::class, 'storeVersion']);
    Route::get('file-versions/{version}/download', [FileController::class, 'download']);
});
