<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $legal_entity_id
 * @property int $activation_id
 * @property int $version
 * @property string $currency
 * @property int $receivable_account_id
 * @property int $revenue_account_id
 * @property int|null $tax_account_id
 * @property string $scope_key
 * @property int|null $scope_source_order_id
 * @property int|null $commercial_offer_id
 * @property int|null $commercial_policy_id
 * @property string|null $commercial_publication_hash
 * @property string|null $commercial_origin
 * @property string|null $commercial_fulfilment
 * @property int $author_id
 * @property int $reviewer_id
 * @property int|null $approval_id
 * @property string|null $binding
 * @property string $status
 * @property Carbon|null $decided_at
 * @property Carbon|null $revoked_at
 */
final class OrderReceivablePolicy extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime', 'revoked_at' => 'datetime'];
    }
}
