<?php

namespace Modules\Strategy\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $contribution_id
 * @property int $definition_id
 * @property int|null $previous_id
 * @property int $revision
 * @property Carbon $period_start
 * @property Carbon $period_end
 * @property Carbon $observed_on
 * @property string|null $value
 * @property string|null $numerator
 * @property string|null $denominator
 * @property string $status
 * @property int $submitted_by
 */
#[Fillable(['organization_id', 'contribution_id', 'definition_id', 'previous_id', 'revision', 'period_start', 'period_end', 'observed_on', 'kind', 'value', 'numerator', 'denominator', 'note', 'status', 'submitted_by', 'submitted_at', 'decided_by', 'decided_at', 'decision_reason'])]
final class ContributionCheckin extends Model
{
    protected function casts(): array
    {
        return ['revision' => 'integer', 'period_start' => 'date', 'period_end' => 'date', 'observed_on' => 'date', 'value' => 'decimal:6', 'numerator' => 'decimal:6', 'denominator' => 'decimal:6', 'submitted_at' => 'datetime', 'decided_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        self::updating(static function (self $entry): void {
            if ($entry->getOriginal('status') !== 'submitted' || ! in_array($entry->status, ['validated', 'returned'], true) || array_diff(array_keys($entry->getDirty()), ['status', 'decided_by', 'decided_at', 'decision_reason', 'updated_at']) !== []) {
                throw new LogicException('Check-in contents and decisions are immutable.');
            }
        });
        self::deleting(static fn () => throw new LogicException('Check-in history is immutable.'));
    }
}
