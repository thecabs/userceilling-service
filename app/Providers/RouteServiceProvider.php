<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    public const HOME = '/home';

    public function boot(): void
    {
        $this->configureRateLimiting();

        $this->routes(function () {
            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/api.php'));

            Route::middleware('web')
                ->group(base_path('routes/web.php'));
        });
    }

    protected function configureRateLimiting(): void
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->ip());
        });

        // Limiteur nommé utilisé par PUT /ceilings/{external_id}
        RateLimiter::for('ceiling-write', function (Request $request) {
            $key = $request->attributes->get('external_id')
                ?? (string) $request->route('external_id')
                ?? $request->ip();

            return Limit::perMinute(10)->by($key)->response(function () {
                return response()->json(['error' => 'Too Many Requests'], 429);
            });
        });
    }
}
