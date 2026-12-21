<?php

namespace Modules\Media\Models;

use App\Models\Membership;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $library_id
 * @property int|null $folder_id
 * @property int|null $item_id
 * @property int|null $member_id
 * @property int|null $role_id
 * @property int|null $team_id
 * @property int|null $unit_id
 * @property string $action
 * @property string $effect
 * @property int $granted_by
 * @property Carbon $starts_at
 * @property Carbon|null $ends_at
 * @property Carbon|null $revoked_at
 */
class MediaGrant extends Model
{
    protected $fillable = [
        'organization_id',
        'library_id',
        'folder_id',
        'item_id',
        'member_id',
        'role_id',
        'team_id',
        'unit_id',
        'action',
        'effect',
        'granted_by',
        'starts_at',
        'ends_at',
        'revoked_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<MediaLibrary, $this> */
    public function library(): BelongsTo
    {
        return $this->belongsTo(MediaLibrary::class, 'library_id');
    }

    /** @return BelongsTo<Membership, $this> */
    public function grantedBy(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'granted_by');
    }
}
