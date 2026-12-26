<?php

namespace Modules\Access\Actions;

use App\Models\Membership;
use App\Models\Organization;
use Modules\Access\Models\RoleAssignment;
use Modules\Access\Services\AuditLogger;

final class RevokeRoleAssignment
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(Organization $organization, Membership $actor, RoleAssignment $assignment): RoleAssignment
    {
        if ($assignment->organization_id !== $organization->id) {
            abort(404);
        }

        if ($assignment->ends !== null && $assignment->ends->lte(now())) {
            return $assignment;
        }

        $endAt = now()->lt($assignment->starts) ? $assignment->starts : now();
        $assignment->update(['ends' => $endAt]);

        $this->audit->record($organization, $actor, 'role.revoked', 'role_assignment', $assignment->id, [
            'member_id' => $assignment->member_id,
            'role_id' => $assignment->role_id,
        ]);

        return $assignment;
    }
}
