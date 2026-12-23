<?php

namespace App\Providers;

use App\Auth\WorkspaceUserProvider;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use App\Support\PeopleDirectory;
use App\Support\PublicSiteSlots;
use App\Support\PublicSiteSsrGateway;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Inertia\Ssr\HttpGateway;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(HttpGateway::class, PublicSiteSsrGateway::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        foreach (['public-contact', 'public-careers'] as $form) {
            RateLimiter::for($form, static function (Request $request): array {
                $client = hash('sha256', (string) $request->ip());

                return [
                    Limit::perMinute(10)->by('minute:'.$client),
                    Limit::perHour(40)->by('hour:'.$client),
                ];
            });
        }
        Auth::provider(
            'workspace-eloquent',
            static fn (Application $app, array $config): WorkspaceUserProvider => new WorkspaceUserProvider($app->make(Hasher::class), $config['model']),
        );
        Model::preventLazyLoading(! app()->isProduction());
        Membership::saved([PeopleDirectory::class, 'forget']);
        Membership::deleted([PeopleDirectory::class, 'forget']);
        User::updated([PeopleDirectory::class, 'changed']);
        User::deleting([PeopleDirectory::class, 'changed']);
        Organization::saved([PublicSiteSlots::class, 'forget']);
        Organization::deleted([PublicSiteSlots::class, 'forget']);

        // Polymorphic columns store aliases, never class names. Core maps its own
        // models here; each module maps its records in its own service provider.
        Relation::requireMorphMap();
        Relation::morphMap([
            'user' => User::class,
            'membership' => Membership::class,
        ]);
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
