<?php

namespace App\Contracts\Access;

use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Container\Attributes\Bind;

/**
 * Who may do what in an organisation: the active membership of a user and the
 * permission codes their current role assignments grant ("sales.orders.view", …),
 * optionally narrowed to a business unit. Every module authorises through it.
 * Implemented by the Access module.
 */
#[Bind(NullAccessControl::class)]
interface AccessControl
{
    /** The user's active membership, or null when absent, inactive or unverified. */
    public function activeMembership(User $user, Organization $organization): ?Membership;

    /** @return array<int, string> */
    public function effectivePermissionCodes(Membership $membership, ?int $unitId = null, ?int $teamId = null): array;

    /**
     * Presentation-only projection of an already scoped current grant snapshot.
     *
     * @param  array<int, string>  $codes
     */
    public function allowsPermissionCodes(array $codes, string $permissionCode): bool;

    /**
     * @param  array<int, string>  $codes
     * @return list<string> Exact registered operations, with scoped aliases resolved for presentation.
     */
    public function resourceCapabilities(array $codes): array;

    /**
     * Transactional positive global permission witness for durable sensitive actions.
     * Lock a current verified actor and at least one qualifying permission grant.
     */
    public function lockGlobalPermission(Organization $organization, Membership $actor, string $permissionCode): Membership;

    /**
     * True when a current, scoped grant authorizes the required operation.
     * Canonical requirements are registered module.resource.action codes;
     * legacy module-wide permissions retain their migration-era behavior.
     */
    public function hasPermission(User $user, Organization $organization, string $permissionCode, ?int $unitId = null, ?int $teamId = null): bool;
}
