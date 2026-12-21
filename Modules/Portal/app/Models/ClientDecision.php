<?php

namespace Modules\Portal\Models;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $version_id
 * @property int $access_id
 * @property string $decision
 * @property string|null $comment
 * @property Carbon $decided_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable([
    'organization_id',
    'version_id',
    'access_id',
    'decision',
    'comment',
    'decided_at',
])]
class ClientDecision extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'decided_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<PortalAccess, $this> */
    public function access(): BelongsTo
    {
        return $this->belongsTo(PortalAccess::class, 'access_id');
    }
}
