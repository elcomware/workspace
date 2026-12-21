<?php

namespace Modules\Sales\Models;

use App\Contracts\Numbering\ReferenceNumbers;
use App\Models\Membership;
use App\Models\Organization;
use App\Support\Numbering\ClientShortCode;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * @property int $id
 * @property int $organization_id
 * @property string $name
 * @property string|null $client_number
 * @property string|null $short_code
 * @property string $kind
 * @property string $status
 * @property string|null $website
 * @property string|null $country
 * @property int|null $owner_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable([
    'organization_id',
    'name',
    'client_number',
    'short_code',
    'kind',
    'status',
    'website',
    'country',
    'owner_id',
])]
class Account extends Model
{
    protected static function booted(): void
    {
        // Every account gets its client number and short code when it is created, whatever
        // path creates it. The number is taken inside the transaction that saves the account.
        static::creating(function (Account $account): void {
            if ($account->client_number !== null && $account->short_code !== null) {
                return;
            }
            DB::transaction(function () use ($account): void {
                $organizationId = (int) $account->organization_id;
                $account->client_number ??= app(ReferenceNumbers::class)->next($organizationId, 'client', now()->toDateString());
                if ($account->short_code === null) {
                    $taken = static::query()->where('organization_id', $organizationId)->whereNotNull('short_code')->pluck('short_code')->all();
                    $account->short_code = ClientShortCode::suggest((string) $account->name, $taken);
                }
            });
        });
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<Membership, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'owner_id');
    }

    /** @return HasMany<Contact, $this> */
    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class)->orderBy('name');
    }

    /** @return HasMany<Opportunity, $this> */
    public function opportunities(): HasMany
    {
        return $this->hasMany(Opportunity::class)->orderByDesc('id');
    }

    /** @return HasMany<Contract, $this> */
    public function contracts(): HasMany
    {
        return $this->hasMany(Contract::class)->orderByDesc('starts');
    }
}
