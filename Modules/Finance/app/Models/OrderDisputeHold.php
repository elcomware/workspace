<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $case_id
 * @property Carbon $opened_at
 */
#[Fillable(['organization_id', 'case_id', 'opened_at'])]
final class OrderDisputeHold extends Model
{
    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['opened_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        self::updating(static fn () => throw new LogicException('Dispute hold history is immutable.'));
        self::deleting(static fn () => throw new LogicException('Dispute hold history is immutable.'));
    }
}
