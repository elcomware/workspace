<?php

namespace Modules\Sales\Providers;

use App\Contracts\Delivery\AcceptedScope;
use App\Contracts\Sales\AcceptedDigitalOrders;
use App\Contracts\Sales\AcceptedOrderChoices;
use App\Contracts\Sales\AcceptedOrders;
use App\Contracts\Sales\AcceptedTrainingOrders;
use App\Contracts\Sales\BuyerOrderReads;
use App\Contracts\Sales\CampaignAttribution;
use App\Contracts\Sales\ClientAccounts;
use App\Contracts\Sales\ClientContacts;
use App\Contracts\Sales\ClientCorrespondence;
use App\Contracts\Sales\DealJourneys;
use App\Contracts\Sales\DigitalOrderAcceptance;
use App\Contracts\Sales\EnquiryIntake;
use App\Contracts\Sales\PageEnquiryAttribution;
use App\Contracts\Sales\PipelineSummary;
use App\Contracts\Sales\QuotedWork;
use App\Contracts\Sales\SalesFigures;
use App\Contracts\Sales\TrainingOrderAcceptance;
use Illuminate\Database\Eloquent\Relations\Relation;
use Modules\Sales\Actions\AcceptVerifiedDigitalOrder;
use Modules\Sales\Actions\AcceptVerifiedTrainingOrder;
use Modules\Sales\Models\Contract;
use Modules\Sales\Models\Opportunity;
use Modules\Sales\Models\Proposal;
use Modules\Sales\Services\Contracts\ContractScope;
use Modules\Sales\Services\Contracts\EnquiryCampaignAttribution;
use Modules\Sales\Services\Contracts\ProposalQuotedWork;
use Modules\Sales\Services\Contracts\SalesAcceptedDigitalOrders;
use Modules\Sales\Services\Contracts\SalesAcceptedOrderChoices;
use Modules\Sales\Services\Contracts\SalesAcceptedOrders;
use Modules\Sales\Services\Contracts\SalesAcceptedTrainingOrders;
use Modules\Sales\Services\Contracts\SalesBuyerOrderReads;
use Modules\Sales\Services\Contracts\SalesClientAccounts;
use Modules\Sales\Services\Contracts\SalesClientContacts;
use Modules\Sales\Services\Contracts\SalesClientCorrespondence;
use Modules\Sales\Services\Contracts\SalesDealJourneys;
use Modules\Sales\Services\Contracts\SalesPipelineSummary;
use Modules\Sales\Services\Contracts\SalesStageFigures;
use Modules\Sales\Services\Contracts\WebsiteEnquiryIntake;
use Modules\Sales\Services\Contracts\WebsitePageEnquiryAttribution;
use Nwidart\Modules\Support\ModuleServiceProvider;

class SalesServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Sales';

    protected string $nameLower = 'sales';

    /** @var array<class-string, class-string> */
    public array $bindings = [
        AcceptedScope::class => ContractScope::class,
        AcceptedOrders::class => SalesAcceptedOrders::class,
        AcceptedOrderChoices::class => SalesAcceptedOrderChoices::class,
        AcceptedDigitalOrders::class => SalesAcceptedDigitalOrders::class,
        AcceptedTrainingOrders::class => SalesAcceptedTrainingOrders::class,
        TrainingOrderAcceptance::class => AcceptVerifiedTrainingOrder::class,
        BuyerOrderReads::class => SalesBuyerOrderReads::class,
        DigitalOrderAcceptance::class => AcceptVerifiedDigitalOrder::class,
        ClientAccounts::class => SalesClientAccounts::class,
        ClientContacts::class => SalesClientContacts::class,
        ClientCorrespondence::class => SalesClientCorrespondence::class,
        SalesFigures::class => SalesStageFigures::class,
        EnquiryIntake::class => WebsiteEnquiryIntake::class,
        QuotedWork::class => ProposalQuotedWork::class,
        PipelineSummary::class => SalesPipelineSummary::class,
        CampaignAttribution::class => EnquiryCampaignAttribution::class,
        PageEnquiryAttribution::class => WebsitePageEnquiryAttribution::class,
        DealJourneys::class => SalesDealJourneys::class,
    ];

    /** @var string[] */
    protected array $providers = [
        RouteServiceProvider::class,
    ];

    public function boot(): void
    {
        parent::boot();

        // Polymorphic aliases for this module's records (media attachments point at them).
        Relation::morphMap([
            'opportunity' => Opportunity::class,
            'proposal' => Proposal::class,
            'contract' => Contract::class,
        ]);
    }
}
