<?php

namespace Modules\Portal\Providers;

use App\Contracts\Commerce\BuyerOrderAccess;
use App\Contracts\Commerce\DigitalEntitlementIssuance;
use App\Contracts\Commerce\GeneratedOutputAccess;
use App\Contracts\Commerce\GenerationDispatch;
use App\Contracts\Commerce\GenerationExecutionAuthority;
use App\Contracts\Commerce\GenerationGrantAccess;
use App\Contracts\Commerce\PrivateDigitalDeliveryAuthority;
use App\Contracts\Commerce\VerifiedCommerceIntents;
use App\Contracts\Portal\ClientDocumentSource;
use App\Contracts\Portal\ClientLanding;
use App\Contracts\Portal\ClientPortalHighlights;
use App\Contracts\Portal\PortalGrants;
use Illuminate\Console\Scheduling\Schedule;
use Modules\Portal\Console\ClearExpiredGuestProof;
use Modules\Portal\Console\MarkStaleGenerationAttempts;
use Modules\Portal\Console\PurgeGeneratedOutputs;
use Modules\Portal\Services\Commerce\CurrentGeneratedOutput;
use Modules\Portal\Services\Commerce\CurrentGenerationExecution;
use Modules\Portal\Services\Commerce\CurrentGenerationGrantAccess;
use Modules\Portal\Services\Commerce\CurrentPrivateDigitalDelivery;
use Modules\Portal\Services\Commerce\IssueCommerceEntitlement;
use Modules\Portal\Services\Commerce\VerifiedGenerationDispatch;
use Modules\Portal\Services\CommerceGeneratedDocumentIndex;
use Modules\Portal\Services\CommerceIntents;
use Modules\Portal\Services\CommercePurchaseDocumentIndex;
use Modules\Portal\Services\Contracts\ActiveLanding;
use Modules\Portal\Services\Contracts\CommerceBuyerDirectory;
use Modules\Portal\Services\Contracts\PortalAccessGrants;
use Modules\Portal\Services\Contracts\PortalHighlights;
use Nwidart\Modules\Support\ModuleServiceProvider;

class PortalServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Portal';

    protected string $nameLower = 'portal';

    /** @var string[] */
    protected array $commands = [ClearExpiredGuestProof::class, PurgeGeneratedOutputs::class, MarkStaleGenerationAttempts::class];

    /** @var string[] */
    protected array $providers = [
        RouteServiceProvider::class,
    ];

    /** @var array<class-string, class-string> */
    public array $bindings = [
        BuyerOrderAccess::class => CommerceBuyerDirectory::class,
        DigitalEntitlementIssuance::class => IssueCommerceEntitlement::class,
        GenerationExecutionAuthority::class => CurrentGenerationExecution::class,
        GenerationGrantAccess::class => CurrentGenerationGrantAccess::class,
        GenerationDispatch::class => VerifiedGenerationDispatch::class,
        GeneratedOutputAccess::class => CurrentGeneratedOutput::class,
        PrivateDigitalDeliveryAuthority::class => CurrentPrivateDigitalDelivery::class,
        VerifiedCommerceIntents::class => CommerceIntents::class,
        ClientLanding::class => ActiveLanding::class,
        ClientPortalHighlights::class => PortalHighlights::class,
        PortalGrants::class => PortalAccessGrants::class,
    ];

    public function register(): void
    {
        parent::register();
        $this->app->tag([CommercePurchaseDocumentIndex::class, CommerceGeneratedDocumentIndex::class], ClientDocumentSource::TAG);
    }

    public function boot(): void
    {
        parent::boot();
        $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
            $schedule->command('commerce:purge-generated-outputs')->everyFifteenMinutes()->withoutOverlapping();
            $schedule->command('commerce:mark-stale-generation-attempts')->everyFiveMinutes()->withoutOverlapping();
        });
    }
}
