<?php

namespace Modules\Access\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class RouteServiceProvider extends ServiceProvider
{
    protected string $name = 'Access';

    /**
     * Register routes after the application's routes unless routes are cached.
     */
    public function boot(): void
    {
        if (! $this->app->routesAreCached()) {
            $this->app->booted(fn () => $this->map());
        }
    }

    /**
     * Define the web routes for the module.
     */
    public function map(): void
    {
        Route::middleware('web')->group(module_path($this->name, '/routes/web.php'));
        Route::middleware('web')->group(module_path($this->name, '/routes/controls.php'));
        Route::middleware('web')->group(module_path($this->name, '/routes/governance.php'));
    }
}
