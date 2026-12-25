<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Immutable authoritative full capture observation, not accounting settlement or entitlement.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $reservation_id
 * @property int $claim_id
 * @property int $preflight_id
 * @property int $session_id
 * @property int $order_id
 * @property int $order_line_id
 * @property int $invoice_id
 * @property int $seller_id
 * @property int $account_id
 * @property string $provider
 * @property string $merchant
 * @property string $mode
 * @property string $currency
 * @property int $minor_units
 * @property int $amount_minor
 * @property string $capture_source_kind
 * @property string $capture_identity_digest
 * @property Carbon $possible_capture_from
 * @property Carbon $observed_at
 * @property Carbon|null $provider_captured_at
 * @property string $timing_basis
 */
#[Fillable(['organization_id', 'reservation_id', 'claim_id', 'preflight_id', 'session_id', 'order_id', 'order_line_id', 'invoice_id', 'seller_id', 'account_id', 'provider', 'merchant', 'mode', 'currency', 'minor_units', 'amount_minor', 'capture_source_kind', 'capture_identity_digest', 'possible_capture_from', 'observed_at', 'provider_captured_at', 'timing_basis'])]
final class HostedCheckoutCaptureObservation extends Model
{
    public $timestamps = false;

    protected $hidden = ['merchant', 'capture_identity_digest'];

    protected function casts(): array
    {
        return ['minor_units' => 'integer', 'amount_minor' => 'integer', 'possible_capture_from' => 'datetime', 'observed_at' => 'datetime', 'provider_captured_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        self::updating(static fn () => throw new LogicException('Verified provider capture observation history is immutable.'));
        self::deleting(static fn () => throw new LogicException('Verified provider capture observation history is immutable.'));
    }
}
