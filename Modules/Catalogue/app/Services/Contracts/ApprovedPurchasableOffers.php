<?php

namespace Modules\Catalogue\Services\Contracts;

use App\Contracts\Access\LegalEntities;
use App\Contracts\Catalogue\PurchasableOffers;
use App\Contracts\Catalogue\PurchaseMode;
use App\Contracts\Catalogue\PurchaseSnapshot;
use Illuminate\Support\Facades\DB;
use Modules\Catalogue\Models\Offer;
use Modules\Catalogue\Models\OfferPurchasePolicy;
use Modules\Catalogue\Services\PurchasePolicyTerms;
use Modules\Catalogue\Services\PurchaseSnapshotFactory;
use Modules\Catalogue\Support\PublicOfferCode;

final class ApprovedPurchasableOffers implements PurchasableOffers
{
    public function __construct(private readonly LegalEntities $entities) {}

    public function find(int $organizationId, string $publicCode, string $currency, string $on): ?PurchaseSnapshot
    {
        return $this->resolve($organizationId, $publicCode, $currency, $on, false);
    }

    public function lock(int $organizationId, string $publicCode, string $currency, string $on): ?PurchaseSnapshot
    {
        abort_unless(DB::transactionLevel() > 0, 500);

        return $this->resolve($organizationId, $publicCode, $currency, $on, true);
    }

    private function resolve(int $organizationId, string $publicCode, string $currency, string $on, bool $lock): ?PurchaseSnapshot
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
        if ($policy === null || $policy->mode !== PurchaseMode::FixedRequest || $policy->publication_hash !== $hash) {
            return null;
        }
        $t = $policy->terms;
        if ($t['currency'] !== $currency || $t['effective_from'] > $on || (isset($t['effective_to']) && $t['effective_to'] < $on)) {
            return null;
        }
        $entity = $lock
            ? $this->entities->lock($organizationId, (int) $t['seller_id'])
            : $this->entities->find($organizationId, (int) $t['seller_id']);
        if ($entity === null || $entity->status !== 'active' || $entity->currency !== $currency) {
            return null;
        }

        return PurchaseSnapshotFactory::make($organizationId, $offer, $policy, $entity, $hash);
    }

    public function options(int $organizationId, string $search, string $on): array
    {
        $latest = OfferPurchasePolicy::query()->where('organization_id', $organizationId)
            ->where('status', 'approved')->selectRaw('max(id)')->groupBy('offer_id');
        $policies = OfferPurchasePolicy::query()->where('organization_id', $organizationId)
            ->whereIn('id', $latest)->where('mode', PurchaseMode::FixedRequest->value)
            ->where('terms->effective_from', '<=', $on)
            ->where(fn ($q) => $q->whereNull('terms->effective_to')->orWhere('terms->effective_to', '>=', $on));
        $aliases = Offer::query()->where('organization_id', $organizationId)
            ->selectRaw(PublicOfferCode::SQL)->groupByRaw(PublicOfferCode::SQL)->havingRaw('count(*) = 1');
        $query = Offer::query()->where('organization_id', $organizationId)->where('active', true)
            ->whereNotNull('published_content')->whereIn(DB::raw(PublicOfferCode::SQL), $aliases)
            ->whereIn('id', (clone $policies)->select('offer_id'));
        if (trim($search) !== '') {
            $needle = '%'.mb_strtolower(trim($search)).'%';
            $query->where(fn ($q) => $q->whereRaw('lower(name) like ?', [$needle])->orWhereRaw('lower(code) like ?', [$needle]));
        }
        $offers = $query->orderBy('name')->orderBy('id')->limit(50)->get();
        $byOffer = $policies->whereIn('offer_id', $offers->modelKeys())->get()->keyBy('offer_id');
        $entities = [];
        foreach ($this->entities->forOrganization($organizationId) as $entity) {
            $entities[$entity->id] = $entity;
        }
        $result = [];
        foreach ($offers as $offer) {
            $policy = $byOffer->get($offer->id);
            $hash = PurchasePolicyTerms::publicationHash($offer);
            if ($policy === null || $hash === null || $policy->publication_hash !== $hash) {
                continue;
            }
            $entity = $entities[(int) $policy->terms['seller_id']] ?? null;
            if ($entity === null || $entity->status !== 'active' || $entity->currency !== $policy->terms['currency']) {
                continue;
            }
            $result[] = PurchaseSnapshotFactory::make($organizationId, $offer, $policy, $entity, $hash);
        }

        return $result;
    }
}
