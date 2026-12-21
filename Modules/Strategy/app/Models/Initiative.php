<?php

namespace Modules\Strategy\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int|null $plan_id
 * @property int $objective_id
 * @property int|null $project_id
 * @property string $title
 * @property string|null $description
 * @property int $owner_id
 * @property string $status
 * @property string $health
 * @property string $budget
 * @property string $spent
 * @property Carbon|null $starts_on
 * @property Carbon|null $ends_on
 * @property Carbon|null $baseline_start
 * @property Carbon|null $baseline_end
 * @property int $progress
 * @property int $value_score
 * @property int $effort_score
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable([
    'organization_id', 'plan_id', 'objective_id', 'project_id', 'title',
    'description', 'owner_id', 'status', 'health', 'budget', 'spent',
    'starts_on', 'ends_on', 'baseline_start', 'baseline_end',
    'progress', 'value_score', 'effort_score',
])]
class Initiative extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'budget' => 'decimal:2',
            'spent' => 'decimal:2',
            'starts_on' => 'date',
            'ends_on' => 'date',
            'baseline_start' => 'date',
            'baseline_end' => 'date',
            'progress' => 'integer',
            'value_score' => 'integer',
            'effort_score' => 'integer',
        ];
    }

    /** @return BelongsTo<Objective, $this> */
    public function objective(): BelongsTo
    {
        return $this->belongsTo(Objective::class);
    }
}
