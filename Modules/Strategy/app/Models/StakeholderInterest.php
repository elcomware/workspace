<?php

namespace Modules\Strategy\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $stakeholder_id
 * @property int $indicator_id
 * @property string $interest
 * @property string $weight
 * @property string|null $stake_key
 * @property string $source
 * @property string|null $measure
 * @property string|null $symbol
 * @property string $method
 * @property bool $lower_is_better
 * @property string|null $target
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'stakeholder_id', 'indicator_id', 'interest', 'weight', 'stake_key', 'source', 'measure', 'symbol', 'method', 'lower_is_better', 'target'])]
class StakeholderInterest extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['weight' => 'decimal:4', 'lower_is_better' => 'boolean', 'target' => 'decimal:6'];
    }

    /** @return BelongsTo<Stakeholder, $this> */
    public function stakeholder(): BelongsTo
    {
        return $this->belongsTo(Stakeholder::class);
    }

    /** @return BelongsTo<Indicator, $this> */
    public function indicator(): BelongsTo
    {
        return $this->belongsTo(Indicator::class);
    }
}
