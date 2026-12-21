<?php

namespace Modules\People\Actions;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Access\OrganizationUnits;
use App\Contracts\Access\UnitSummary;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\People\Models\Position;

final class CreatePosition
{
    public function __construct(
        private readonly AuditTrail $audit,
        private readonly OrganizationUnits $units,
    ) {}

    /** @param array{unit_id: int, title: string, grade: string, reports_to_id: int|null, description: string} $data */
    public function handle(Organization $organization, Membership $actor, array $data): Position
    {
        $unitIds = array_map(static fn (UnitSummary $unit): int => $unit->id, $this->units->forOrganization($organization->id));
        if (! in_array($data['unit_id'], $unitIds, true)) {
            throw ValidationException::withMessages(['unit_id' => 'Selected unit does not belong to this organisation.']);
        }
        if ($data['reports_to_id'] !== null && ! Position::query()->where('organization_id', $organization->id)->whereKey($data['reports_to_id'])->exists()) {
            throw ValidationException::withMessages(['reports_to_id' => 'Parent position does not belong to this organisation.']);
        }

        return DB::transaction(function () use ($organization, $actor, $data): Position {
            $position = Position::create([
                'organization_id' => $organization->id,
                'unit_id' => $data['unit_id'],
                'title' => trim($data['title']),
                'grade' => trim($data['grade']),
                'reports_to_id' => $data['reports_to_id'],
                'description' => trim($data['description']),
            ]);

            $this->audit->record($organization, $actor, 'people.position.created', 'position', $position->id, [
                'title' => $position->title,
            ]);

            return $position;
        });
    }
}
