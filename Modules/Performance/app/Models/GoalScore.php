<?php

namespace Modules\Performance\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $evaluation_id
 * @property int $goal_id
 * @property string $score
 * @property string $feedback
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'evaluation_id', 'goal_id', 'score', 'feedback'])]
class GoalScore extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['score' => 'decimal:6'];
    }

    /** @return BelongsTo<Evaluation, $this> */
    public function evaluation(): BelongsTo
    {
        return $this->belongsTo(Evaluation::class);
    }

    /** @return BelongsTo<EmployeeGoal, $this> */
    public function goal(): BelongsTo
    {
        return $this->belongsTo(EmployeeGoal::class, 'goal_id');
    }
}
