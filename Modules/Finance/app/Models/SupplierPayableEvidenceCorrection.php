<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $root_proposal_id
 * @property int $revision
 * @property string $kind
 * @property int|null $declared_account_id
 * @property int $submitted_by_user_id
 * @property int|null $last_confirmed_author_user_id
 */
final class SupplierPayableEvidenceCorrection extends Model
{
    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['organization_id', 'root_proposal_id', 'revision', 'previous_correction_id', 'kind', 'reason_code', 'declared_account_id', 'source_document_ref', 'source_locator', 'source_issued_on', 'stated_due_on', 'submitted_by_member_id', 'submitted_by_user_id', 'last_confirmed_author_user_id', 'submitted_at'];

    protected static function booted(): void
    {
        self::updating(static fn () => throw new LogicException('Supplier evidence corrections are immutable.'));
        self::deleting(static fn () => throw new LogicException('Supplier evidence corrections are immutable.'));
    }
}
