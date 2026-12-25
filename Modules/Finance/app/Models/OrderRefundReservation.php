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
 * @property int $case_id
 * @property int $order_id
 * @property int $order_line_id
 * @property int $invoice_id
 * @property int $receipt_id
 * @property int $account_id
 * @property int $seller_id
 * @property string $currency
 * @property int $minor_units
 * @property string $source_amount
 * @property string $amount
 * @property string $quoted_unreserved
 * @property string $source_digest
 * @property string $case_binding
 * @property int $requester_id
 * @property int $requester_user_id
 * @property int $reviewer_id
 * @property int $reviewer_user_id
 * @property int $approval_id
 * @property string $binding
 * @property Carbon $requested_at
 */
#[Fillable(['organization_id', 'request_id', 'case_id', 'order_id', 'order_line_id', 'invoice_id', 'receipt_id', 'account_id', 'seller_id', 'currency', 'minor_units', 'source_amount', 'amount', 'quoted_unreserved', 'source_digest', 'case_binding', 'requester_id', 'requester_user_id', 'reviewer_id', 'reviewer_user_id', 'approval_id', 'binding', 'requested_at'])]
#[Hidden(['source_digest', 'case_binding', 'binding', 'requester_user_id', 'reviewer_user_id'])]
final class OrderRefundReservation extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['source_amount' => 'decimal:4', 'amount' => 'decimal:4', 'quoted_unreserved' => 'decimal:4', 'requested_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        self::updating(static fn () => throw new LogicException('Refund review reservation history is immutable.'));
        self::deleting(static fn () => throw new LogicException('Refund review reservation history is immutable.'));
    }
}
