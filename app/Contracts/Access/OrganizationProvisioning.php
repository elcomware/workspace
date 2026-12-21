<?php

namespace App\Contracts\Access;

use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Container\Attributes\Bind;

/**
 * Creating organisations and bringing people into them with a role: the
 * founder bootstrap (baseline roles, permissions, Executive Director) and an
 * active member holding one role. Used by onboarding flows and demo seeding.
 * Implemented by the Access module.
 */
#[Bind(NullOrganizationProvisioning::class)]
interface OrganizationProvisioning
{
    /** Create an organisation whose founder becomes its first active member. */
    public function bootstrap(User $founder, string $name, ?string $slug = null, string $currency = 'XOF'): Organization;

    /** Add an active member with a display name and one role (by role code). */
    public function addMember(Organization $organization, User $user, string $displayName, string $roleCode, Membership $grantedBy): Membership;
}
