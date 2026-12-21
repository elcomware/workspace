<?php

namespace Modules\Sales\Models;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $opportunity_id
 * @property string $reference
 * @property int $revision
 * @property string $currency
 * @property string $status
 * @property Carbon $expires_on
 * @property string $terms
 * @property string|null $title
 * @property int|null $approval_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable([
    'organization_id',
    'opportunity_id',
    'title',
    'reference',
    'revision',
    'currency',
    'status',
    'expires_on',
    'terms',
    'approval_id',
])]
class Proposal extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'revision' => 'integer',
            'expires_on' => 'date',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<Opportunity, $this> */
    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class);
    }

    /** @return HasMany<ProposalLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(ProposalLine::class)->orderBy('position');
    }

    /** @return HasOne<Contract, $this> */
    public function contract(): HasOne
    {
        return $this->hasOne(Contract::class);
    }
}
