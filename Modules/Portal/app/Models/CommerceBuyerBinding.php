<?php

namespace Modules\Portal\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $order_id
 * @property int $claim_id
 * @property int|null $user_id
 * @property Carbon $verified_at
 * @property int|null $revoked_by
 * @property Carbon|null $revoked_at
 */
#[Fillable(['organization_id', 'order_id', 'claim_id', 'user_id', 'verified_at', 'revoked_by', 'revoked_at'])]
final class CommerceBuyerBinding extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['verified_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        self::updating(static function (self $binding): void {
            if (array_diff(array_keys($binding->getDirty()), ['revoked_at', 'revoked_by', 'updated_at']) !== [] || $binding->getOriginal('revoked_at') !== null || $binding->revoked_at === null || $binding->revoked_by === null || $binding->revoked_at->lt($binding->verified_at)) {
                throw new LogicException('Verified buyer identity is immutable; only revocation is permitted.');
            }
        });
        self::deleting(static fn () => throw new LogicException('Buyer identity history is immutable.'));
    }
}
