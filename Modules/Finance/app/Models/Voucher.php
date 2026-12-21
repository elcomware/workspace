<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int|null $run_id
 * @property string $reference
 * @property string $amount
 * @property string $currency
 * @property string $payee
 * @property int $approval_id
 * @property int|null $entry_id
 * @property Carbon|null $paid_on
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'run_id', 'reference', 'amount', 'currency', 'payee', 'approval_id', 'entry_id', 'paid_on'])]
class Voucher extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['amount' => 'decimal:4', 'paid_on' => 'date'];
    }
}
