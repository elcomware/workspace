<?php

namespace Modules\Media\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $item_id
 * @property int $tag_id
 */
class MediaItemTag extends Model
{
    protected $fillable = [
        'organization_id',
        'item_id',
        'tag_id',
    ];

    /** @return BelongsTo<MediaItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(MediaItem::class, 'item_id');
    }

    /** @return BelongsTo<MediaTag, $this> */
    public function tag(): BelongsTo
    {
        return $this->belongsTo(MediaTag::class, 'tag_id');
    }
}
