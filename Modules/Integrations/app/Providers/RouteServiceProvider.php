<?php

namespace Modules\Integrations\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class RouteServiceProvider extends ServiceProvider
{
    protected string $name = 'Integrations';

    public function boot(): void
    {
        if (! $this->app->routesAreCached()) {
            $this->app->booted(fn () => $this->map());
        }
    }

    public function map(): void
    {
        Route::middleware('web')->group(module_path($this->name, '/routes/web.php'));
        Route::middleware('web')->group(module_path($this->name, '/routes/google-drive.php'));
        Route::middleware('web')->group(module_path($this->name, '/routes/personal-google-calendar.php'));
        Route::middleware('web')->group(module_path($this->name, '/routes/hubspot.php'));
    }
}
