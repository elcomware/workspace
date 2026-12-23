<?php

namespace Modules\Performance\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property string $name
 * @property int|null $annual_plan_id
 * @property int|null $year
 * @property Carbon $starts
 * @property Carbon $ends
 * @property string $workflow
 * @property string $status
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'name', 'annual_plan_id', 'year', 'starts', 'ends', 'status', 'workflow'])]
class ReviewCycle extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['starts' => 'date', 'ends' => 'date'];
    }

    /** @return HasMany<RatingBand, $this> */
    public function ratingBands(): HasMany
    {
        return $this->hasMany(RatingBand::class, 'cycle_id')->orderBy('minimum');
    }

    /** @return HasMany<Appraisal, $this> */
    public function appraisals(): HasMany
    {
        return $this->hasMany(Appraisal::class, 'cycle_id');
    }
}
