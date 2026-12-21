<?php

namespace Modules\Access\Services\Contracts;

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Models\MemberProfile;
use Modules\Access\Models\Role;
use Modules\Access\Models\RoleAssignment;

final class OrganizationProvisioner implements OrganizationProvisioning
{
    public function __construct(private readonly BootstrapOrganization $bootstrap) {}

    public function bootstrap(User $founder, string $name, ?string $slug = null, string $currency = 'XOF'): Organization
    {
        return $this->bootstrap->handle($founder, $name, $slug, $currency);
    }

    public function addMember(Organization $organization, User $user, string $displayName, string $roleCode, Membership $grantedBy): Membership
    {
        return DB::transaction(function () use ($organization, $user, $displayName, $roleCode, $grantedBy): Membership {
            $membership = Membership::query()->create([
                'organization_id' => $organization->id,
                'user_id' => $user->id,
                'status' => 'active',
            ]);

            MemberProfile::create([
                'organization_id' => $organization->id,
                'member_id' => $membership->id,
                'display_name' => $displayName,
                'theme' => 'light',
                'notify' => ['approvals' => true, 'invitations' => true],
            ]);

            $role = Role::query()
                ->where('organization_id', $organization->id)
                ->where('code', $roleCode)
                ->firstOrFail();

            RoleAssignment::create([
                'organization_id' => $organization->id,
                'member_id' => $membership->id,
                'role_id' => $role->id,
                'unit_id' => null,
                'granted_by' => $grantedBy->id,
                'starts' => now()->subMinute(),
                'ends' => null,
            ]);

            return $membership;
        });
    }
}
