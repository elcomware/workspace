<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $order_id
 * @property int $invoice_id
 * @property int $bank_id
 * @property int $bank_transaction_id
 * @property int $bank_match_id
 * @property int $journal_entry_id
 * @property int $account_id
 * @property string $amount
 * @property string $currency
 * @property string $payer
 * @property string $evidence
 * @property string $source_binding
 * @property string|null $binding
 * @property int $requester_id
 * @property int $reviewer_id
 * @property int|null $approval_id
 * @property string $status
 * @property Carbon $requested_at
 * @property Carbon|null $decided_at
 */
#[Fillable(['organization_id', 'order_id', 'invoice_id', 'bank_id', 'bank_transaction_id', 'bank_match_id', 'journal_entry_id', 'account_id', 'amount', 'currency', 'payer', 'evidence', 'source_binding', 'binding', 'requester_id', 'reviewer_id', 'approval_id', 'status', 'requested_at', 'decided_at'])]
final class OrderReceiptReview extends Model
{
    public $timestamps = false;

    protected $hidden = ['payer', 'evidence', 'binding', 'source_binding'];

    protected function casts(): array
    {
        return ['payer' => 'encrypted', 'evidence' => 'encrypted', 'amount' => 'decimal:4', 'requested_at' => 'datetime', 'decided_at' => 'datetime'];
    }
}
