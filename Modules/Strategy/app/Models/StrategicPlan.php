<?php

namespace Modules\Strategy\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property string $name
 * @property Carbon $starts
 * @property Carbon $ends
 * @property string $purpose
 * @property string|null $mission
 * @property string|null $vision
 * @property list<string>|null $values
 * @property string $status
 * @property string $approach
 * @property int $owner_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'name', 'starts', 'ends', 'purpose', 'mission', 'vision', 'values', 'status', 'owner_id', 'approach'])]
class StrategicPlan extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['starts' => 'date', 'ends' => 'date', 'values' => 'array'];
    }

    /** @return HasMany<AnnualPlan, $this> */
    public function annualPlans(): HasMany
    {
        return $this->hasMany(AnnualPlan::class, 'plan_id')->orderBy('year');
    }

    /** @return HasMany<StrategyPerspective, $this> */
    public function perspectives(): HasMany
    {
        return $this->hasMany(StrategyPerspective::class, 'plan_id')->orderBy('position')->orderBy('id');
    }

    /** @return HasMany<OfferStrategy, $this> */
    public function offerStrategies(): HasMany
    {
        return $this->hasMany(OfferStrategy::class, 'plan_id');
    }

    /** @return HasMany<StrategyReview, $this> */
    public function reviews(): HasMany
    {
        return $this->hasMany(StrategyReview::class, 'plan_id')->orderByDesc('scheduled_on');
    }
}
