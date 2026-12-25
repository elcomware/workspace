<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Internal immutable reservation, not a checkout session or payment.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $order_id
 * @property int $order_line_id
 * @property int $purchase_policy_id
 * @property string $publication_hash
 * @property string $order_reference
 * @property int $invoice_id
 * @property int $account_id
 * @property int $seller_id
 * @property string $reference
 * @property string $provider
 * @property string $merchant
 * @property string $mode
 * @property string $currency
 * @property int $minor_units
 * @property string $order_total
 * @property string $verified_received
 * @property string $amount
 * @property int $amount_minor
 * @property string $state
 * @property int|null $reserved_by
 * @property int|null $automatic_execution_id
 * @property Carbon $reserved_at
 */
#[Fillable(['organization_id', 'order_id', 'order_line_id', 'purchase_policy_id', 'publication_hash', 'order_reference', 'invoice_id', 'account_id', 'seller_id', 'reference', 'provider', 'merchant', 'mode', 'currency', 'minor_units', 'order_total', 'verified_received', 'amount', 'amount_minor', 'state', 'reserved_by', 'automatic_execution_id', 'reserved_at'])]
final class HostedCheckoutReservation extends Model
{
    public $timestamps = false;

    protected $hidden = ['reference', 'merchant'];

    protected function casts(): array
    {
        return ['order_total' => 'decimal:4', 'verified_received' => 'decimal:4', 'amount' => 'decimal:4', 'amount_minor' => 'integer', 'minor_units' => 'integer', 'reserved_at' => 'datetime'];
    }
}
