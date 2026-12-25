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
 * @property string $request_id
 * @property int $reservation_id
 * @property int $bank_id
 * @property int $bank_transaction_id
 * @property int $bank_match_id
 * @property int $journal_entry_id
 * @property int $bank_line_id
 * @property int $receivable_line_id
 * @property string $currency
 * @property string $amount
 * @property string $reservation_binding
 * @property string $source_binding
 * @property string $payee
 * @property string $evidence
 * @property int $requester_id
 * @property int $requester_user_id
 * @property int $reviewer_id
 * @property int $reviewer_user_id
 * @property int $approval_id
 * @property string $binding
 * @property Carbon $requested_at
 */
#[Fillable(['organization_id', 'request_id', 'reservation_id', 'bank_id', 'bank_transaction_id', 'bank_match_id', 'journal_entry_id', 'bank_line_id', 'receivable_line_id', 'currency', 'amount', 'reservation_binding', 'source_binding', 'payee', 'evidence', 'requester_id', 'requester_user_id', 'reviewer_id', 'reviewer_user_id', 'approval_id', 'binding', 'requested_at'])]
#[Hidden(['reservation_binding', 'source_binding', 'payee', 'evidence', 'binding', 'requester_user_id', 'reviewer_user_id'])]
final class OrderRefundReturnReview extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['amount' => 'decimal:4', 'payee' => 'encrypted', 'evidence' => 'encrypted', 'requested_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        self::updating(static fn () => throw new LogicException('Verified manual return review history is immutable.'));
        self::deleting(static fn () => throw new LogicException('Verified manual return review history is immutable.'));
    }
}
