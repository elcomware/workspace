<?php

namespace Modules\Access\Models;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int|null $actor_id
 * @property string $action
 * @property string $entity
 * @property int|null $record_id
 * @property string $request_id
 * @property Carbon $occurred_at
 * @property array<string, mixed>|null $changes
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable([
    'organization_id',
    'actor_id',
    'action',
    'entity',
    'record_id',
    'request_id',
    'occurred_at',
    'changes',
])]
class AuditEvent extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'changes' => 'array',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<Membership, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'actor_id');
    }
}
