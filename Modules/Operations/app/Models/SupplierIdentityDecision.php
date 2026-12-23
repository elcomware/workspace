<?php

namespace Modules\Operations\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/** @property int $id */
final class SupplierIdentityDecision extends Model
{
    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['organization_id', 'legal_entity_id', 'account_id', 'assertion_id', 'reviewed_by_member_id', 'reviewed_by_user_id', 'outcome', 'reviewed_at'];

    protected static function booted(): void
    {
        self::updating(static fn () => throw new LogicException('Supplier identity decisions are immutable.'));
        self::deleting(static fn () => throw new LogicException('Supplier identity decisions are immutable.'));
    }
}
