<?php

namespace Modules\Catalogue\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Contracts\Publishing\PublishedOffers;
use App\Contracts\Publishing\PublishedWebsite;
use App\Models\Membership;
use App\Models\Organization;
use App\Support\CmsPreviewTranslations;
use App\Support\PublicOfferRoute;
use App\Support\PublicSiteSeo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Catalogue\Actions\AddOfferOutput;
use Modules\Catalogue\Actions\AddOfferPrice;
use Modules\Catalogue\Actions\CreateOffer;
use Modules\Catalogue\Actions\CreateServiceGroup;
use Modules\Catalogue\Actions\ToggleOfferStatus;
use Modules\Catalogue\Models\Offer;
use Modules\Catalogue\Queries\CatalogueDashboardData;

final class CatalogueController
{
    public function __construct(private readonly AccessControl $access) {}

    public function index(Request $request, Organization $organization, CatalogueDashboardData $data): Response
    {
        /** @var Membership $membership */
        $membership = $request->attributes->get('active_membership');

        $liveOfferUrls = [];
        $publicPricingUrls = [];
        if ($organization->slug === config('app.public_site_organization', 'elcomware-studio')) {
            $entries = [
                ...app(PublishedWebsite::class)->entries($organization->id),
                ...app(PublishedOffers::class)->entries($organization->id),
            ];
            foreach (PublicOfferRoute::published($entries) as $entry) {
                $id = $entry->catalogueId();
                if ($id === null) {
                    continue;
                }
                foreach (PublicOfferRoute::languages($entry) as $language) {
                    $liveOfferUrls[(string) $id][$language] = PublicSiteSeo::path($language, 'offers/'.$entry->id);
                }
            }
            foreach (PublicSiteSeo::LANGUAGES as $language) {
                $publicPricingUrls[$language] = PublicSiteSeo::path($language, 'pricing');
            }
        }

        return Inertia::render('catalogue/index', [
            ...$data->forOrganization($organization, $membership),
            'cmsPreviewTranslations' => CmsPreviewTranslations::both(),
            'liveOfferUrls' => $liveOfferUrls,
            'publicPricingUrls' => $publicPricingUrls,
        ]);
    }

    public function storeGroup(Request $request, Organization $organization, CreateServiceGroup $action): RedirectResponse
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'catalogue.manage'), 403);

        $request->validate([
            'code' => ['required', 'string', 'max:40', Rule::unique('service_groups', 'code')->where('organization_id', $organization->id)],
            'name' => ['required', 'string', 'max:140'],
            'description' => ['required', 'string'],
            'strategy' => ['required', 'string', 'max:48'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, [
            'code' => $request->string('code')->toString(),
            'name' => $request->string('name')->toString(),
            'description' => $request->string('description')->toString(),
            'strategy' => $request->string('strategy')->toString(),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Service group created.']);

        return back();
    }

    public function storeOffer(Request $request, Organization $organization, CreateOffer $action): RedirectResponse
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'catalogue.manage'), 403);

        $request->validate([
            'group_id' => ['required', 'integer', 'min:1'],
            'code' => ['required', 'string', 'max:48', Rule::unique('offers', 'code')->where('organization_id', $organization->id)],
            'name' => ['required', 'string', 'max:180'],
            'description' => ['required', 'string'],
            'before_sale' => ['required', 'string'],
            'after_sale' => ['required', 'string'],
            'delivery_kind' => ['required', 'string', 'max:24'],
            'active' => ['sometimes', 'boolean'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, [
            'group_id' => $request->integer('group_id'),
            'code' => $request->string('code')->toString(),
            'name' => $request->string('name')->toString(),
            'description' => $request->string('description')->toString(),
            'before_sale' => $request->string('before_sale')->toString(),
            'after_sale' => $request->string('after_sale')->toString(),
            'delivery_kind' => $request->string('delivery_kind')->toString(),
            'active' => $request->boolean('active', true),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Offer created.']);

        return back();
    }

    public function toggleOffer(Request $request, Organization $organization, Offer $offer, ToggleOfferStatus $action): RedirectResponse
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'catalogue.manage'), 403);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, $offer);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Offer availability updated.']);

        return back();
    }

    public function storePrice(Request $request, Organization $organization, Offer $offer, AddOfferPrice $action): RedirectResponse
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'catalogue.manage'), 403);

        $request->validate([
            'currency' => ['required', 'string', 'size:3'],
            'amount' => ['required', 'numeric', 'min:0'],
            'effective_from' => ['required', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'unit' => ['required', 'string', 'max:32'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, $offer, [
            'currency' => $request->string('currency')->toString(),
            'amount' => $request->string('amount')->toString(),
            'effective_from' => $request->string('effective_from')->toString(),
            'effective_to' => $request->filled('effective_to') ? $request->string('effective_to')->toString() : null,
            'unit' => $request->string('unit')->toString(),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Offer price added.']);

        return back();
    }

    public function storeOutput(Request $request, Organization $organization, Offer $offer, AddOfferOutput $action): RedirectResponse
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'catalogue.manage'), 403);

        $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'medium' => ['required', 'string', 'max:32'],
            'acceptance' => ['required', 'string'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, $offer, [
            'title' => $request->string('title')->toString(),
            'medium' => $request->string('medium')->toString(),
            'acceptance' => $request->string('acceptance')->toString(),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Deliverable output added.']);

        return back();
    }
}
