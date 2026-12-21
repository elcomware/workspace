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
 * @property int $plan_id
 * @property int $year
 * @property int $unit_id
 * @property int $owner_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'plan_id', 'year', 'unit_id', 'owner_id'])]
class AnnualPlan extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['year' => 'integer'];
    }

    /** @return BelongsTo<StrategicPlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(StrategicPlan::class, 'plan_id');
    }

    /** @return HasMany<Objective, $this> */
    public function objectives(): HasMany
    {
        return $this->hasMany(Objective::class, 'annual_plan_id');
    }
}
