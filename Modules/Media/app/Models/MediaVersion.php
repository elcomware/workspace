<?php

namespace Modules\Media\Models;

use App\Models\Membership;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $item_id
 * @property int $asset_id
 * @property int $revision
 * @property string|null $change_note
 * @property int|null $width_px
 * @property int|null $height_px
 * @property int|null $duration_ms
 * @property int|null $pages
 * @property array<string, mixed> $metadata
 * @property int|null $created_by
 * @property Carbon|null $created_at
 */
class MediaVersion extends Model
{
    protected $fillable = [
        'organization_id',
        'item_id',
        'asset_id',
        'revision',
        'change_note',
        'width_px',
        'height_px',
        'duration_ms',
        'pages',
        'metadata',
        'created_by',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'revision' => 'integer',
            'width_px' => 'integer',
            'height_px' => 'integer',
            'duration_ms' => 'integer',
            'pages' => 'integer',
            'metadata' => 'array',
        ];
    }

    /** @return BelongsTo<MediaItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(MediaItem::class, 'item_id');
    }

    /** @return BelongsTo<Asset, $this> */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'asset_id');
    }

    /** @return BelongsTo<Membership, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'created_by');
    }

    /** @return HasMany<MediaRendition, $this> */
    public function renditions(): HasMany
    {
        return $this->hasMany(MediaRendition::class, 'version_id');
    }

    /** @return HasMany<MediaTranslation, $this> */
    public function translations(): HasMany
    {
        return $this->hasMany(MediaTranslation::class, 'version_id');
    }

    /** @return HasMany<MediaRight, $this> */
    public function rights(): HasMany
    {
        return $this->hasMany(MediaRight::class, 'version_id');
    }

    /** @return HasMany<MediaConsent, $this> */
    public function consents(): HasMany
    {
        return $this->hasMany(MediaConsent::class, 'version_id');
    }

    /** @return HasMany<MediaAttachment, $this> */
    public function attachments(): HasMany
    {
        return $this->hasMany(MediaAttachment::class, 'version_id');
    }
}
