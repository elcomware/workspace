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
 * @property int $order_id
 * @property int $account_id
 * @property int $contact_id
 * @property int|null $target_user_id
 * @property string $email_fingerprint
 * @property string $token_hash
 * @property int $issued_by
 * @property Carbon $issued_at
 * @property Carbon $expires_at
 * @property Carbon|null $redeemed_at
 * @property int|null $revoked_by
 * @property Carbon|null $revoked_at
 */
#[Fillable(['organization_id', 'order_id', 'account_id', 'contact_id', 'target_user_id', 'email_fingerprint', 'token_hash', 'issued_by', 'issued_at', 'expires_at', 'redeemed_at', 'revoked_by', 'revoked_at'])]
#[Hidden(['token_hash', 'email_fingerprint'])]
final class CommerceBuyerClaim extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['issued_at' => 'datetime', 'expires_at' => 'datetime', 'redeemed_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function isPending(): bool
    {
        return $this->redeemed_at === null && $this->revoked_at === null && $this->issued_at->lte(now()) && $this->expires_at->gt(now());
    }

    protected static function booted(): void
    {
        self::updating(static function (self $claim): void {
            if (array_diff(array_keys($claim->getDirty()), ['redeemed_at', 'revoked_at', 'revoked_by', 'updated_at']) !== [] || $claim->getOriginal('redeemed_at') !== null || $claim->getOriginal('revoked_at') !== null) {
                throw new LogicException('Buyer claim history is immutable.');
            }
            $redeemed = $claim->redeemed_at !== null && $claim->redeemed_at->gte($claim->issued_at) && $claim->redeemed_at->lt($claim->expires_at) && $claim->revoked_at === null && $claim->revoked_by === null;
            $revoked = $claim->redeemed_at === null && $claim->revoked_at !== null && $claim->revoked_by !== null && $claim->revoked_at->gte($claim->issued_at);
            if (! $redeemed && ! $revoked) {
                throw new LogicException('Invalid buyer claim decision.');
            }
        });
        self::deleting(static fn () => throw new LogicException('Buyer claim history is immutable.'));
    }
}
