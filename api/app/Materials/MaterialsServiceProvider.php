<?php

declare(strict_types=1);

namespace App\Materials;

use App\Orders\StageNeeds;
use App\Workshop\DemoFilled;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * The only place that connects the module. WORKSHOP_MATERIALS=false turns everything here off except the table.
 */
final class MaterialsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        if ($this->isOn()) {
            $this->app->bind(StageNeeds::class, MaterialNeeds::class);
        }
    }

    public function boot(): void
    {
        // Always, so that turning the module on or off never changes the database.
        $this->loadMigrationsFrom(__DIR__.'/migrations');

        if (! $this->isOn()) {
            return;
        }

        Gate::policy(StageMaterial::class, MaterialPolicy::class);
        Event::listen(DemoFilled::class, DemoMaterials::class);
        Route::middleware(['web', 'auth'])->prefix('api')->group(__DIR__.'/routes.php');
    }

    private function isOn(): bool
    {
        return config()->boolean('workshop.materials');
    }
}
