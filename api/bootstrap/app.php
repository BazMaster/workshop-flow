<?php

declare(strict_types=1);

use App\Access\AddPerson;
use App\Orders\OrderChangedMeanwhile;
use App\Workshop\CheckSocketId;
use App\Workshop\EndDemo;
use App\Workshop\FillDemo;
use App\Workshop\RefuseNullBytes;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // The "web" group gives the API the session cookie and protection against request forgery.
        then: fn () => Route::middleware('web')->prefix('api')->group(base_path('routes/api.php')),
    )
    ->withBroadcasting(
        __DIR__.'/../routes/channels.php',
        ['prefix' => 'api', 'middleware' => ['web', 'auth', CheckSocketId::class]],
    )
    ->withCommands([
        AddPerson::class,
        FillDemo::class,
        EndDemo::class,
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        // There is no sign-in page on the server, so guests get 401 instead of a redirect.
        $middleware->redirectGuestsTo(fn () => null);
        $middleware->appendToGroup('web', RefuseNullBytes::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn () => true);
        $exceptions->dontReport(OrderChangedMeanwhile::class);
    })->create();
