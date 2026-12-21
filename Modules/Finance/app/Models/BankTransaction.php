<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $bank_id
 * @property Carbon $booked_on
 * @property string $reference
 * @property string $amount
 * @property int|null $entry_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'bank_id', 'booked_on', 'reference', 'amount', 'entry_id'])]
class BankTransaction extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['booked_on' => 'date', 'amount' => 'decimal:4'];
    }
}
