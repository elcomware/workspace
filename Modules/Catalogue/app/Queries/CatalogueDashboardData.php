<?php

namespace Modules\Catalogue\Queries;

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\Organization;
use Modules\Catalogue\Models\Offer;
use Modules\Catalogue\Models\OfferOutput;
use Modules\Catalogue\Models\OfferPrice;
use Modules\Catalogue\Models\ServiceGroup;
use Modules\Catalogue\Services\OfferEntries;

final class CatalogueDashboardData
{
    public function __construct(private readonly AccessControl $access) {}

    /** @return array<string, mixed> */
    public function forOrganization(Organization $organization, Membership $membership): array
    {
        $codes = $this->access->effectivePermissionCodes($membership);
        $canManage = in_array('catalogue.manage', $codes, true) || in_array('access.manage', $codes, true);

        $serviceGroups = ServiceGroup::query()
            ->where('organization_id', $organization->id)
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'description', 'strategy'])
            ->all();

        $today = now()->toDateString();

        $offers = Offer::query()
            ->where('organization_id', $organization->id)
            ->with(['group:id,code,name', 'prices', 'outputs'])
            ->orderBy('name')
            ->get(['id', 'group_id', 'code', 'name', 'description', 'before_sale', 'after_sale', 'delivery_kind', 'active'])
            ->map(function (Offer $offer) use ($today): array {
                $currentPrice = $offer->prices->first(function (OfferPrice $p) use ($today): bool {
                    return $p->effective_from->toDateString() <= $today
                        && ($p->effective_to === null || $p->effective_to->toDateString() >= $today);
                });

                return [
                    'id' => $offer->id,
                    'group_id' => $offer->group_id,
                    'group_name' => $offer->group->name,
                    'code' => $offer->code,
                    'name' => $offer->name,
                    'description' => $offer->description,
                    'before_sale' => $offer->before_sale,
                    'after_sale' => $offer->after_sale,
                    'delivery_kind' => $offer->delivery_kind,
                    'active' => $offer->active,
                    'current_price' => $currentPrice instanceof OfferPrice ? [
                        'currency' => $currentPrice->currency,
                        'amount' => $currentPrice->amount,
                        'unit' => $currentPrice->unit,
                    ] : null,
                    'prices' => $offer->prices->map(fn (OfferPrice $p): array => [
                        'id' => $p->id,
                        'currency' => $p->currency,
                        'amount' => $p->amount,
                        'unit' => $p->unit,
                        'effective_from' => $p->effective_from->toDateString(),
                        'effective_to' => $p->effective_to?->toDateString(),
                    ])->all(),
                    'outputs' => $offer->outputs->map(fn (OfferOutput $o): array => [
                        'id' => $o->id,
                        'title' => $o->title,
                        'medium' => $o->medium,
                        'acceptance' => $o->acceptance,
                    ])->all(),
                ];
            })
            ->all();

        return [
            'organization' => [
                'id' => $organization->id,
                'name' => $organization->name,
                'slug' => $organization->slug,
                'currency' => $organization->currency,
            ],
            'serviceGroups' => $serviceGroups,
            'offers' => $offers,
            // Offers & pricing editor records (prototype CMS "offer" entries).
            'entries' => Offer::query()
                ->where('organization_id', $organization->id)
                ->with(['prices', 'publications'])
                ->orderBy('id')
                ->get()
                ->map(fn (Offer $offer): array => OfferEntries::entry($offer))
                ->values()
                ->all(),
            'capabilities' => [
                'manage' => $canManage,
            ],
        ];
    }
}
