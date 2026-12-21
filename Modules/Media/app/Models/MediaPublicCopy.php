<?php

namespace Modules\Media\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One published file on the public disk (an original or a rendition of a version).
 *
 * @property int $id
 * @property int $organization_id
 * @property int $library_id
 * @property int $item_id
 * @property int $version_id
 * @property string $preset
 * @property string $public_path
 * @property string $media_type
 * @property int $bytes
 * @property int|null $width_px
 * @property int|null $height_px
 * @property string|null $sha256
 */
class MediaPublicCopy extends Model
{
    protected $fillable = [
        'organization_id', 'library_id', 'item_id', 'version_id', 'preset', 'public_path',
        'media_type', 'bytes', 'width_px', 'height_px', 'sha256',
    ];
}
