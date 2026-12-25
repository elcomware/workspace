<?php

namespace Modules\Portal\Models;

use App\Contracts\Catalogue\FulfilmentKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $order_id
 * @property int $line_id
 * @property int|null $buyer_user_id
 * @property string $intent_id
 * @property int $generation
 * @property int $purchase_policy_id
 * @property string $snapshot_digest
 * @property FulfilmentKind $fulfilment
 * @property array<string,mixed> $delivery
 * @property int $invoice_id
 * @property int $seller_id
 * @property int $account_id
 * @property string $currency
 * @property int $minor_units
 * @property string $total
 * @property string $evidence_digest
 * @property int $evidence_revision
 * @property Carbon $verified_full_at
 * @property string $window_policy_version
 * @property string $window_policy_digest
 * @property string $start_basis
 * @property Carbon $starts_at
 * @property Carbon|null $expires_at
 * @property Carbon $issued_at
 */
#[Fillable(['organization_id', 'order_id', 'line_id', 'buyer_user_id', 'intent_id', 'generation', 'purchase_policy_id', 'snapshot_digest',
    'fulfilment', 'delivery', 'invoice_id', 'seller_id', 'account_id', 'currency', 'minor_units', 'total', 'evidence_digest',
    'evidence_revision', 'verified_full_at', 'window_policy_version', 'window_policy_digest', 'start_basis', 'starts_at', 'expires_at', 'issued_at'])]
#[Hidden(['intent_id', 'buyer_user_id', 'snapshot_digest', 'delivery', 'evidence_digest', 'window_policy_digest'])]
final class CommerceEntitlementGrant extends Model
{
    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected static function booted(): void
    {
        self::updating(function (): never {
            throw new LogicException('Commerce entitlement grant history is immutable.');
        });
        self::deleting(function (): never {
            throw new LogicException('Commerce entitlement grant history must be retained.');
        });
    }

    protected function casts(): array
    {
        return ['fulfilment' => FulfilmentKind::class, 'delivery' => 'array', 'total' => 'decimal:4',
            'verified_full_at' => 'datetime', 'starts_at' => 'datetime', 'expires_at' => 'datetime', 'issued_at' => 'datetime'];
    }
}
