<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Modules\Finance\Models\Concerns\BelongsToLegalEntity;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $legal_entity_id
 * @property int $account_id
 * @property int|null $project_id
 * @property string $reference
 * @property Carbon $issued_on
 * @property Carbon $due_on
 * @property string $currency
 * @property string $status
 * @property int|null $entry_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'legal_entity_id', 'account_id', 'project_id', 'reference', 'issued_on', 'due_on', 'currency', 'status', 'entry_id'])]
class Invoice extends Model
{
    use BelongsToLegalEntity;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['issued_on' => 'date', 'due_on' => 'date'];
    }

    /** @return HasMany<InvoiceLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class);
    }

    /** @return HasMany<Allocation, $this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(Allocation::class);
    }
}
