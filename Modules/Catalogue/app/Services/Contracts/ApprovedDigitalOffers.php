<?php

namespace Modules\Catalogue\Services\Contracts;

use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\LegalEntitySummary;
use App\Contracts\Catalogue\DigitalAccessWindow;
use App\Contracts\Catalogue\PreparedDigitalOffer;
use App\Contracts\Catalogue\PreparedDigitalOffers;
use App\Contracts\Catalogue\PurchaseMode;
use Illuminate\Support\Facades\DB;
use Modules\Catalogue\Models\Offer;
use Modules\Catalogue\Models\OfferPurchasePolicy;
use Modules\Catalogue\Services\DigitalPolicyTerms;
use Modules\Catalogue\Services\PurchasePolicyTerms;
use Modules\Catalogue\Services\PurchaseSnapshotFactory;
use Modules\Catalogue\Support\PublicOfferCode;

final class ApprovedDigitalOffers implements PreparedDigitalOffers
{
    public function __construct(private readonly LegalEntities $entities, private readonly DigitalPolicyTerms $digital) {}

    public function find(int $organizationId, string $publicCode, string $currency, string $on): ?PreparedDigitalOffer
    {
        return $this->resolve($organizationId, $publicCode, $currency, $on, false);
    }

    public function reviewCandidate(int $organizationId, string $publicCode, string $on): bool
    {
        $current = $this->currentPolicy($organizationId, $publicCode, null, $on, false);
        if ($current === null) {
            return false;
        }
        [, $policy] = $current;

        return DigitalAccessWindow::read($policy->terms['reviewed_access_window'] ?? null, $policy->fulfilment, isset($policy->terms['duration_days']) ? (int) $policy->terms['duration_days'] : null) !== null;
    }

    public function findCurrent(int $organizationId, string $publicCode, string $on): ?PreparedDigitalOffer
    {
        return $this->resolve($organizationId, $publicCode, null, $on, false);
    }

    public function lock(int $organizationId, string $publicCode, string $currency, string $on): ?PreparedDigitalOffer
    {
        abort_unless(DB::transactionLevel() > 0, 500);

        return $this->resolve($organizationId, $publicCode, $currency, $on, true);
    }

    /** @return array{Offer,OfferPurchasePolicy,LegalEntitySummary,string}|null */
    private function currentPolicy(int $organizationId, string $publicCode, ?string $currency, string $on, bool $lock): ?array
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/D', $on)) {
            return null;
        }
        $query = Offer::query()->where('organization_id', $organizationId)->whereRaw(PublicOfferCode::SQL.' = ?', [$publicCode])->limit(2);
        $offers = ($lock ? $query->lockForUpdate() : $query)->get();
        if ($offers->count() !== 1) {
            return null;
        }
        $offer = $offers->firstOrFail();
        $hash = PurchasePolicyTerms::publicationHash($offer);
        if ($hash === null) {
            return null;
        }
        $policy = OfferPurchasePolicy::query()->where('organization_id', $organizationId)->where('offer_id', $offer->id)->where('status', 'approved')->latest('id')->first();
        if ($policy === null || $policy->mode !== PurchaseMode::Digital || $policy->publication_hash !== $hash) {
            return null;
        }
        $terms = $policy->terms;
        $currency ??= is_string($terms['currency'] ?? null) ? $terms['currency'] : '';
        $total = (string) ($terms['total'] ?? '');
        if (! is_numeric($total) || $terms['currency'] !== $currency || $terms['effective_from'] > $on || (isset($terms['effective_to']) && $terms['effective_to'] < $on)
            || bccomp($total, '0', 4) <= 0 || PurchasePolicyTerms::currencyScale($currency) !== (int) $terms['minor_units']) {
            return null;
        }
        $seller = $lock
            ? $this->entities->lock($organizationId, (int) $terms['seller_id'])
            : $this->entities->find($organizationId, (int) $terms['seller_id']);
        if ($seller === null || $seller->status !== 'active' || $seller->currency !== $currency) {
            return null;
        }

        return [$offer, $policy, $seller, $hash];
    }

    private function resolve(int $organizationId, string $publicCode, ?string $currency, string $on, bool $lock): ?PreparedDigitalOffer
    {
        $current = $this->currentPolicy($organizationId, $publicCode, $currency, $on, $lock);
        if ($current === null) {
            return null;
        }
        [$offer, $policy, $seller, $hash] = $current;
        $terms = $policy->terms;
        $window = DigitalAccessWindow::read($terms['reviewed_access_window'] ?? null, $policy->fulfilment, isset($terms['duration_days']) ? (int) $terms['duration_days'] : null);
        if ($window === null) {
            return null;
        }
        [$release, $capability] = $this->digital->resolve($organizationId, $terms);
        if ($release === null && $capability === null) {
            return null;
        }

        return new PreparedDigitalOffer(
            purchase: PurchaseSnapshotFactory::make($organizationId, $offer, $policy, $seller, $hash),
            release: $release, capability: $capability,
            durationDays: isset($terms['duration_days']) ? (int) $terms['duration_days'] : null,
            outputFormat: isset($terms['output_format']) ? (string) $terms['output_format'] : null,
            generationQuota: isset($terms['generation_quota']) ? (int) $terms['generation_quota'] : null,
            accessWindow: $window,
        );
    }
}
