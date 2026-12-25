<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $review_id
 * @property int $reviewer_id
 * @property int $reviewer_user_id
 * @property string $outcome
 * @property Carbon $decided_at
 */
#[Fillable(['organization_id', 'review_id', 'reviewer_id', 'reviewer_user_id', 'outcome', 'decided_at'])]
#[Hidden(['reviewer_user_id'])]
final class OrderRefundReturnDecision extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        self::updating(static fn () => throw new LogicException('Verified manual return decision history is immutable.'));
        self::deleting(static fn () => throw new LogicException('Verified manual return decision history is immutable.'));
    }
}
