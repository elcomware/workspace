<?php

namespace Modules\Catalogue\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\LegalEntities;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Catalogue\Actions\PublishPurchasePolicy;
use Modules\Catalogue\Actions\SavePurchasePolicyDraft;
use Modules\Catalogue\Models\Offer;
use Modules\Catalogue\Models\OfferPurchasePolicy;
use Modules\Catalogue\Services\PurchasePolicyTerms;

final class PurchasePolicyController
{
    public function __construct(private readonly AccessControl $access) {}

    public function show(Request $request, Organization $organization, Offer $offer, LegalEntities $entities): Response
    {
        $this->authorize($request, $organization, $offer);
        $query = OfferPurchasePolicy::query()->where('organization_id', $organization->id)->where('offer_id', $offer->id);
        $latest = (clone $query)->latest('id')->first();
        $approved = (clone $query)->where('status', 'approved')->latest('id')->first();
        $hash = PurchasePolicyTerms::publicationHash($offer);

        return Inertia::render('catalogue/purchase-policy', [
            'organization' => ['slug' => $organization->slug, 'name' => $organization->name],
            'offer' => ['id' => $offer->id, 'name' => $offer->name, 'published' => $hash !== null],
            'latest' => $latest === null ? null : ['id' => $latest->id, 'status' => $latest->status, 'terms' => $latest->terms, 'current' => $latest->publication_hash === $hash],
            'approved' => $approved === null ? null : ['id' => $approved->id, 'mode' => $approved->mode->value, 'terms' => $approved->terms, 'current' => $hash !== null && $approved->publication_hash === $hash],
            'entities' => array_values(array_map(static fn ($entity): array => ['id' => $entity->id, 'name' => $entity->name, 'currency' => $entity->currency, 'minorUnits' => PurchasePolicyTerms::currencyScale($entity->currency)],
                array_filter($entities->forOrganization($organization->id), static fn ($entity): bool => $entity->status === 'active'))),
        ]);
    }

    public function store(Request $request, Organization $organization, Offer $offer, SavePurchasePolicyDraft $action): RedirectResponse
    {
        $actor = $this->authorize($request, $organization, $offer);
        $request->validate(['revision' => ['nullable', 'integer', 'min:1'], 'terms' => ['required', 'array']]);
        /** @var array<string,mixed> $terms */
        $terms = $request->input('terms');
        $action->handle($organization, $actor, $offer, $terms, $request->filled('revision') ? $request->integer('revision') : null);

        return back();
    }

    public function publish(Request $request, Organization $organization, Offer $offer, PublishPurchasePolicy $action): RedirectResponse
    {
        $actor = $this->authorize($request, $organization, $offer);
        $request->validate(['revision' => ['required', 'integer', 'min:1']]);
        $action->handle($organization, $actor, $offer, $request->integer('revision'));

        return back();
    }

    private function authorize(Request $request, Organization $organization, Offer $offer): Membership
    {
        abort_unless($offer->organization_id === $organization->id, 404);
        abort_unless($this->access->hasPermission($request->user(), $organization, 'catalogue.manage'), 403);
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');

        return $actor;
    }
}
