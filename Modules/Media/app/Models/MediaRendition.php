<?php

namespace Modules\Media\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $version_id
 * @property int $asset_id
 * @property string $preset
 * @property string $job_status
 * @property int|null $width_px
 * @property int|null $height_px
 * @property Carbon|null $generated_at
 */
class MediaRendition extends Model
{
    protected $fillable = [
        'organization_id',
        'version_id',
        'asset_id',
        'preset',
        'job_status',
        'width_px',
        'height_px',
        'generated_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'width_px' => 'integer',
            'height_px' => 'integer',
            'generated_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<MediaVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(MediaVersion::class, 'version_id');
    }

    /** @return BelongsTo<Asset, $this> */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'asset_id');
    }
}
