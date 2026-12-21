<?php

namespace Modules\Integrations\Models;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $organization_id
 * @property string $provider
 * @property string $name
 * @property string $secret_reference
 * @property string $status
 * @property int $owner_id
 */
class Integration extends Model
{
    protected $fillable = [
        'organization_id',
        'provider',
        'name',
        'secret_reference',
        'status',
        'owner_id',
    ];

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

    /** @return HasMany<SyncEvent, $this> */
    public function syncEvents(): HasMany
    {
        return $this->hasMany(SyncEvent::class, 'integration_id');
    }

    /** @return HasMany<ExternalTask, $this> */
    public function externalTasks(): HasMany
    {
        return $this->hasMany(ExternalTask::class, 'integration_id');
    }
}
