<?php

namespace Modules\Strategy\Providers;

use App\Contracts\Calendar\CalendarSource;
use App\Contracts\Strategy\AnnualTargets;
use App\Contracts\Strategy\PersonalGoalLinks;
use App\Contracts\Strategy\Scorecard;
use Illuminate\Database\Eloquent\Relations\Relation;
use Modules\Strategy\Console\Commands\MergeStrategyDuplicates;
use Modules\Strategy\Models\Measurement;
use Modules\Strategy\Services\Contracts\IndicatorAnnualTargets;
use Modules\Strategy\Services\Contracts\ObjectiveCalendarSource;
use Modules\Strategy\Services\Contracts\StrategyPersonalGoalLinks;
use Modules\Strategy\Services\Contracts\StrategyScorecard;
use Nwidart\Modules\Support\ModuleServiceProvider;

class StrategyServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Strategy';

    protected string $nameLower = 'strategy';

    /** @var array<class-string, class-string> */
    public array $bindings = [
        Scorecard::class => StrategyScorecard::class,
        AnnualTargets::class => IndicatorAnnualTargets::class,
        PersonalGoalLinks::class => StrategyPersonalGoalLinks::class,
    ];

    /** @var string[] */
    protected array $providers = [
        RouteServiceProvider::class,
    ];

    public function register(): void
    {
        parent::register();

        $this->app->tag([ObjectiveCalendarSource::class], CalendarSource::TAG);
    }

    public function boot(): void
    {
        parent::boot();

        // Polymorphic aliases for this module's records (media attachments point at them).
        Relation::morphMap([
            'measurement' => Measurement::class,
        ]);

        if ($this->app->runningInConsole()) {
            $this->commands([MergeStrategyDuplicates::class]);
        }
    }
}
