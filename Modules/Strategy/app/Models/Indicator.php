<?php

namespace Modules\Strategy\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $objective_id
 * @property int|null $parent_indicator_id
 * @property int|null $owner_id
 * @property string $name
 * @property string|null $definition
 * @property string $unit
 * @property string $baseline
 * @property string $target
 * @property string|null $threshold_green
 * @property string|null $threshold_amber
 * @property string|null $threshold_red
 * @property string $direction
 * @property string $cadence
 * @property string|null $formula
 * @property string $method
 * @property array<string, float|int|null>|null $quarterly_targets
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable([
    'organization_id', 'objective_id', 'parent_indicator_id', 'owner_id',
    'name', 'definition', 'unit', 'baseline', 'target',
    'threshold_green', 'threshold_amber', 'threshold_red',
    'direction', 'cadence', 'formula', 'method', 'quarterly_targets',
])]
class Indicator extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'baseline' => 'decimal:6',
            'target' => 'decimal:6',
            'threshold_green' => 'decimal:6',
            'threshold_amber' => 'decimal:6',
            'threshold_red' => 'decimal:6',
            'quarterly_targets' => 'array',
        ];
    }

    /** @return BelongsTo<Objective, $this> */
    public function objective(): BelongsTo
    {
        return $this->belongsTo(Objective::class);
    }

    /** @return HasMany<Measurement, $this> */
    public function measurements(): HasMany
    {
        return $this->hasMany(Measurement::class)->orderByDesc('period_end');
    }
}
