<?php

namespace Modules\Media\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $item_id
 * @property string $reason
 * @property int $placed_by
 * @property Carbon $placed_at
 * @property int|null $released_by
 * @property Carbon|null $released_at
 */
class MediaHold extends Model
{
    protected $fillable = [
        'organization_id',
        'item_id',
        'reason',
        'placed_by',
        'placed_at',
        'released_by',
        'released_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'placed_at' => 'datetime',
            'released_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<MediaItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(MediaItem::class, 'item_id');
    }
}
