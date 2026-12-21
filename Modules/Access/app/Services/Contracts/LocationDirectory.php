<?php

namespace Modules\Access\Services\Contracts;

use App\Contracts\Access\LocationSummary;
use App\Contracts\Access\OrganizationLocations;
use Modules\Access\Models\Location;

final class LocationDirectory implements OrganizationLocations
{
    public function forOrganization(int $organizationId): array
    {
        $locations = [];
        foreach (Location::query()->where('organization_id', $organizationId)->orderBy('name')->get(['id', 'name']) as $location) {
            $locations[] = new LocationSummary($location->id, $location->name);
        }

        return $locations;
    }
}
