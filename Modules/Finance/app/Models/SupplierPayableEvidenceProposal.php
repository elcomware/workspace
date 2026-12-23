<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $legal_entity_id
 * @property int $journal_line_id
 * @property int $journal_entry_id
 * @property int $declared_account_id
 * @property int $submitted_by_user_id
 * @property string $currency
 * @property string $effective_on
 * @property string $original_amount
 * @property string $fiscal_starts_on
 * @property string $fiscal_ends_on
 */
final class SupplierPayableEvidenceProposal extends Model
{
    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['organization_id', 'legal_entity_id', 'journal_line_id', 'journal_entry_id', 'declared_account_id', 'submitted_by_member_id', 'submitted_by_user_id', 'currency', 'effective_on', 'original_amount', 'fiscal_starts_on', 'fiscal_ends_on', 'source_document_ref', 'source_locator', 'source_issued_on', 'stated_due_on', 'submitted_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['original_amount' => 'decimal:4'];
    }

    protected static function booted(): void
    {
        self::updating(static fn () => throw new LogicException('Recorded supplier evidence is immutable.'));
        self::deleting(static fn () => throw new LogicException('Recorded supplier evidence is immutable.'));
    }
}
