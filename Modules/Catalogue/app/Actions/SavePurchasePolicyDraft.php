<?php

namespace Modules\Catalogue\Actions;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Access\LegalEntities;
use App\Contracts\Media\MediaAssets;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Catalogue\Models\Offer;
use Modules\Catalogue\Models\OfferPurchasePolicy;
use Modules\Catalogue\Services\PurchasePolicyTerms;

final class SavePurchasePolicyDraft
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly AuditTrail $audit,
        private readonly LegalEntities $entities,
        private readonly MediaAssets $media,
    ) {}

    /** @param array<string,mixed> $input */
    public function handle(Organization $organization, Membership $actor, Offer $offer, array $input, ?int $expectedLatest): OfferPurchasePolicy
    {
        abort_unless($offer->organization_id === $organization->id, 404);
        $terms = PurchasePolicyTerms::draft($input);

        return DB::transaction(function () use ($organization, $actor, $offer, $terms, $expectedLatest): OfferPurchasePolicy {
            $actor = $this->access->lockGlobalPermission($organization, $actor, 'catalogue.manage');
            $locked = Offer::query()->where('organization_id', $organization->id)->lockForUpdate()->findOrFail($offer->id);
            $latest = OfferPurchasePolicy::query()->where('organization_id', $organization->id)->where('offer_id', $locked->id)->latest('id')->first();
            if ($latest?->id !== $expectedLatest) {
                throw ValidationException::withMessages(['revision' => __('Purchase policy changed. Review the latest version.')]);
            }
            if (isset($terms['seller_id'])) {
                $entity = $this->entities->find($organization->id, (int) $terms['seller_id']);
                if ($entity === null || $entity->status !== 'active') {
                    throw ValidationException::withMessages(['seller_id' => __('Choose a legal entity in this organisation.')]);
                }
                $scale = PurchasePolicyTerms::currencyScale($entity->currency);
                if ($scale === null || (isset($terms['currency']) && $terms['currency'] !== $entity->currency)
                    || (isset($terms['minor_units']) && (int) $terms['minor_units'] !== $scale)) {
                    throw ValidationException::withMessages(['currency' => __('Check the amount, tax rate and currency precision.')]);
                }
                $terms['currency'] = $entity->currency;
                $terms['minor_units'] = $scale;
            }
            if (isset($terms['asset_id'])) {
                $asset = $this->media->find($organization->id, [(int) $terms['asset_id']])[(int) $terms['asset_id']] ?? null;
                if ($asset === null || $asset->publicUrl !== null || $asset->scanStatus !== 'clean') {
                    throw ValidationException::withMessages(['asset_id' => __('Choose a private, checked asset.')]);
                }
            }

            $draft = OfferPurchasePolicy::query()->create([
                'organization_id' => $organization->id, 'offer_id' => $locked->id, 'actor_id' => $actor->id,
                'status' => 'draft', 'mode' => $terms['mode'], 'fulfilment' => $terms['fulfilment'],
                'publication_hash' => PurchasePolicyTerms::publicationHash($locked), 'terms' => $terms,
            ]);
            $this->audit->record($organization, $actor, 'offer.purchase_policy_draft', 'offer_purchase_policy', $draft->id, ['offer_id' => $locked->id, 'mode' => $draft->mode->value]);

            return $draft;
        });
    }
}
