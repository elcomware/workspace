<?php

namespace Modules\Media\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $library_id
 * @property int|null $parent_id
 * @property string $name
 * @property string $path
 * @property int $depth
 * @property int $position
 * @property bool $inherit_access
 * @property int $created_by
 * @property Carbon|null $trashed_at
 */
final class MediaFolder extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'depth' => 'integer',
            'position' => 'integer',
            'inherit_access' => 'boolean',
            'trashed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<MediaLibrary, $this> */
    public function library(): BelongsTo
    {
        return $this->belongsTo(MediaLibrary::class, 'library_id');
    }
}
