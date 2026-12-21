<?php

namespace Modules\Performance\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $appraisal_id
 * @property int|null $indicator_id
 * @property string $title
 * @property string|null $target
 * @property string|null $actual
 * @property string $weight
 * @property string|null $result
 * @property int $position
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'appraisal_id', 'indicator_id', 'title', 'target', 'actual', 'weight', 'result', 'position'])]
class EmployeeGoal extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['target' => 'decimal:6', 'actual' => 'decimal:6', 'weight' => 'decimal:4'];
    }

    /** @return BelongsTo<Appraisal, $this> */
    public function appraisal(): BelongsTo
    {
        return $this->belongsTo(Appraisal::class);
    }

    /** @return HasMany<GoalEvidence, $this> */
    public function evidence(): HasMany
    {
        return $this->hasMany(GoalEvidence::class, 'goal_id')->orderBy('id');
    }
}
