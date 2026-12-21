<?php

namespace Modules\Access\Actions;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Modules\Access\Models\Team;
use Modules\Access\Models\TeamMember;
use Modules\Access\Services\AuditLogger;

final class AssignTeamMember
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array{member_id: int, starts: string, ends?: string|null} $data */
    public function handle(Organization $organization, Membership $actor, Team $team, array $data): TeamMember
    {
        if ($team->organization_id !== $organization->id) {
            abort(404);
        }

        if (! Membership::query()->where('organization_id', $organization->id)->whereKey($data['member_id'])->exists()) {
            throw ValidationException::withMessages(['member_id' => 'Member must belong to this organisation.']);
        }

        $starts = Carbon::parse($data['starts'])->toDateString();
        $ends = isset($data['ends']) && $data['ends'] !== '' ? Carbon::parse($data['ends'])->toDateString() : null;

        if ($ends !== null && $ends < $starts) {
            throw ValidationException::withMessages(['ends' => 'End date must be on or after the start date.']);
        }

        $record = TeamMember::create([
            'organization_id' => $organization->id,
            'team_id' => $team->id,
            'member_id' => $data['member_id'],
            'starts' => $starts,
            'ends' => $ends,
        ]);

        $this->audit->record($organization, $actor, 'team.member_assigned', 'team_member', $record->id, [
            'team_id' => $team->id,
            'member_id' => $record->member_id,
            'starts' => $starts,
            'ends' => $ends,
        ]);

        return $record;
    }
}
