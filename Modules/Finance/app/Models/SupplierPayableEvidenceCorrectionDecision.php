<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/** @property int $id */
final class SupplierPayableEvidenceCorrectionDecision extends Model
{
    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['organization_id', 'root_proposal_id', 'correction_id', 'reviewed_by_member_id', 'reviewed_by_user_id', 'outcome', 'reviewed_at'];

    protected static function booted(): void
    {
        self::updating(static fn () => throw new LogicException('Supplier evidence correction decisions are immutable.'));
        self::deleting(static fn () => throw new LogicException('Supplier evidence correction decisions are immutable.'));
    }
}
