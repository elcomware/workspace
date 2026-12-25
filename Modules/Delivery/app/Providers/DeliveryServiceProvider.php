<?php

namespace Modules\Delivery\Providers;

use App\Contracts\Calendar\CalendarSource;
use App\Contracts\Delivery\ClientContextLock;
use App\Contracts\Delivery\ClientProjects;
use App\Contracts\Delivery\ClientProjectUsage;
use App\Contracts\Delivery\ClientReviews;
use App\Contracts\Delivery\InitiativeProjects;
use App\Contracts\Delivery\PersonalCalendarOccurrence;
use App\Contracts\Delivery\PersonalWorkDesk;
use App\Contracts\Delivery\PortfolioSnapshot;
use App\Contracts\Delivery\ProjectIntake;
use App\Contracts\Delivery\ProjectPortfolio;
use App\Contracts\Delivery\TaskAssignments;
use App\Contracts\Media\AssetsRestricted;
use App\Contracts\Portal\ClientDocumentSource;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Event;
use Modules\Delivery\Console\Commands\MaterializePersonalTodosCommand;
use Modules\Delivery\Console\Commands\MigrateLegacyControls;
use Modules\Delivery\Models\DeliverableVersion;
use Modules\Delivery\Models\DeliveryRecord;
use Modules\Delivery\Models\Project;
use Modules\Delivery\Models\Task;
use Modules\Delivery\Services\ClientProjectDocumentIndex;
use Modules\Delivery\Services\Contracts\AssignedTaskCalendarSource;
use Modules\Delivery\Services\Contracts\BoardTaskAssignments;
use Modules\Delivery\Services\Contracts\DeliveryClientContextLock;
use Modules\Delivery\Services\Contracts\DeliveryClientProjects;
use Modules\Delivery\Services\Contracts\DeliveryClientProjectUsage;
use Modules\Delivery\Services\Contracts\DeliveryInitiativeProjects;
use Modules\Delivery\Services\Contracts\DeliveryMediaSpaces;
use Modules\Delivery\Services\Contracts\DeliveryPersonalWorkDesk;
use Modules\Delivery\Services\Contracts\DeliveryPortfolio;
use Modules\Delivery\Services\Contracts\DeliveryProjectIntake;
use Modules\Delivery\Services\Contracts\DeliveryProjectPortfolio;
use Modules\Delivery\Services\Contracts\SharedReviewCounts;
use Modules\Delivery\Services\PersonalWork\LockedPersonalCalendarOccurrence;
use Modules\Delivery\Services\PersonalWork\PersonalCalendarSource;
use Nwidart\Modules\Support\ModuleServiceProvider;

class DeliveryServiceProvider extends ModuleServiceProvider
{
    /** @var string[] */
    protected array $commands = [MigrateLegacyControls::class, MaterializePersonalTodosCommand::class];

    protected string $name = 'Delivery';

    protected string $nameLower = 'delivery';

    /** @var string[] */
    protected array $providers = [
        RouteServiceProvider::class,
    ];

    /** @var array<class-string, class-string> */
    public array $bindings = [
        ClientReviews::class => SharedReviewCounts::class,
        ProjectIntake::class => DeliveryProjectIntake::class,
        ClientProjects::class => DeliveryClientProjects::class,
        ClientContextLock::class => DeliveryClientContextLock::class,
        ClientProjectUsage::class => DeliveryClientProjectUsage::class,
        TaskAssignments::class => BoardTaskAssignments::class,
        ProjectPortfolio::class => DeliveryProjectPortfolio::class,
        PortfolioSnapshot::class => DeliveryPortfolio::class,
        PersonalWorkDesk::class => DeliveryPersonalWorkDesk::class,
        InitiativeProjects::class => DeliveryInitiativeProjects::class,
    ];

    public function register(): void
    {
        parent::register();
        $this->app->tag([ClientProjectDocumentIndex::class], ClientDocumentSource::TAG);

        $this->app->bind(PersonalCalendarOccurrence::class, LockedPersonalCalendarOccurrence::class);

        $this->app->tag([AssignedTaskCalendarSource::class, PersonalCalendarSource::class], CalendarSource::TAG);
        $this->app->tag([DeliveryMediaSpaces::class], 'media.space_providers');
    }

    public function boot(): void
    {
        parent::boot();

        $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
            $schedule->command('personal-todos:materialize')->hourly()->withoutOverlapping();
        });

        Event::listen(AssetsRestricted::class, static function (AssetsRestricted $event): void {
            DeliverableVersion::query()->where('organization_id', $event->organizationId)->whereIn('file_id', $event->assetIds)->whereNotNull('published_at')->update(['published_at' => null]);
        });

        // Polymorphic aliases for this module's records (media attachments point at them).
        Relation::morphMap([
            'project' => Project::class,
            'delivery_record' => DeliveryRecord::class,
            'task' => Task::class,
            'deliverable_version' => DeliverableVersion::class,
        ]);
    }
}
