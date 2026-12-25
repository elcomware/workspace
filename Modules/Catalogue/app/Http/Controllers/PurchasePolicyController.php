<?php

namespace Modules\Catalogue\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\LegalEntities;
use App\Contracts\Catalogue\DigitalAccessWindow;
use App\Contracts\Catalogue\FulfilmentKind;
use App\Contracts\Catalogue\PurchaseMode;
use App\Contracts\Commerce\DigitalCapabilities;
use App\Contracts\Commerce\DigitalReleaseChoices;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Catalogue\Actions\PublishPurchasePolicy;
use Modules\Catalogue\Actions\SavePurchasePolicyDraft;
use Modules\Catalogue\Models\Offer;
use Modules\Catalogue\Models\OfferPurchasePolicy;
use Modules\Catalogue\Services\PurchasePolicyTerms;

final class PurchasePolicyController
{
    public function __construct(private readonly AccessControl $access, private readonly DigitalReleaseChoices $releases, private readonly DigitalCapabilities $capabilities) {}

    public function show(Request $request, Organization $organization, Offer $offer, LegalEntities $entities): Response
    {
        $actor = $this->authorize($request, $organization, $offer);
        $query = OfferPurchasePolicy::query()->where('organization_id', $organization->id)->where('offer_id', $offer->id);
        $latest = (clone $query)->latest('id')->first();
        $approved = (clone $query)->where('status', 'approved')->latest('id')->first();
        $hash = PurchasePolicyTerms::publicationHash($offer);

        // A single current visibility check per release, even when draft and approval share it.
        $visibility = [];
        $canSelect = function (int $releaseId) use ($organization, $actor, &$visibility): bool {
            return $visibility[$releaseId] ??= $this->releases->canSelect($actor->user, $organization, $releaseId);
        };
        $visibleTerms = function (OfferPurchasePolicy $policy) use ($canSelect): array {
            $terms = Arr::except($policy->terms, ['release', 'capability', 'asset_id', 'asset_version_id', 'reviewed_access_window']);
            if (isset($terms['release_id']) && ! $canSelect((int) $terms['release_id'])) {
                unset($terms['release_id']);
            }

            return $terms;
        };
        $selectedRelease = null;
        if ($latest !== null && isset($latest->terms['release_id'], $latest->terms['release'])
            && $canSelect((int) $latest->terms['release_id'])) {
            $selectedRelease = ['id' => (int) $latest->terms['release_id'], 'label' => (string) $latest->terms['release']['label'], 'revision' => (int) $latest->terms['release']['revision']];
        }

        return Inertia::render('catalogue/purchase-policy', [
            'organization' => ['slug' => $organization->slug, 'name' => $organization->name],
            'offer' => ['id' => $offer->id, 'name' => $offer->name, 'published' => $hash !== null],
            'latest' => $latest === null ? null : ['id' => $latest->id, 'status' => $latest->status, 'terms' => $visibleTerms($latest), 'current' => $latest->publication_hash === $hash],
            'approved' => $approved === null ? null : ['id' => $approved->id, 'mode' => $approved->mode->value, 'terms' => $visibleTerms($approved), 'current' => $hash !== null && $approved->publication_hash === $hash && ($approved->mode !== PurchaseMode::Digital || DigitalAccessWindow::read($approved->terms['reviewed_access_window'] ?? null, $approved->fulfilment, isset($approved->terms['duration_days']) ? (int) $approved->terms['duration_days'] : null) !== null)],
            'selectedRelease' => $selectedRelease,
            'capabilities' => [
                ...$this->capabilities->options($organization->id, FulfilmentKind::Premium),
                ...$this->capabilities->options($organization->id, FulfilmentKind::Generation),
            ],
            'entities' => array_values(array_map(static fn ($entity): array => ['id' => $entity->id, 'name' => $entity->name, 'currency' => $entity->currency, 'minorUnits' => PurchasePolicyTerms::currencyScale($entity->currency)],
                array_filter($entities->forOrganization($organization->id), static fn ($entity): bool => $entity->status === 'active'))),
        ]);
    }

    public function releaseOptions(Request $request, Organization $organization, Offer $offer): JsonResponse
    {
        $actor = $this->authorize($request, $organization, $offer);
        $request->validate(['search' => ['nullable', 'string', 'max:80'], 'before' => ['nullable', 'integer', 'min:1']]);
        $page = $this->releases->page($actor->user, $organization, $request->string('search')->toString(), $request->filled('before') ? $request->integer('before') : null);

        return response()->json($page)->header('Cache-Control', 'private, no-store');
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
