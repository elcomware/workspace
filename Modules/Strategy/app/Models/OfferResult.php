<?php

namespace Modules\Strategy\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $strategy_id
 * @property Carbon $period_end
 * @property string $sales
 * @property string $cost
 * @property string $currency
 * @property string $quality
 * @property string $satisfaction
 * @property string|null $note
 * @property int|null $recorded_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'strategy_id', 'period_end', 'sales', 'cost', 'currency', 'quality', 'satisfaction', 'note', 'recorded_by'])]
class OfferResult extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'period_end' => 'date',
            'sales' => 'decimal:4',
            'cost' => 'decimal:4',
            'quality' => 'decimal:4',
            'satisfaction' => 'decimal:4',
        ];
    }

    /** @return BelongsTo<OfferStrategy, $this> */
    public function strategy(): BelongsTo
    {
        return $this->belongsTo(OfferStrategy::class, 'strategy_id');
    }
}
