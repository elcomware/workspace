<?php

namespace Modules\Access\Actions;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Validation\ValidationException;
use Modules\Access\Models\Team;
use Modules\Access\Models\Unit;
use Modules\Access\Services\AuditLogger;

final class CreateTeam
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array{unit_id: int, name: string, lead_id?: int|null} $data */
    public function handle(Organization $organization, Membership $actor, array $data): Team
    {
        $unit = Unit::query()->where('organization_id', $organization->id)->find($data['unit_id']);
        if (! $unit) {
            throw ValidationException::withMessages(['unit_id' => 'Unit must belong to this organisation.']);
        }

        $leadId = $data['lead_id'] ?? null;
        if ($leadId !== null && ! Membership::query()->where('organization_id', $organization->id)->whereKey($leadId)->exists()) {
            throw ValidationException::withMessages(['lead_id' => 'Lead must belong to this organisation.']);
        }

        $team = Team::create([
            'organization_id' => $organization->id,
            'unit_id' => $unit->id,
            'name' => trim($data['name']),
            'lead_id' => $leadId,
        ]);

        $this->audit->record($organization, $actor, 'team.created', 'team', $team->id, [
            'unit_id' => $team->unit_id,
            'name' => $team->name,
        ]);

        return $team;
    }
}
