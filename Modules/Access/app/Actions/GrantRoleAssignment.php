<?php

namespace Modules\Access\Actions;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Access\Models\Role;
use Modules\Access\Models\RoleAssignment;
use Modules\Access\Models\Team;
use Modules\Access\Models\Unit;
use Modules\Access\Services\AuditLogger;

final class GrantRoleAssignment
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array{member_id: int, role_id: int, unit_id?: int|null, team_id?: int|null, starts?: string|null, ends?: string|null} $data */
    public function handle(Organization $organization, Membership $actor, array $data): RoleAssignment
    {
        if (! Membership::query()->where('organization_id', $organization->id)->whereKey($data['member_id'])->exists()) {
            throw ValidationException::withMessages(['member_id' => 'Member must belong to this organisation.']);
        }

        if (! Role::query()->where('organization_id', $organization->id)->whereKey($data['role_id'])->exists()) {
            throw ValidationException::withMessages(['role_id' => 'Role must belong to this organisation.']);
        }

        $unitId = $data['unit_id'] ?? null;
        $teamId = $data['team_id'] ?? null;
        if (($unitId !== null && $teamId !== null) || ($teamId !== null && ! Team::query()->where('organization_id', $organization->id)->whereKey($teamId)->exists())) {
            throw ValidationException::withMessages(['team_id' => __('Choose one scope within this organisation.')]);
        }
        if ($unitId !== null && ! Unit::query()->where('organization_id', $organization->id)->whereKey($unitId)->exists()) {
            throw ValidationException::withMessages(['unit_id' => 'Unit must belong to this organisation.']);
        }

        $starts = isset($data['starts']) && $data['starts'] !== '' ? Carbon::parse($data['starts']) : now();
        $ends = isset($data['ends']) && $data['ends'] !== '' ? Carbon::parse($data['ends']) : null;

        if ($ends !== null && $ends->lt($starts)) {
            throw ValidationException::withMessages(['ends' => 'End date must be on or after the start date.']);
        }

        return DB::transaction(function () use ($organization, $actor, $data, $unitId, $teamId, $starts, $ends): RoleAssignment {
            Role::query()->where('organization_id', $organization->id)->whereKey($data['role_id'])->lockForUpdate()->firstOrFail();
            $assignment = RoleAssignment::create([
                'organization_id' => $organization->id,
                'member_id' => $data['member_id'],
                'role_id' => $data['role_id'],
                'unit_id' => $unitId,
                'team_id' => $teamId,
                'granted_by' => $actor->id,
                'starts' => $starts,
                'ends' => $ends,
            ]);

            $this->audit->record($organization, $actor, 'role.assigned', 'role_assignment', $assignment->id, [
                'member_id' => $assignment->member_id,
                'role_id' => $assignment->role_id,
                'unit_id' => $assignment->unit_id,
                'team_id' => $assignment->team_id,
            ]);

            return $assignment;
        }, 3);
    }
}
