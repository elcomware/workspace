<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $bank_transaction_id
 * @property int $journal_line_id
 * @property int $matched_by
 * @property Carbon $matched_at
 */
#[Fillable(['organization_id', 'bank_transaction_id', 'journal_line_id', 'matched_by', 'matched_at'])]
final class BankTransactionMatch extends Model
{
    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['matched_at' => 'datetime'];
    }
}
