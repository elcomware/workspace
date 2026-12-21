<?php

namespace Modules\Sales\Models;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $account_id
 * @property int|null $contact_id
 * @property int|null $enquiry_id
 * @property int $stage_id
 * @property int $owner_id
 * @property string $title
 * @property string $needs
 * @property string $outputs
 * @property string $forecast
 * @property string $currency
 * @property Carbon|null $expected_close
 * @property array<string, mixed>|null $brief
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable([
    'organization_id',
    'account_id',
    'contact_id',
    'enquiry_id',
    'stage_id',
    'owner_id',
    'title',
    'needs',
    'outputs',
    'forecast',
    'currency',
    'expected_close',
    'brief',
])]
class Opportunity extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'forecast' => 'decimal:4',
            'brief' => 'array',
            'expected_close' => 'date',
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

    /** @return BelongsTo<Contact, $this> */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    /** @return BelongsTo<Enquiry, $this> */
    public function enquiry(): BelongsTo
    {
        return $this->belongsTo(Enquiry::class);
    }

    /** @return BelongsTo<PipelineStage, $this> */
    public function stage(): BelongsTo
    {
        return $this->belongsTo(PipelineStage::class, 'stage_id');
    }

    /** @return BelongsTo<Membership, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'owner_id');
    }

    /** @return HasMany<StageHistory, $this> */
    public function stageHistory(): HasMany
    {
        return $this->hasMany(StageHistory::class)->orderByDesc('entered_at')->orderByDesc('id');
    }

    /** @return HasMany<FollowUp, $this> */
    public function followUps(): HasMany
    {
        return $this->hasMany(FollowUp::class)->orderBy('due_at');
    }

    /** @return HasMany<Proposal, $this> */
    public function proposals(): HasMany
    {
        return $this->hasMany(Proposal::class)->orderByDesc('revision')->orderByDesc('id');
    }
}
