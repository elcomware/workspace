<?php

namespace Modules\Publishing\Queries;

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\Organization;

final class PublishingDashboardData
{
    public function __construct(private readonly AccessControl $access) {}

    /** @return array<string, mixed> */
    public function forOrganization(Organization $organization, Membership $membership): array
    {
        $codes = $this->access->effectivePermissionCodes($membership);
        $can = fn (string $perm): bool => in_array($perm, $codes, true) || in_array('access.manage', $codes, true);

        return [
            'organization' => [
                'id' => $organization->id,
                'name' => $organization->name,
                'slug' => $organization->slug,
                'currency' => $organization->currency,
            ],
            'capabilities' => [
                'manage' => $can('publishing.manage'),
                'publish' => $can('publishing.publish'),
            ],
        ];
    }
}
