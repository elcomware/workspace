<?php

namespace Modules\Sales\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A commerce-only account association; never a membership or project grant.
 *
 * @property int $id
 * @property int $organization_id
 * @property int|null $user_id
 * @property int $account_id
 * @property int $contact_id
 */
#[Fillable(['organization_id', 'user_id', 'account_id', 'contact_id'])]
final class SalesCommerceBuyer extends Model
{
    protected static function booted(): void
    {
        self::updating(function (): never {
            throw new \LogicException('Commerce buyer association cannot be reassigned.');
        });
        self::deleting(function (): never {
            throw new \LogicException('Commerce buyer history must be retained.');
        });
    }
}
