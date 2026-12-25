<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Immutable authority record for a receipt matched to independently recorded funds.
 *
 * @property int $id
 * @property int $organization_id
 * @property string $source_kind
 * @property int $bank_transaction_id
 * @property int $bank_match_id
 * @property int $journal_line_id
 * @property int $journal_entry_id
 * @property int $payment_id
 * @property int $invoice_id
 * @property int $verified_by
 * @property Carbon $verified_at
 */
#[Fillable(['organization_id', 'source_kind', 'bank_transaction_id', 'bank_match_id', 'journal_line_id', 'journal_entry_id', 'payment_id', 'invoice_id', 'verified_by', 'verified_at'])]
final class VerifiedReceipt extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['verified_at' => 'datetime'];
    }
}
