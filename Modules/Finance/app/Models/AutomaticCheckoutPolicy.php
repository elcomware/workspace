<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Independently reviewed automatic preparation policy, never a buyer permission or provider receipt.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $legal_entity_id
 * @property string $scope_key
 * @property int $source_order_id
 * @property string $currency
 * @property int $version
 * @property int|null $predecessor_id
 * @property int $income_policy_id
 * @property int $clearing_policy_id
 * @property int $activation_id
 * @property string $provider
 * @property string $merchant
 * @property string $mode
 * @property Carbon $effective_from
 * @property Carbon $effective_to
 * @property int $due_days
 * @property string $locale
 * @property int $author_id
 * @property int $reviewer_id
 * @property int|null $approval_id
 * @property string|null $binding
 * @property string $status
 * @property Carbon|null $decided_at
 * @property Carbon|null $revoked_at
 * @property int|null $revoked_by
 */
final class AutomaticCheckoutPolicy extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['merchant', 'binding'];

    protected function casts(): array
    {
        return ['effective_from' => 'date:Y-m-d', 'effective_to' => 'date:Y-m-d', 'decided_at' => 'datetime', 'revoked_at' => 'datetime'];
    }
}
