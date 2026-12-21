<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Finance\Models\Concerns\BelongsToLegalEntity;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $legal_entity_id
 * @property int $ledger_account_id
 * @property string $name
 * @property string $currency
 * @property string $masked_number
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'legal_entity_id', 'ledger_account_id', 'name', 'currency', 'masked_number'])]
class BankAccount extends Model
{
    use BelongsToLegalEntity;
}
