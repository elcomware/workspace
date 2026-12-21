<?php

namespace Modules\Access\Actions;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Str;
use Modules\Access\Models\Location;
use Modules\Access\Services\AuditLogger;

final class CreateLocation
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array{name: string, country: string, city: string, address?: string|null, timezone: string} $data */
    public function handle(Organization $organization, Membership $actor, array $data): Location
    {
        $location = Location::create([
            'organization_id' => $organization->id,
            'name' => trim($data['name']),
            'country' => Str::upper($data['country']),
            'city' => trim($data['city']),
            'address' => isset($data['address']) && trim($data['address']) !== '' ? trim($data['address']) : null,
            'timezone' => $data['timezone'],
        ]);

        $this->audit->record($organization, $actor, 'location.created', 'location', $location->id, [
            'name' => $location->name,
            'country' => $location->country,
            'city' => $location->city,
        ]);

        return $location;
    }
}
