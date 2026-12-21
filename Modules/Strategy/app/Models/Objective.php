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
 * @property int $annual_plan_id
 * @property int|null $parent_id
 * @property int|null $perspective_id
 * @property string $pillar
 * @property string $title
 * @property string|null $description
 * @property int $owner_id
 * @property string $weight
 * @property Carbon $due_on
 * @property string|null $goal_key
 * @property string|null $audience
 * @property string|null $milestone
 * @property string $period
 * @property string $level
 * @property string|null $team_name
 * @property int $confidence
 * @property string $status
 * @property Carbon|null $archived_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable([
    'organization_id', 'annual_plan_id', 'parent_id', 'perspective_id',
    'pillar', 'title', 'description', 'owner_id', 'weight', 'due_on',
    'goal_key', 'audience', 'milestone', 'period', 'level', 'team_name',
    'confidence', 'status', 'archived_at',
])]
class Objective extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'weight' => 'decimal:4',
            'due_on' => 'date',
            'confidence' => 'integer',
            'archived_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<AnnualPlan, $this> */
    public function annualPlan(): BelongsTo
    {
        return $this->belongsTo(AnnualPlan::class, 'annual_plan_id');
    }

    /** @return BelongsTo<StrategyPerspective, $this> */
    public function perspective(): BelongsTo
    {
        return $this->belongsTo(StrategyPerspective::class, 'perspective_id');
    }

    /** @return HasMany<KeyResult, $this> */
    public function keyResults(): HasMany
    {
        return $this->hasMany(KeyResult::class)->orderBy('id');
    }

    /** @return HasMany<Indicator, $this> */
    public function indicators(): HasMany
    {
        return $this->hasMany(Indicator::class);
    }

    /** @return HasMany<Initiative, $this> */
    public function initiatives(): HasMany
    {
        return $this->hasMany(Initiative::class);
    }
}
