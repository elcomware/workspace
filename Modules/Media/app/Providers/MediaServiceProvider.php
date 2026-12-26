<?php

namespace Modules\Media\Providers;

use App\Contracts\Commerce\DigitalReleaseChoices;
use App\Contracts\Commerce\EligibleDigitalReleases;
use App\Contracts\Commerce\PrivateDigitalDownloads;
use App\Contracts\Media\DemoLearningAssets;
use App\Contracts\Media\MediaAssets;
use App\Contracts\Media\MediaSelections;
use App\Contracts\Media\MediaSlots;
use App\Contracts\Media\MediaSpaces;
use App\Contracts\Media\ProjectBrandImages;
use App\Contracts\Media\PublishedWebsiteDocuments;
use App\Contracts\Media\PublishedWebsiteImages;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Modules\Media\Console\CreateDemoLibrary;
use Modules\Media\Console\MediaDoctorCommand;
use Modules\Media\Console\ReviewLaunchMediaCommand;
use Modules\Media\Console\ReviewLaunchSlotsCommand;
use Modules\Media\Models\MediaLibrary;
use Modules\Media\Policies\MediaLibraryPolicy;
use Modules\Media\Services\Contracts\AssetDirectory;
use Modules\Media\Services\Contracts\CoreMediaSpaces;
use Modules\Media\Services\Contracts\DigitalReleaseDirectory;
use Modules\Media\Services\Contracts\LibrarySelections;
use Modules\Media\Services\Contracts\PrivateDemoLearningAssets;
use Modules\Media\Services\Contracts\PrivateDigitalDownloadPreparation;
use Modules\Media\Services\Contracts\ProjectBrandImageDirectory;
use Modules\Media\Services\Contracts\ReviewedReleaseChoices;
use Modules\Media\Services\Contracts\SlotDirectory;
use Modules\Media\Services\Contracts\WebsiteImageDirectory;
use Modules\Media\Services\Contracts\WebsitePublicationDirectory;
use Modules\Media\Services\Contracts\WorkspaceMediaSpaces;

final class MediaServiceProvider extends ServiceProvider
{
    /**
     * Core contracts this module implements.
     *
     * @var array<class-string, class-string>
     */
    public array $bindings = [
        DigitalReleaseChoices::class => ReviewedReleaseChoices::class,
        EligibleDigitalReleases::class => DigitalReleaseDirectory::class,
        PrivateDigitalDownloads::class => PrivateDigitalDownloadPreparation::class,
        MediaSelections::class => LibrarySelections::class,
        MediaAssets::class => AssetDirectory::class,
        DemoLearningAssets::class => PrivateDemoLearningAssets::class,
        ProjectBrandImages::class => ProjectBrandImageDirectory::class,
        PublishedWebsiteDocuments::class => WebsitePublicationDirectory::class,
        PublishedWebsiteImages::class => WebsiteImageDirectory::class,
        MediaSpaces::class => WorkspaceMediaSpaces::class,
        MediaSlots::class => SlotDirectory::class,
    ];

    public function register(): void
    {
        $this->app->tag([CoreMediaSpaces::class], 'media.space_providers');
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../../database/migrations');
        $this->loadRoutesFrom(__DIR__.'/../../routes/web.php');
        Gate::policy(MediaLibrary::class, MediaLibraryPolicy::class);

        if ($this->app->runningInConsole()) {
            $commands = [MediaDoctorCommand::class, ReviewLaunchMediaCommand::class, ReviewLaunchSlotsCommand::class];
            if ($this->app->environment('local', 'testing')) {
                $commands[] = CreateDemoLibrary::class;
            }
            $this->commands($commands);
        }
    }
}
