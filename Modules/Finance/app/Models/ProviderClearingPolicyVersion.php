<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $legal_entity_id
 * @property string $provider
 * @property string $merchant
 * @property string $mode
 * @property string $currency
 * @property int $version
 * @property int $clearing_account_id
 * @property int $receivable_account_id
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
#[Fillable(['organization_id', 'legal_entity_id', 'provider', 'merchant', 'mode', 'currency', 'version', 'clearing_account_id', 'receivable_account_id', 'effective_from', 'effective_to', 'author_id', 'reviewer_id', 'approval_id', 'binding', 'status', 'decided_at', 'revoked_at', 'revoked_by'])]
final class ProviderClearingPolicyVersion extends Model
{
    protected $hidden = ['binding'];

    protected function casts(): array
    {
        return ['effective_from' => 'date:Y-m-d', 'effective_to' => 'date:Y-m-d', 'decided_at' => 'datetime', 'revoked_at' => 'datetime'];
    }
}
