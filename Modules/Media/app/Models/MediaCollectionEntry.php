<?php

namespace Modules\Media\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $collection_id
 * @property int $item_id
 * @property int $position
 */
class MediaCollectionEntry extends Model
{
    protected $fillable = [
        'organization_id',
        'collection_id',
        'item_id',
        'position',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
        ];
    }

    /** @return BelongsTo<MediaCollection, $this> */
    public function collection(): BelongsTo
    {
        return $this->belongsTo(MediaCollection::class, 'collection_id');
    }

    /** @return BelongsTo<MediaItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(MediaItem::class, 'item_id');
    }
}
