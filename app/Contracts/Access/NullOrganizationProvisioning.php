<?php

namespace App\Contracts\Access;

use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Str;

/** Without the Access module there are no roles: organisations and memberships only. */
final class NullOrganizationProvisioning implements OrganizationProvisioning
{
    public function bootstrap(User $founder, string $name, ?string $slug = null, string $currency = 'XOF'): Organization
    {
        $organization = Organization::create([
            'name' => $name,
            'slug' => Str::slug($slug !== null && trim($slug) !== '' ? $slug : $name),
            'currency' => $currency,
        ]);

        Membership::create(['organization_id' => $organization->id, 'user_id' => $founder->id, 'status' => 'active']);

        return $organization;
    }

    public function addMember(Organization $organization, User $user, string $displayName, string $roleCode, Membership $grantedBy): Membership
    {
        return Membership::create(['organization_id' => $organization->id, 'user_id' => $user->id, 'status' => 'active']);
    }
}
