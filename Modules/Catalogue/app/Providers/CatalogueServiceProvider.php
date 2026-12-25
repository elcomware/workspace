<?php

namespace Modules\Catalogue\Providers;

use App\Contracts\Catalogue\EntitlementWindowAuthority;
use App\Contracts\Catalogue\OfferCatalogue;
use App\Contracts\Catalogue\OfferOutputs;
use App\Contracts\Catalogue\OfferPortfolio;
use App\Contracts\Catalogue\PreparedDigitalOffers;
use App\Contracts\Catalogue\PurchasableOffers;
use App\Contracts\Catalogue\TrainingPurchasePolicies;
use App\Contracts\Publishing\PublishedOffers;
use Illuminate\Database\Eloquent\Relations\Relation;
use Modules\Catalogue\Models\Offer;
use Modules\Catalogue\Services\Contracts\ApprovedDigitalOffers;
use Modules\Catalogue\Services\Contracts\ApprovedEntitlementWindows;
use Modules\Catalogue\Services\Contracts\ApprovedPurchasableOffers;
use Modules\Catalogue\Services\Contracts\ApprovedTrainingPurchasePolicies;
use Modules\Catalogue\Services\Contracts\CatalogueOfferDirectory;
use Modules\Catalogue\Services\Contracts\CatalogueOfferOutputs;
use Modules\Catalogue\Services\Contracts\CatalogueOfferPortfolio;
use Modules\Catalogue\Services\Contracts\LiveOffers;
use Nwidart\Modules\Support\ModuleServiceProvider;

class CatalogueServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Catalogue';

    protected string $nameLower = 'catalogue';

    /** @var string[] */
    protected array $providers = [
        RouteServiceProvider::class,
    ];

    /** @var array<class-string, class-string> */
    public array $bindings = [
        PublishedOffers::class => LiveOffers::class,
        OfferPortfolio::class => CatalogueOfferPortfolio::class,
        OfferOutputs::class => CatalogueOfferOutputs::class,
        OfferCatalogue::class => CatalogueOfferDirectory::class,
        PurchasableOffers::class => ApprovedPurchasableOffers::class,
        TrainingPurchasePolicies::class => ApprovedTrainingPurchasePolicies::class,
        PreparedDigitalOffers::class => ApprovedDigitalOffers::class,
        EntitlementWindowAuthority::class => ApprovedEntitlementWindows::class,
    ];

    public function boot(): void
    {
        parent::boot();

        // Polymorphic aliases for this module's records (media attachments point at them).
        Relation::morphMap([
            'offer' => Offer::class,
        ]);
    }
}
