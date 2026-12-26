<?php

namespace Modules\Publishing\Providers;

use App\Contracts\Publishing\PublishedEditorialState;
use App\Contracts\Publishing\PublishedMenuIcons;
use App\Contracts\Publishing\PublishedSiteMenu;
use App\Contracts\Publishing\PublishedWebsite;
use App\Contracts\Publishing\SiteContent;
use Illuminate\Database\Eloquent\Relations\Relation;
use Modules\Publishing\Console\Commands\ImportPublicReviewDraftsCommand;
use Modules\Publishing\Console\Commands\PrepareElcomwareWebsiteCommand;
use Modules\Publishing\Models\ContentBlock;
use Modules\Publishing\Models\PageVersion;
use Modules\Publishing\Models\ResourceItem;
use Modules\Publishing\Models\Site;
use Modules\Publishing\Services\Contracts\LiveEditorialState;
use Modules\Publishing\Services\Contracts\LiveSiteMenu;
use Modules\Publishing\Services\Contracts\LiveWebsite;
use Modules\Publishing\Services\Contracts\PublishingMediaSpace;
use Modules\Publishing\Services\Contracts\PublishingSiteContent;
use Nwidart\Modules\Support\ModuleServiceProvider;

class PublishingServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Publishing';

    protected string $nameLower = 'publishing';

    /** @var array<class-string, class-string> */
    public array $bindings = [
        PublishedWebsite::class => LiveWebsite::class,
        PublishedEditorialState::class => LiveEditorialState::class,
        PublishedMenuIcons::class => LiveWebsite::class,
        PublishedSiteMenu::class => LiveSiteMenu::class,
        SiteContent::class => PublishingSiteContent::class,
    ];

    /** @var string[] */
    protected array $providers = [
        RouteServiceProvider::class,
    ];

    public function boot(): void
    {
        parent::boot();
        $this->app->tag([PublishingMediaSpace::class], 'media.space_providers');
        if ($this->app->runningInConsole()) {
            $this->commands([ImportPublicReviewDraftsCommand::class, PrepareElcomwareWebsiteCommand::class]);
        }

        // Polymorphic aliases for this module's records (media attachments point at them).
        Relation::morphMap([
            'page_version' => PageVersion::class,
            'site' => Site::class,
            'content_block' => ContentBlock::class,
            'resource' => ResourceItem::class,
        ]);
    }
}
