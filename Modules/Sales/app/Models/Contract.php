<?php

namespace Modules\Sales\Models;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $account_id
 * @property int|null $proposal_id
 * @property string $reference
 * @property Carbon $starts
 * @property Carbon|null $ends
 * @property Carbon|null $signed_at
 * @property int|null $agreement_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable([
    'organization_id',
    'account_id',
    'proposal_id',
    'reference',
    'starts',
    'ends',
    'signed_at',
    'agreement_id',
])]
class Contract extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'starts' => 'date',
            'ends' => 'date',
            'signed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /** @return BelongsTo<Proposal, $this> */
    public function proposal(): BelongsTo
    {
        return $this->belongsTo(Proposal::class);
    }
}
