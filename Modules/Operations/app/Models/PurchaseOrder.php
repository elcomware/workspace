<?php

namespace Modules\Operations\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $vendor_id
 * @property int|null $project_id
 * @property string $reference
 * @property int|null $approval_id
 * @property string $status
 * @property string $currency
 * @property Carbon $ordered_on
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'vendor_id', 'project_id', 'reference', 'approval_id', 'status', 'currency', 'ordered_on'])]
class PurchaseOrder extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['ordered_on' => 'date'];
    }

    /** @return HasMany<PurchaseLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseLine::class, 'order_id');
    }
}
