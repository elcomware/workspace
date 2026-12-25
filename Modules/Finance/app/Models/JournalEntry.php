<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Modules\Finance\Models\Concerns\BelongsToLegalEntity;

/**
 * @property int $id
 * @property int|null $provider_capture_posting_id
 * @property int|null $automatic_execution_id
 * @property int $organization_id
 * @property int $legal_entity_id
 * @property int $period_id
 * @property string $reference
 * @property Carbon $transaction_date
 * @property string $description
 * @property string $currency
 * @property string $status
 * @property int|null $posted_by
 * @property Carbon|null $posted_at
 * @property int|null $reversal_of_id
 * @property string|null $kind
 * @property string $journal_code
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable([
    'organization_id', 'legal_entity_id', 'journal_code', 'period_id', 'reference', 'transaction_date', 'description',
    'currency', 'status', 'posted_by', 'automatic_execution_id', 'posted_at', 'reversal_of_id', 'kind',
])]
class JournalEntry extends Model
{
    use BelongsToLegalEntity;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['transaction_date' => 'date', 'posted_at' => 'datetime'];
    }

    /** @return BelongsTo<FiscalPeriod, $this> */
    public function period(): BelongsTo
    {
        return $this->belongsTo(FiscalPeriod::class, 'period_id');
    }

    /** @return HasMany<JournalLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class, 'entry_id');
    }
}
