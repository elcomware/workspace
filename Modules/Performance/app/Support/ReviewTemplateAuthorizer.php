<?php

namespace Modules\Performance\Support;

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Auth\Access\AuthorizationException;

final class ReviewTemplateAuthorizer
{
    public function __construct(private readonly AccessControl $access) {}

    public function manager(Organization $organization, Membership $actor): Membership
    {
        $current = $this->access->activeMembership($actor->user()->firstOrFail(), $organization);
        if ($current === null || $current->id !== $actor->id) {
            throw new AuthorizationException;
        }
        $permissions = $this->access->effectivePermissionCodes($current);
        if (! in_array('performance.manage', $permissions, true) && ! in_array('access.manage', $permissions, true)) {
            throw new AuthorizationException;
        }

        return $current;
    }
}
