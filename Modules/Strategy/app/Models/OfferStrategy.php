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
 * @property int $offer_id
 * @property string $positioning
 * @property string $rationale
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'plan_id', 'offer_id', 'positioning', 'rationale'])]
class OfferStrategy extends Model
{
    /** @return BelongsTo<StrategicPlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(StrategicPlan::class, 'plan_id');
    }

    /** @return HasMany<OfferResult, $this> */
    public function results(): HasMany
    {
        return $this->hasMany(OfferResult::class, 'strategy_id')->orderByDesc('period_end');
    }
}
