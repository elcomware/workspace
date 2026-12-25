<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Durable one-time authorization to claim external session creation, not a payment or entitlement.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $reservation_id
 * @property int|null $buyer_user_id
 * @property string $buyer_origin
 * @property string $proof_kind
 * @property string $proof_reference
 * @property int $order_line_id
 * @property int $hold_revision
 * @property Carbon $claimed_at
 */
#[Fillable(['organization_id', 'reservation_id', 'buyer_user_id', 'buyer_origin', 'proof_kind', 'proof_reference', 'order_line_id', 'hold_revision', 'claimed_at'])]
final class HostedCheckoutDispatchClaim extends Model
{
    public $timestamps = false;

    protected $hidden = ['buyer_user_id', 'proof_reference'];

    protected function casts(): array
    {
        return ['claimed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        self::updating(static fn () => throw new LogicException('Checkout dispatch claim history is immutable.'));
        self::deleting(static fn () => throw new LogicException('Checkout dispatch claim history is immutable.'));
    }
}
