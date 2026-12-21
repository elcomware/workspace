<?php

namespace Modules\Strategy\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One observation recorded directly against a stakeholder commitment.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $interest_id
 * @property Carbon $observed_on
 * @property string $value
 * @property string $note
 * @property int $recorded_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'interest_id', 'observed_on', 'value', 'note', 'recorded_by'])]
class StakeholderReading extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['observed_on' => 'date', 'value' => 'decimal:6'];
    }

    /** @return BelongsTo<StakeholderInterest, $this> */
    public function interest(): BelongsTo
    {
        return $this->belongsTo(StakeholderInterest::class, 'interest_id');
    }
}
