<?php

namespace Modules\Media\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $version_id
 * @property string $rights_holder
 * @property string $license
 * @property string $permitted_use
 * @property bool $public_use
 * @property int|null $evidence_id
 * @property Carbon $starts
 * @property Carbon|null $ends
 * @property Carbon|null $revoked_at
 */
class MediaRight extends Model
{
    protected $fillable = [
        'organization_id',
        'version_id',
        'rights_holder',
        'license',
        'permitted_use',
        'public_use',
        'evidence_id',
        'starts',
        'ends',
        'revoked_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'public_use' => 'boolean',
            'starts' => 'date',
            'ends' => 'date',
            'revoked_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<MediaVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(MediaVersion::class, 'version_id');
    }
}
