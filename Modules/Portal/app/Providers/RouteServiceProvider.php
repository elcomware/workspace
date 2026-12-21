<?php

namespace Modules\Portal\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class RouteServiceProvider extends ServiceProvider
{
    protected string $name = 'Portal';

    public function boot(): void
    {
        if (! $this->app->routesAreCached()) {
            $this->app->booted(fn () => $this->map());
        }
    }

    public function map(): void
    {
        Route::middleware('web')->group(module_path($this->name, '/routes/web.php'));
    }
}
