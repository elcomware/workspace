<?php

namespace Modules\Learning\Providers;

use App\Contracts\Calendar\CalendarSource;
use App\Contracts\Learning\ClientAssessments;
use App\Contracts\Learning\ClientLearning;
use App\Contracts\Learning\ClientLearningAccessChanges;
use App\Contracts\Learning\ClientLearningAccessRecords;
use App\Contracts\Learning\ClientLearningResults;
use App\Contracts\Learning\FacilitatorNavigation;
use App\Contracts\Learning\LearningRegistrationPortal;
use App\Contracts\Learning\PublicCredentialVerification;
use App\Contracts\Learning\TrainingCheckoutPortal;
use App\Contracts\Learning\TrainingCheckoutSeatAuthority;
use App\Contracts\Learning\TrainingPaymentAcceptance;
use App\Contracts\Learning\TrainingSeatReservations;
use App\Contracts\Learning\VerifiedTrainingCheckoutConsents;
use App\Contracts\Portal\ClientAccountRecordSource;
use App\Contracts\Portal\ClientDocumentSource;
use Illuminate\Database\Eloquent\Relations\Relation;
use Modules\Learning\Actions\ChangeLearningGrant;
use Modules\Learning\Console\LearningArtifactAudit;
use Modules\Learning\Models\CurriculumRelease;
use Modules\Learning\Models\CurriculumTranslation;
use Modules\Learning\Services\ClientLearningAccessRegister;
use Modules\Learning\Services\Contracts\LearningSessionCalendarSource;
use Modules\Learning\Services\CredentialDirectory;
use Modules\Learning\Services\CurrentTrainingCheckoutSeat;
use Modules\Learning\Services\FacilitatorAuthority;
use Modules\Learning\Services\LearnerAssessmentDirectory;
use Modules\Learning\Services\LearnerResults;
use Modules\Learning\Services\LearningClientAccountRecords;
use Modules\Learning\Services\LearningDocumentIndex;
use Modules\Learning\Services\LearningMediaSpace;
use Modules\Learning\Services\LearningPlayer;
use Modules\Learning\Services\LearningRegistrationDirectory;
use Modules\Learning\Services\PaidLearningSeats;
use Modules\Learning\Services\TrainingCheckoutConsents;
use Modules\Learning\Services\TrainingCheckoutPortalDirectory;
use Nwidart\Modules\Support\ModuleServiceProvider;

class LearningServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Learning';

    protected string $nameLower = 'learning';

    /** @var array<class-string, class-string> */
    public array $bindings = [LearningRegistrationPortal::class => LearningRegistrationDirectory::class, ClientLearning::class => LearningPlayer::class, ClientLearningAccessRecords::class => ClientLearningAccessRegister::class, ClientLearningAccessChanges::class => ChangeLearningGrant::class, ClientLearningResults::class => LearnerResults::class, ClientAssessments::class => LearnerAssessmentDirectory::class, FacilitatorNavigation::class => FacilitatorAuthority::class, PublicCredentialVerification::class => CredentialDirectory::class, VerifiedTrainingCheckoutConsents::class => TrainingCheckoutConsents::class, TrainingSeatReservations::class => PaidLearningSeats::class, TrainingCheckoutSeatAuthority::class => CurrentTrainingCheckoutSeat::class, TrainingPaymentAcceptance::class => PaidLearningSeats::class, TrainingCheckoutPortal::class => TrainingCheckoutPortalDirectory::class];

    /** @var string[] */
    protected array $providers = [RouteServiceProvider::class];

    public function register(): void
    {
        parent::register();
        $this->app->tag([LearningMediaSpace::class], 'media.space_providers');
        $this->app->tag([LearningSessionCalendarSource::class], CalendarSource::TAG);
        $this->app->tag([LearningDocumentIndex::class], ClientDocumentSource::TAG);
        $this->app->tag([LearningClientAccountRecords::class], ClientAccountRecordSource::TAG);
    }

    public function boot(): void
    {
        parent::boot();
        if ($this->app->runningInConsole()) {
            $this->commands([LearningArtifactAudit::class]);
        }
        Relation::morphMap([
            'learning_curriculum_release' => CurriculumRelease::class,
            'learning_curriculum_translation' => CurriculumTranslation::class,
        ]);
    }
}
