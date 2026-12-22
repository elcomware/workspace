<?php

namespace Modules\Strategy\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $objective_id
 * @property int|null $indicator_id
 * @property int|null $parent_id
 * @property string $scope
 * @property int|null $unit_id
 * @property int|null $team_id
 * @property int|null $employee_id
 * @property string $relationship
 */
#[Fillable(['organization_id', 'objective_id', 'indicator_id', 'parent_id', 'scope', 'unit_id', 'team_id', 'employee_id', 'relationship', 'assigned_by'])]
final class StrategicContribution extends Model
{
    protected static function booted(): void
    {
        self::updating(static fn () => throw new LogicException('Contribution identity is immutable.'));
        self::deleting(static fn () => throw new LogicException('Contribution identity is immutable.'));
    }

    public function subjectId(): ?int
    {
        return match ($this->scope) {
            'unit' => $this->unit_id,
            'team' => $this->team_id,
            'employee' => $this->employee_id,
            default => null,
        };
    }

    /** @return HasMany<ContributionDefinition, $this> */
    public function definitions(): HasMany
    {
        return $this->hasMany(ContributionDefinition::class, 'contribution_id');
    }
}
