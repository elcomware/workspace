<?php

namespace Modules\Strategy\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * A versioned contribution definition; submitted contents never change.
 *
 * @property int $id
 * @property int $revision
 * @property int|null $previous_id
 * @property string $status
 * @property string $target
 * @property string $baseline
 * @property string $title
 * @property string $unit
 * @property string $direction
 * @property string $method
 * @property string $measurement_kind
 * @property string $pillar
 * @property Carbon $starts
 * @property Carbon $ends
 * @property array<string,mixed>|null $source_definition
 * @property int|null $parent_definition_id
 * @property int|null $submitted_by
 * @property int $created_by
 */
#[Fillable(['organization_id', 'contribution_id', 'revision', 'previous_id', 'parent_definition_id', 'title', 'pillar', 'baseline', 'target', 'unit', 'direction', 'starts', 'ends', 'method', 'measurement_kind', 'source_definition', 'status', 'created_by', 'submitted_by', 'submitted_at', 'decided_by', 'decided_at', 'decision_reason'])]
final class ContributionDefinition extends Model
{
    protected static function booted(): void
    {
        self::updating(static function (self $definition): void {
            if (array_diff(array_keys($definition->getDirty()), ['status', 'submitted_by', 'submitted_at', 'decided_by', 'decided_at', 'decision_reason', 'updated_at']) !== []) {
                throw new LogicException('Contribution definition contents are immutable.');
            }
            $allowed = match ($definition->getOriginal('status').'>'.$definition->status) {
                'draft>submitted' => ['status', 'submitted_by', 'submitted_at', 'updated_at'],
                'submitted>returned', 'submitted>validated' => ['status', 'decided_by', 'decided_at', 'decision_reason', 'updated_at'],
                default => [],
            };
            if ($allowed === [] || array_diff(array_keys($definition->getDirty()), $allowed) !== []) {
                throw new LogicException('Invalid contribution definition transition.');
            }
        });
        self::deleting(static fn () => throw new LogicException('Contribution history is immutable.'));
    }

    protected function casts(): array
    {
        return ['revision' => 'integer', 'baseline' => 'decimal:6', 'target' => 'decimal:6', 'starts' => 'date', 'ends' => 'date', 'source_definition' => 'array', 'submitted_at' => 'datetime', 'decided_at' => 'datetime'];
    }
}
