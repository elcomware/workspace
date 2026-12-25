<?php

namespace Modules\Learning\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class RouteServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if (! $this->app->routesAreCached()) {
            $this->app->booted(fn () => Route::middleware('web')->group(module_path('Learning', '/routes/web.php')));
        }
    }
}
