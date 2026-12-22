<?php

namespace Modules\Support\Models;

use App\Models\Membership;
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
 * @property int $project_id
 * @property int|null $access_id
 * @property int|null $assigned_to
 * @property string|null $reference
 * @property string $subject
 * @property string $details
 * @property int $priority
 * @property string $status
 * @property Carbon|null $respond_by
 * @property Carbon|null $resolved_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read TicketReply|null $latestReply
 */
#[Fillable([
    'organization_id',
    'project_id',
    'access_id',
    'assigned_to',
    'reference',
    'subject',
    'details',
    'priority',
    'status',
    'respond_by',
    'resolved_at',
])]
class Ticket extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'priority' => 'integer',
            'respond_by' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<Membership, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'assigned_to');
    }

    /** @return HasMany<TicketReply, $this> */
    public function replies(): HasMany
    {
        return $this->hasMany(TicketReply::class)->orderBy('created_at')->orderBy('id');
    }

    /** @return HasOne<TicketReply, $this> */
    public function latestReply(): HasOne
    {
        return $this->hasOne(TicketReply::class)->ofMany(['created_at' => 'max', 'id' => 'max']);
    }
}
