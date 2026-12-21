<?php

namespace Modules\Delivery\Actions;

use App\Contracts\Access\MembershipRoles;
use Illuminate\Validation\ValidationException;
use Modules\Delivery\Models\Project;

final class AssignProjectTeam
{
    public function __construct(private MembershipRoles $roles) {}

    /** @param list<int> $ids */
    public function handle(Project $project, array $ids): void
    {
        $ids = array_values(array_unique([...$ids, $project->manager_id]));
        $roles = $this->roles->primaryRoleIds($project->organization_id, $ids);
        if (count($roles) !== count($ids)) {
            throw ValidationException::withMessages(['team' => 'Select active members with current organisation roles.']);
        }
        $project->members()->whereNotIn('member_id', $ids)->delete();
        $existing = $project->members()->pluck('member_id')->all();
        foreach ($roles as $member => $role) {
            if (! in_array($member, $existing, true)) {
                $project->members()->create(['organization_id' => $project->organization_id, 'member_id' => $member, 'role_id' => $role]);
            }
        }
    }
}
