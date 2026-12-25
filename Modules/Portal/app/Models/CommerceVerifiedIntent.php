<?php

namespace Modules\Portal\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * @property int $id
 * @property int $organization_id
 * @property string $intent_id
 * @property int|null $buyer_user_id
 * @property string $email_fingerprint
 * @property Carbon $email_verified_at
 * @property string $offer_code
 * @property int $purchase_policy_id
 * @property string $publication_hash
 * @property int $seller_id
 * @property string $currency
 * @property int $minor_units
 * @property string $total
 * @property string $snapshot_digest
 * @property Carbon $accepted_at
 * @property Carbon $expires_at
 * @property int|null $consumed_order_id
 * @property Carbon|null $consumed_at
 */
#[Fillable(['organization_id', 'intent_id', 'buyer_user_id', 'email_fingerprint', 'email_verified_at', 'offer_code', 'purchase_policy_id', 'publication_hash', 'seller_id', 'currency', 'minor_units', 'total', 'snapshot_digest', 'accepted_at', 'expires_at', 'consumed_order_id', 'consumed_at'])]
#[Hidden(['email_fingerprint', 'email_verified_at', 'snapshot_digest'])]
final class CommerceVerifiedIntent extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['email_verified_at' => 'datetime', 'accepted_at' => 'datetime', 'expires_at' => 'datetime', 'consumed_at' => 'datetime', 'total' => 'decimal:4'];
    }

    protected static function booted(): void
    {
        self::updating(static function (self $intent): void {
            if (array_diff(array_keys($intent->getDirty()), ['consumed_order_id', 'consumed_at', 'updated_at']) !== [] || $intent->getOriginal('consumed_order_id') !== null || $intent->getOriginal('consumed_at') !== null || $intent->consumed_order_id === null || $intent->consumed_at === null || $intent->consumed_at->lt($intent->accepted_at) || $intent->consumed_at->gte($intent->expires_at)) {
                throw new LogicException('Verified commerce intent history is immutable except one valid consumption.');
            }
        });
        self::deleting(static fn () => throw new LogicException('Verified commerce intent history is immutable.'));
    }
}
