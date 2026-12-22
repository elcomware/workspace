<?php

namespace Modules\Strategy\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $indicator_id
 * @property int|null $key_result_id
 * @property Carbon $period_start
 * @property Carbon $period_end
 * @property string $source
 * @property string $reducer
 * @property string $unit
 * @property string $direction
 */
#[Fillable(['organization_id', 'indicator_id', 'key_result_id', 'period_start', 'period_end', 'source', 'reducer', 'unit', 'direction', 'configured_by', 'reason'])]
final class IndicatorSourcePeriod extends Model
{
    protected static function booted(): void
    {
        self::updating(static fn () => throw new LogicException('Indicator source periods are immutable.'));
        self::deleting(static fn () => throw new LogicException('Indicator source periods are immutable.'));
    }

    protected function casts(): array
    {
        return ['period_start' => 'date', 'period_end' => 'date'];
    }

    /** @return HasMany<IndicatorSourceAllocation, $this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(IndicatorSourceAllocation::class, 'source_period_id');
    }
}
