<?php

namespace Modules\Finance\Models;

use App\Contracts\Finance\ReceivingMethod;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $legal_entity_id
 * @property int $bank_account_id
 * @property int $ledger_account_id
 * @property int $version
 * @property ReceivingMethod $method
 * @property string $region
 * @property string $currency
 * @property string $payee
 * @property string $institution
 * @property string $destination
 * @property string|null $routing
 * @property string $masked_destination
 * @property Carbon $effective_from
 * @property Carbon|null $effective_to
 * @property int $author_id
 * @property int $reviewer_id
 * @property int|null $approval_id
 * @property string|null $binding
 * @property string $status
 * @property Carbon|null $decided_at
 * @property Carbon|null $revoked_at
 * @property int|null $revoked_by
 */
#[Fillable(['organization_id', 'legal_entity_id', 'bank_account_id', 'ledger_account_id', 'version', 'method', 'region', 'currency', 'payee', 'institution', 'destination', 'routing', 'masked_destination', 'effective_from', 'effective_to', 'author_id', 'reviewer_id', 'approval_id', 'binding', 'status', 'decided_at', 'revoked_at', 'revoked_by'])]
final class ReceivingInstructionVersion extends Model
{
    protected $hidden = ['destination', 'routing', 'binding'];

    /** @return array<string,string> */
    protected function casts(): array
    {
        return ['method' => ReceivingMethod::class, 'destination' => 'encrypted', 'routing' => 'encrypted', 'effective_from' => 'date:Y-m-d', 'effective_to' => 'date:Y-m-d', 'decided_at' => 'datetime', 'revoked_at' => 'datetime'];
    }
}
