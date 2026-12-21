<?php

namespace Modules\Media\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $upload_id
 * @property int $part_number
 * @property int $byte_count
 * @property string $etag
 * @property Carbon $received_at
 */
class MediaUploadPart extends Model
{
    protected $fillable = [
        'organization_id',
        'upload_id',
        'part_number',
        'byte_count',
        'etag',
        'received_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'part_number' => 'integer',
            'byte_count' => 'integer',
            'received_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<MediaUpload, $this> */
    public function upload(): BelongsTo
    {
        return $this->belongsTo(MediaUpload::class, 'upload_id');
    }
}
