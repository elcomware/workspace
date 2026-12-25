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
 * @property int $reservation_id
 * @property int $receipt_id
 * @property int $order_id
 * @property int $invoice_id
 * @property int $bank_transaction_id
 * @property int $bank_match_id
 * @property int $journal_entry_id
 * @property string $currency
 * @property string $amount
 * @property string $binding
 * @property Carbon $verified_at
 */
#[Fillable(['organization_id', 'review_id', 'reservation_id', 'receipt_id', 'order_id', 'invoice_id', 'bank_transaction_id', 'bank_match_id', 'journal_entry_id', 'currency', 'amount', 'binding', 'verified_at'])]
#[Hidden(['binding'])]
final class OrderRefundAdjustment extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['amount' => 'decimal:4', 'verified_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        self::updating(static fn () => throw new LogicException('Verified manual return adjustment history is immutable.'));
        self::deleting(static fn () => throw new LogicException('Verified manual return adjustment history is immutable.'));
    }
}
