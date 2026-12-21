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
 * @property int $reviewer_id
 * @property string $perspective
 * @property string $weight
 * @property Carbon|null $submitted_at
 * @property int|null $recorded_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'appraisal_id', 'reviewer_id', 'perspective', 'weight', 'submitted_at', 'recorded_by'])]
class Evaluation extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['weight' => 'decimal:4', 'submitted_at' => 'datetime'];
    }

    /** @return BelongsTo<Appraisal, $this> */
    public function appraisal(): BelongsTo
    {
        return $this->belongsTo(Appraisal::class);
    }

    /** @return HasMany<GoalScore, $this> */
    public function scores(): HasMany
    {
        return $this->hasMany(GoalScore::class);
    }
}
