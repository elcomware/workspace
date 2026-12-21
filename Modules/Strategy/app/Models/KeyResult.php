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
 * @property int|null $owner_id
 * @property string $title
 * @property string $metric_type
 * @property string $unit
 * @property string $baseline
 * @property string $target
 * @property string $current_value
 * @property string $direction
 * @property string $method
 * @property int $confidence
 * @property string $weight
 * @property Carbon|null $due_on
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable([
    'organization_id', 'objective_id', 'owner_id', 'title', 'metric_type',
    'unit', 'baseline', 'target', 'current_value', 'direction', 'method',
    'confidence', 'weight', 'due_on',
])]
class KeyResult extends Model
{
    protected $table = 'key_results';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'baseline' => 'decimal:6',
            'target' => 'decimal:6',
            'current_value' => 'decimal:6',
            'confidence' => 'integer',
            'weight' => 'decimal:4',
            'due_on' => 'date',
        ];
    }

    /** @return BelongsTo<Objective, $this> */
    public function objective(): BelongsTo
    {
        return $this->belongsTo(Objective::class);
    }

    /** @return HasMany<KeyResultCheckin, $this> */
    public function checkins(): HasMany
    {
        return $this->hasMany(KeyResultCheckin::class)->orderByDesc('observed_on')->orderByDesc('id');
    }
}
