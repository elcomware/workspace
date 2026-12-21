<?php

namespace Modules\Performance\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $cycle_id
 * @property string $label
 * @property string $minimum
 * @property string $maximum
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'cycle_id', 'label', 'minimum', 'maximum'])]
class RatingBand extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['minimum' => 'decimal:6', 'maximum' => 'decimal:6'];
    }

    /** @return BelongsTo<ReviewCycle, $this> */
    public function cycle(): BelongsTo
    {
        return $this->belongsTo(ReviewCycle::class, 'cycle_id');
    }
}
