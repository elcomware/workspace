<?php

namespace Modules\Media\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $version_id
 * @property string $mediable_type
 * @property int $mediable_id
 * @property string $collection
 * @property int $position
 * @property int|null $attached_by
 * @property string|null $label_override
 * @property array<string, mixed>|null $crop
 */
class MediaAttachment extends Model
{
    protected $fillable = [
        'organization_id',
        'version_id',
        'mediable_type',
        'mediable_id',
        'collection',
        'position',
        'attached_by',
        'label_override',
        'crop',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'crop' => 'array',
        ];
    }

    /** @return BelongsTo<MediaVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(MediaVersion::class, 'version_id');
    }

    /** @return MorphTo<Model, $this> */
    public function mediable(): MorphTo
    {
        return $this->morphTo();
    }
}
