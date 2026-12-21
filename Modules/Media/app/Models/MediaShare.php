<?php

namespace Modules\Media\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $version_id
 * @property int|null $portal_id
 * @property int $issued_by
 * @property string $token_hash
 * @property Carbon $expires_at
 * @property int|null $download_limit
 * @property int $downloads
 * @property Carbon|null $revoked_at
 */
class MediaShare extends Model
{
    protected $fillable = [
        'organization_id',
        'version_id',
        'portal_id',
        'issued_by',
        'token_hash',
        'expires_at',
        'download_limit',
        'downloads',
        'revoked_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'download_limit' => 'integer',
            'downloads' => 'integer',
            'revoked_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<MediaVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(MediaVersion::class, 'version_id');
    }
}
