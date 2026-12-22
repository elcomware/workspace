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
 * @property int|null $site_id
 * @property int|null $contact_id
 * @property int|null $campaign_id
 * @property string $sender
 * @property string|null $email
 * @property string|null $organisation
 * @property string|null $phone
 * @property string $channel
 * @property int|null $owner_id
 * @property string|null $next_action
 * @property Carbon|null $follow_up_on
 * @property array<string, mixed>|null $attribution
 * @property string|null $public_request_id
 * @property string|null $public_request_digest
 * @property array<string, mixed>|null $brief
 * @property string $needs
 * @property Carbon $received_at
 * @property string $status
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable([
    'organization_id',
    'site_id',
    'contact_id',
    'campaign_id',
    'sender',
    'email',
    'needs',
    'received_at',
    'status',
    'organisation',
    'phone',
    'channel',
    'owner_id',
    'next_action',
    'follow_up_on',
    'brief',
    'attribution',
    'public_request_id',
    'public_request_digest',
])]
class Enquiry extends Model
{
    protected $hidden = ['public_request_id', 'public_request_digest'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'received_at' => 'datetime',
            'follow_up_on' => 'date',
            'brief' => 'array',
            'attribution' => 'array',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<Contact, $this> */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    /** @return HasMany<Answer, $this> */
    public function answers(): HasMany
    {
        return $this->hasMany(Answer::class);
    }

    /** @return HasOne<Opportunity, $this> */
    public function opportunity(): HasOne
    {
        return $this->hasOne(Opportunity::class);
    }
}
