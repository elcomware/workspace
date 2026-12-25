<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $provider_capture_posting_id
 * @property int $organization_id
 * @property int|null $legal_entity_id
 * @property int $account_id
 * @property string $reference
 * @property string|null $external_reference
 * @property Carbon $paid_on
 * @property string $method
 * @property string $currency
 * @property string $amount
 * @property int|null $entry_id
 * @property int|null $recorded_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'legal_entity_id', 'account_id', 'reference', 'external_reference', 'paid_on', 'method', 'currency', 'amount', 'entry_id', 'recorded_by'])]
class Payment extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['paid_on' => 'date', 'amount' => 'decimal:4'];
    }

    /** @return HasMany<Allocation, $this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(Allocation::class);
    }
}
