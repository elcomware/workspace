<?php

namespace Modules\Access\Actions;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Access\Models\Role;
use Modules\Access\Models\RoleAssignment;

/**
 * Settings › Team access: replaces a member's organisation-wide role. Current
 * org-wide assignments end now and one for the new role starts. Unit-scoped
 * assignments are untouched. Members cannot change their own role.
 */
final class ChangeMemberRole
{
    public function __construct(
        private readonly GrantRoleAssignment $grant,
        private readonly RevokeRoleAssignment $revoke,
    ) {}

    public function handle(Organization $organization, Membership $actor, Membership $member, int $roleId): void
    {
        if ($member->organization_id !== $organization->id) {
            abort(404);
        }
        if ($member->id === $actor->id) {
            throw ValidationException::withMessages(['role_id' => 'Ask another administrator to change your own role.']);
        }
        if (! Role::query()->where('organization_id', $organization->id)->whereKey($roleId)->exists()) {
            throw ValidationException::withMessages(['role_id' => 'Role must belong to this organisation.']);
        }

        DB::transaction(function () use ($organization, $actor, $member, $roleId): void {
            $current = RoleAssignment::query()
                ->where('organization_id', $organization->id)
                ->where('member_id', $member->id)
                ->whereNull('unit_id')
                ->where('starts', '<=', now())
                ->where(fn ($q) => $q->whereNull('ends')->orWhere('ends', '>=', now()))
                ->get();

            if ($current->count() === 1 && $current->first()?->role_id === $roleId) {
                return;
            }

            foreach ($current as $assignment) {
                $this->revoke->handle($organization, $actor, $assignment);
            }
            $this->grant->handle($organization, $actor, ['member_id' => $member->id, 'role_id' => $roleId]);
        });
    }
}
