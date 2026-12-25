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
 * @property int $release_request_id
 * @property int $case_id
 * @property int $reviewer_id
 * @property int $reviewer_user_id
 * @property string $outcome
 * @property Carbon $decided_at
 */
#[Fillable(['organization_id', 'release_request_id', 'case_id', 'reviewer_id', 'reviewer_user_id', 'outcome', 'decided_at'])]
#[Hidden(['reviewer_user_id'])]
final class OrderDisputeReleaseDecision extends Model
{
    public $timestamps = false;

    /** @return array<string,string> */
    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        self::updating(static fn () => throw new LogicException('Dispute release review history is immutable.'));
        self::deleting(static fn () => throw new LogicException('Dispute release review history is immutable.'));
    }
}
