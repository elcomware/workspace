<?php

namespace Modules\Catalogue\Actions;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Access\LegalEntities;
use App\Contracts\Catalogue\FulfilmentKind;
use App\Contracts\Catalogue\PurchaseMode;
use App\Contracts\Commerce\DigitalReleaseChoices;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Catalogue\Models\Offer;
use Modules\Catalogue\Models\OfferPurchasePolicy;
use Modules\Catalogue\Services\DigitalPolicyTerms;
use Modules\Catalogue\Services\PurchasePolicyTerms;

final class PublishPurchasePolicy
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly AuditTrail $audit,
        private readonly LegalEntities $entities,
        private readonly DigitalPolicyTerms $digital,
        private readonly DigitalReleaseChoices $releaseChoices,
    ) {}

    public function handle(Organization $organization, Membership $actor, Offer $offer, int $draftId): OfferPurchasePolicy
    {
        abort_unless($offer->organization_id === $organization->id, 404);

        return DB::transaction(function () use ($organization, $actor, $offer, $draftId): OfferPurchasePolicy {
            $actor = $this->access->lockGlobalPermission($organization, $actor, 'catalogue.manage');
            $locked = Offer::query()->where('organization_id', $organization->id)->lockForUpdate()->findOrFail($offer->id);
            $latest = OfferPurchasePolicy::query()->where('organization_id', $organization->id)->where('offer_id', $offer->id)->latest('id')->first();
            if ($latest?->status === 'approved' && $latest->draft_id === $draftId) {
                return $latest;
            }
            if ($latest === null || $latest->id !== $draftId || $latest->status !== 'draft') {
                throw ValidationException::withMessages(['revision' => __('Purchase policy changed. Review the latest version.')]);
            }
            $terms = PurchasePolicyTerms::approve($latest->terms);
            $hash = PurchasePolicyTerms::publicationHash($locked);
            if ($latest->mode !== PurchaseMode::Enquiry) {
                if ($hash === null || $hash !== $latest->publication_hash) {
                    throw ValidationException::withMessages(['revision' => __('Publish the offer and review its current version before approval.')]);
                }
                $copy = $locked->published_content;
                $terms['title_en'] = data_get($copy, 'en.title');
                $terms['title_fr'] = data_get($copy, 'fr.title');
                if (! is_string($terms['title_en']) || trim($terms['title_en']) === '' || ! is_string($terms['title_fr']) || trim($terms['title_fr']) === '') {
                    throw ValidationException::withMessages(['revision' => __('Publish the offer and review its current version before approval.')]);
                }
                $entity = $this->entities->lock($organization->id, (int) $terms['seller_id']);
                if ($entity === null || $entity->status !== 'active' || $entity->currency !== $terms['currency']) {
                    throw ValidationException::withMessages(['seller_id' => __('Choose an active legal entity with the same currency.')]);
                }
            }
            if ($latest->mode === PurchaseMode::Digital) {
                if (in_array($latest->fulfilment, [FulfilmentKind::Software, FulfilmentKind::Template], true)
                    && (! isset($latest->terms['release_id']) || ! $this->releaseChoices->canSelect($actor->user, $organization, (int) $latest->terms['release_id']))) {
                    throw ValidationException::withMessages(['release_id' => __('Choose an eligible private release.')]);
                }
                $terms = [...$terms, ...$this->digital->approve($organization->id, $latest->terms)];
            }
            $approved = OfferPurchasePolicy::query()->create([
                'organization_id' => $organization->id, 'offer_id' => $offer->id, 'actor_id' => $actor->id,
                'draft_id' => $latest->id, 'status' => 'approved', 'mode' => $terms['mode'], 'fulfilment' => $terms['fulfilment'],
                'publication_hash' => $hash, 'terms' => $terms,
            ]);
            $this->audit->record($organization, $actor, 'offer.purchase_policy_approved', 'offer_purchase_policy', $approved->id, ['offer_id' => $offer->id, 'draft_id' => $latest->id, 'mode' => $approved->mode->value]);

            return $approved;
        });
    }
}
