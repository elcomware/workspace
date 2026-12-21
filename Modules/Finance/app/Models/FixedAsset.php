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
 * @property int|null $purchase_line_id
 * @property string $tag
 * @property string $name
 * @property string $cost
 * @property string $currency
 * @property Carbon $acquired_on
 * @property int $useful_months
 * @property int|null $custodian_id
 * @property int|null $location_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'legal_entity_id', 'purchase_line_id', 'tag', 'name', 'cost', 'currency', 'acquired_on', 'useful_months', 'custodian_id', 'location_id'])]
class FixedAsset extends Model
{
    use BelongsToLegalEntity;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['cost' => 'decimal:4', 'acquired_on' => 'date', 'useful_months' => 'integer'];
    }
}
