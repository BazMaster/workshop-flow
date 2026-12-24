<?php

declare(strict_types=1);

namespace App\Workshop;

use App\Orders\Order;
use App\Orders\OrderPolicy;
use App\Orders\Stage;
use App\Orders\StagePolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

final class WorkshopServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One instance per request, so a board of many orders reads the closed days once.
        $this->app->scoped(ClosedDays::class);
    }

    public function boot(): void
    {
        // Loading in a loop, misspelled attributes and unfillable input are errors, not silent surprises, while developing.
        Model::shouldBeStrict(! $this->app->isProduction());

        /** @var string|null $proxies */
        $proxies = config('workshop.trusted_proxies');

        if ($proxies !== null) {
            TrustProxies::at($proxies);
        }

        Gate::policy(Order::class, OrderPolicy::class);
        Gate::policy(Stage::class, StagePolicy::class);
        Gate::policy(ClosedDay::class, ClosedDayPolicy::class);

        RateLimiter::for('sign-in', function (Request $request): array {
            $email = $request->input('email');

            return [
                Limit::perMinute(10)->by('email:'.(is_string($email) ? Str::lower($email) : '').'|'.$request->ip()),
                Limit::perMinute(60)->by('ip:'.$request->ip()),
            ];
        });
    }
}
