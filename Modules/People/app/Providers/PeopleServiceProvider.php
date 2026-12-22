<?php

namespace Modules\People\Providers;

use App\Contracts\People\EmploymentTerms;
use App\Contracts\People\OpenVacancies;
use App\Contracts\People\PeopleQueues;
use App\Contracts\People\ReviewStaffDirectory;
use App\Contracts\People\StaffDirectory;
use Illuminate\Database\Eloquent\Relations\Relation;
use Modules\People\Models\Application;
use Modules\People\Models\EmploymentContract;
use Modules\People\Models\OnboardingTask;
use Modules\People\Services\Contracts\ContractEmploymentTerms;
use Modules\People\Services\Contracts\EmployeeReviewStaffDirectory;
use Modules\People\Services\Contracts\EmployeeStaffDirectory;
use Modules\People\Services\Contracts\PeopleDeskQueues;
use Modules\People\Services\Contracts\PeopleMediaSpace;
use Modules\People\Services\Contracts\PublishedVacancies;
use Nwidart\Modules\Support\ModuleServiceProvider;

class PeopleServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'People';

    protected string $nameLower = 'people';

    /** @var array<class-string, class-string> */
    public array $bindings = [
        PeopleQueues::class => PeopleDeskQueues::class,
        EmploymentTerms::class => ContractEmploymentTerms::class,
        StaffDirectory::class => EmployeeStaffDirectory::class,
        ReviewStaffDirectory::class => EmployeeReviewStaffDirectory::class,
        OpenVacancies::class => PublishedVacancies::class,
    ];

    /** @var string[] */
    protected array $providers = [
        RouteServiceProvider::class,
    ];

    public function register(): void
    {
        parent::register();

        $this->app->tag([PeopleMediaSpace::class], 'media.space_providers');
    }

    public function boot(): void
    {
        parent::boot();

        // Polymorphic aliases for this module's records (media attachments point at them).
        Relation::morphMap([
            'application' => Application::class,
            'employment_contract' => EmploymentContract::class,
            'onboarding_task' => OnboardingTask::class,
        ]);
    }
}
