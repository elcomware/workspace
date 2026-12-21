<?php

namespace Modules\Catalogue\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Catalogue\Models\Offer;
use Modules\Catalogue\Models\ServiceGroup;

final class CreateOffer
{
    public function __construct(private readonly AuditTrail $audit) {}

    /**
     * @param array{
     *   group_id: int,
     *   code: string,
     *   name: string,
     *   description: string,
     *   before_sale: string,
     *   after_sale: string,
     *   delivery_kind: string,
     *   active?: bool
     * } $data
     */
    public function handle(Organization $organization, Membership $actor, array $data): Offer
    {
        if (! ServiceGroup::query()->where('organization_id', $organization->id)->whereKey($data['group_id'])->exists()) {
            throw ValidationException::withMessages(['group_id' => 'Service group must belong to this organisation.']);
        }

        $offer = Offer::create([
            'organization_id' => $organization->id,
            'group_id' => $data['group_id'],
            'code' => Str::snake(trim($data['code'])),
            'name' => trim($data['name']),
            'description' => trim($data['description']),
            'before_sale' => trim($data['before_sale']),
            'after_sale' => trim($data['after_sale']),
            'delivery_kind' => trim($data['delivery_kind']),
            'active' => $data['active'] ?? true,
        ]);

        $this->audit->record($organization, $actor, 'offer.created', 'offer', $offer->id, [
            'code' => $offer->code,
            'name' => $offer->name,
        ]);

        return $offer;
    }
}
