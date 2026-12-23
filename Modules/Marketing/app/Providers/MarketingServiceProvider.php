<?php

namespace Modules\Marketing\Providers;

use App\Contracts\Calendar\CalendarSource;
use App\Contracts\Marketing\CampaignCalendar;
use App\Contracts\Marketing\CampaignDirectory;
use Illuminate\Database\Eloquent\Relations\Relation;
use Modules\Marketing\Models\Campaign;
use Modules\Marketing\Services\Contracts\BrandMediaSpace;
use Modules\Marketing\Services\Contracts\CampaignLaunchCalendarSource;
use Modules\Marketing\Services\Contracts\MarketingCampaignCalendar;
use Modules\Marketing\Services\Contracts\MarketingCampaignDirectory;
use Nwidart\Modules\Support\ModuleServiceProvider;

class MarketingServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Marketing';

    protected string $nameLower = 'marketing';

    /** @var array<class-string, class-string> */
    public array $bindings = [
        CampaignDirectory::class => MarketingCampaignDirectory::class,
        CampaignCalendar::class => MarketingCampaignCalendar::class,
    ];

    /** @var string[] */
    protected array $providers = [
        RouteServiceProvider::class,
    ];

    public function register(): void
    {
        parent::register();

        $this->app->tag([CampaignLaunchCalendarSource::class], CalendarSource::TAG);
        $this->app->tag([BrandMediaSpace::class], 'media.space_providers');
    }

    public function boot(): void
    {
        parent::boot();

        // Polymorphic aliases for this module's records (media attachments point at them).
        Relation::morphMap([
            'campaign' => Campaign::class,
        ]);
    }
}
