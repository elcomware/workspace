<?php

namespace Modules\Strategy\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * @property int $definition_id
 * @property int $contribution_id
 * @property string $result_key
 */
#[Fillable(['organization_id', 'source_period_id', 'contribution_id', 'definition_id', 'result_key'])]
final class IndicatorSourceAllocation extends Model
{
    protected static function booted(): void
    {
        self::updating(static fn () => throw new LogicException('Indicator source allocations are immutable.'));
        self::deleting(static fn () => throw new LogicException('Indicator source allocations are immutable.'));
    }
}
