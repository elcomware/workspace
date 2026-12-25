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
 * @property int $order_id
 * @property int $order_line_id
 * @property int $invoice_id
 * @property int $account_id
 * @property int $seller_id
 * @property string $currency
 * @property int $minor_units
 * @property string $order_total
 * @property string $source_binding
 * @property string $observed_billing_state
 * @property string|null $observed_verified_received
 * @property string $reason_code
 * @property int $requester_id
 * @property int $requester_user_id
 * @property int $reviewer_id
 * @property int $reviewer_user_id
 * @property int $approval_id
 * @property string $binding
 * @property Carbon $requested_at
 */
#[Fillable(['organization_id', 'request_id', 'order_id', 'order_line_id', 'invoice_id', 'account_id', 'seller_id', 'currency', 'minor_units', 'order_total', 'source_binding', 'observed_billing_state', 'observed_verified_received', 'reason_code', 'requester_id', 'requester_user_id', 'reviewer_id', 'reviewer_user_id', 'approval_id', 'binding', 'requested_at'])]
#[Hidden(['source_binding', 'binding', 'requester_user_id', 'reviewer_user_id'])]
final class OrderDisputeCase extends Model
{
    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['order_total' => 'decimal:4', 'observed_verified_received' => 'decimal:4', 'requested_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        self::updating(static fn () => throw new LogicException('Dispute case request history is immutable.'));
        self::deleting(static fn () => throw new LogicException('Dispute case request history is immutable.'));
    }
}
