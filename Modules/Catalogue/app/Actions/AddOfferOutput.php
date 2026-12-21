<?php

namespace Modules\Catalogue\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Modules\Catalogue\Models\Offer;
use Modules\Catalogue\Models\OfferOutput;

final class AddOfferOutput
{
    public function __construct(private readonly AuditTrail $audit) {}

    /** @param array{title: string, medium: string, acceptance: string} $data */
    public function handle(Organization $organization, Membership $actor, Offer $offer, array $data): OfferOutput
    {
        if ($offer->organization_id !== $organization->id) {
            abort(404);
        }

        $output = OfferOutput::create([
            'organization_id' => $organization->id,
            'offer_id' => $offer->id,
            'title' => trim($data['title']),
            'medium' => trim($data['medium']),
            'acceptance' => trim($data['acceptance']),
        ]);

        $this->audit->record($organization, $actor, 'offer_output.created', 'offer_output', $output->id, [
            'offer_id' => $offer->id,
            'title' => $output->title,
        ]);

        return $output;
    }
}
