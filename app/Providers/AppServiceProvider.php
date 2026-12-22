<?php

namespace App\Providers;

use App\Auth\WorkspaceUserProvider;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use App\Support\PeopleDirectory;
use App\Support\PublicSiteSlots;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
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
