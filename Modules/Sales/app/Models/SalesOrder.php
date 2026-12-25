<?php

namespace Modules\Sales\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $account_id
 * @property int $seller_id
 * @property string $reference
 * @property string $request_id
 * @property string $request_hash
 * @property string $currency
 * @property int $minor_units
 * @property string $net
 * @property string $tax
 * @property string $total
 * @property string $status
 * @property int $revision
 * @property int $requested_by
 * @property int|null $confirmed_by
 * @property Carbon|null $confirmed_at
 * @property int|null $accepted_by
 * @property Carbon|null $accepted_at
 * @property Carbon|null $buyer_accepted_on
 * @property string|null $acceptance_reference
 * @property int|null $cancelled_by
 * @property Carbon|null $cancelled_at
 * @property string|null $cancellation_reason
 * @property Carbon $created_at
 */
#[Fillable(['organization_id', 'account_id', 'seller_id', 'reference', 'request_id', 'request_hash', 'currency', 'minor_units', 'net', 'tax', 'total', 'status', 'revision', 'requested_by', 'confirmed_by', 'confirmed_at', 'accepted_by', 'accepted_at', 'buyer_accepted_on', 'acceptance_reference', 'cancelled_by', 'cancelled_at', 'cancellation_reason'])]
final class SalesOrder extends Model
{
    protected function casts(): array
    {
        return ['net' => 'decimal:4', 'tax' => 'decimal:4', 'total' => 'decimal:4', 'confirmed_at' => 'datetime', 'accepted_at' => 'datetime', 'buyer_accepted_on' => 'date', 'cancelled_at' => 'datetime'];
    }

    /** @return BelongsTo<Account,$this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /** @return HasOne<SalesOrderLine,$this> */
    public function line(): HasOne
    {
        return $this->hasOne(SalesOrderLine::class);
    }
}
