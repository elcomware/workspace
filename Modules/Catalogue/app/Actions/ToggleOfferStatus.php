<?php

namespace Modules\Catalogue\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Catalogue\Models\Offer;

final class ToggleOfferStatus
{
    public function __construct(private readonly AuditTrail $audit) {}

    public function handle(Organization $organization, Membership $actor, Offer $offer): Offer
    {
        if ($offer->organization_id !== $organization->id) {
            abort(404);
        }

        return DB::transaction(function () use ($organization, $actor, $offer): Offer {
            $locked = Offer::query()->where('organization_id', $organization->id)->lockForUpdate()->findOrFail($offer->id);
            $locked->forceFill(['active' => ! $locked->active, 'purchase_publication_token' => (string) Str::uuid()])->save();
            $this->audit->record($organization, $actor, 'offer.status_toggled', 'offer', $locked->id, [
                'active' => $locked->active,
            ]);

            return $locked;
        });
    }
}
