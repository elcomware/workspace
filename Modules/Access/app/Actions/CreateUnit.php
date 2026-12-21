<?php

namespace Modules\Access\Actions;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Access\Models\Location;
use Modules\Access\Models\Unit;
use Modules\Access\Services\AuditLogger;
use Modules\Access\Services\UnitCycleDetector;

final class CreateUnit
{
    public function __construct(
        private readonly UnitCycleDetector $cycles,
        private readonly AuditLogger $audit,
    ) {}

    /** @param array{code: string, name: string, parent_id?: int|null, location_id?: int|null, lead_id?: int|null} $data */
    public function handle(Organization $organization, Membership $actor, array $data): Unit
    {
        $parentId = $data['parent_id'] ?? null;
        $locationId = $data['location_id'] ?? null;
        $leadId = $data['lead_id'] ?? null;

        if ($parentId !== null && ! Unit::query()->where('organization_id', $organization->id)->whereKey($parentId)->exists()) {
            throw ValidationException::withMessages(['parent_id' => 'Parent unit must belong to this organisation.']);
        }

        if ($locationId !== null && ! Location::query()->where('organization_id', $organization->id)->whereKey($locationId)->exists()) {
            throw ValidationException::withMessages(['location_id' => 'Location must belong to this organisation.']);
        }

        if ($leadId !== null && ! Membership::query()->where('organization_id', $organization->id)->whereKey($leadId)->exists()) {
            throw ValidationException::withMessages(['lead_id' => 'Lead must belong to this organisation.']);
        }

        if ($this->cycles->wouldCreateCycle($organization, null, $parentId)) {
            throw ValidationException::withMessages(['parent_id' => 'This parent creates a cycle in the unit hierarchy.']);
        }

        $unit = Unit::create([
            'organization_id' => $organization->id,
            'parent_id' => $parentId,
            'location_id' => $locationId,
            'code' => Str::upper(trim($data['code'])),
            'name' => trim($data['name']),
            'lead_id' => $leadId,
        ]);

        $this->audit->record($organization, $actor, 'unit.created', 'unit', $unit->id, [
            'code' => $unit->code,
            'name' => $unit->name,
            'parent_id' => $unit->parent_id,
        ]);

        return $unit;
    }
}
