<?php

namespace Modules\Access\Services\Contracts;

use App\Contracts\Access\MemberDirectory;
use App\Contracts\Access\OrganizationUnits;
use App\Contracts\Access\UnitSummary;
use Modules\Access\Models\Team;
use Modules\Access\Models\Unit;

final class OrganizationUnitDirectory implements OrganizationUnits
{
    public function __construct(private readonly MemberDirectory $members) {}

    public function namesForIds(int $organizationId, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return Unit::query()->where('organization_id', $organizationId)->whereIntegerInRaw('id', $ids)->get(['id', 'name'])->mapWithKeys(fn (Unit $unit): array => [$unit->id => $unit->name])->all();
    }

    public function forOrganization(int $organizationId): array
    {
        $names = $this->members->displayNames($organizationId);
        $units = Unit::query()
            ->where('organization_id', $organizationId)
            ->with(['teams' => static fn ($q) => $q->orderBy('name')])
            ->orderBy('name')
            ->get(['id', 'parent_id', 'code', 'name', 'lead_id', 'officer_title', 'charter']);

        return array_values($units->map(static function (Unit $unit) use ($names): UnitSummary {
            /** @var list<array{id: int, name: string}> $teams */
            $teams = array_values($unit->teams->map(static fn (Team $team): array => [
                'id' => (int) $team->id,
                'name' => (string) $team->name,
            ])->all());

            return new UnitSummary(
                id: (int) $unit->id,
                code: (string) $unit->code,
                name: (string) $unit->name,
                parentId: $unit->parent_id !== null ? (int) $unit->parent_id : null,
                leadMemberId: $unit->lead_id !== null ? (int) $unit->lead_id : null,
                leadName: $unit->lead_id !== null ? ($names[(int) $unit->lead_id] ?? null) : null,
                officerTitle: $unit->officer_title,
                charter: $unit->charter,
                teams: $teams,
            );
        })->all());
    }
}
