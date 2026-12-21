<?php

namespace Modules\Media\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $attachment_id
 * @property int $version_id
 * @property int $rendition_id
 * @property int $site_id
 * @property int $rights_id
 * @property int $approval_id
 * @property int $published_by
 * @property string $public_path
 * @property Carbon $published_at
 * @property Carbon|null $expires_at
 * @property Carbon|null $withdrawn_at
 */
class MediaPublication extends Model
{
    protected $fillable = [
        'organization_id',
        'attachment_id',
        'version_id',
        'rendition_id',
        'site_id',
        'rights_id',
        'approval_id',
        'published_by',
        'public_path',
        'published_at',
        'expires_at',
        'withdrawn_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
            'expires_at' => 'datetime',
            'withdrawn_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<MediaVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(MediaVersion::class, 'version_id');
    }

    /** @return BelongsTo<MediaRight, $this> */
    public function rights(): BelongsTo
    {
        return $this->belongsTo(MediaRight::class, 'rights_id');
    }
}
