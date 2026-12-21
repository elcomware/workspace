<?php

namespace Modules\Access\Actions;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Validation\ValidationException;
use Modules\Access\Models\Location;
use Modules\Access\Models\Unit;
use Modules\Access\Services\AuditLogger;
use Modules\Access\Services\UnitCycleDetector;

final class UpdateUnit
{
    public function __construct(
        private readonly UnitCycleDetector $cycles,
        private readonly AuditLogger $audit,
    ) {}

    /** @param array{name?: string, parent_id?: int|null, location_id?: int|null, lead_id?: int|null} $data */
    public function handle(Organization $organization, Membership $actor, Unit $unit, array $data): Unit
    {
        if ($unit->organization_id !== $organization->id) {
            abort(404);
        }

        $parentId = array_key_exists('parent_id', $data) ? $data['parent_id'] : $unit->parent_id;
        $locationId = array_key_exists('location_id', $data) ? $data['location_id'] : $unit->location_id;
        $leadId = array_key_exists('lead_id', $data) ? $data['lead_id'] : $unit->lead_id;

        if ($parentId !== null && ! Unit::query()->where('organization_id', $organization->id)->whereKey($parentId)->exists()) {
            throw ValidationException::withMessages(['parent_id' => 'Parent unit must belong to this organisation.']);
        }

        if ($this->cycles->wouldCreateCycle($organization, $unit->id, $parentId)) {
            throw ValidationException::withMessages(['parent_id' => 'Moving a unit under itself or one of its descendants creates a cycle.']);
        }

        if ($locationId !== null && ! Location::query()->where('organization_id', $organization->id)->whereKey($locationId)->exists()) {
            throw ValidationException::withMessages(['location_id' => 'Location must belong to this organisation.']);
        }

        if ($leadId !== null && ! Membership::query()->where('organization_id', $organization->id)->whereKey($leadId)->exists()) {
            throw ValidationException::withMessages(['lead_id' => 'Lead must belong to this organisation.']);
        }

        $unit->fill([
            'name' => array_key_exists('name', $data) ? trim((string) $data['name']) : $unit->name,
            'parent_id' => $parentId,
            'location_id' => $locationId,
            'lead_id' => $leadId,
        ])->save();

        $this->audit->record($organization, $actor, 'unit.updated', 'unit', $unit->id, [
            'name' => $unit->name,
            'parent_id' => $unit->parent_id,
            'location_id' => $unit->location_id,
            'lead_id' => $unit->lead_id,
        ]);

        return $unit;
    }
}
