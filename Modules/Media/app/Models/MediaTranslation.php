<?php

namespace Modules\Media\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $version_id
 * @property int $locale_id Publishing locale id (resolved through core contracts, not a relation)
 * @property string $title
 * @property string|null $alt_text
 * @property bool $decorative
 * @property string|null $caption
 * @property int|null $transcript_id
 * @property int|null $subtitles_id
 */
class MediaTranslation extends Model
{
    protected $fillable = [
        'organization_id',
        'version_id',
        'locale_id',
        'title',
        'alt_text',
        'decorative',
        'caption',
        'transcript_id',
        'subtitles_id',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'decorative' => 'boolean',
        ];
    }

    /** @return BelongsTo<MediaVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(MediaVersion::class, 'version_id');
    }
}
