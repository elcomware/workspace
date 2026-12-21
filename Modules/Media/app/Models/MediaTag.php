<?php

namespace Modules\Media\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $organization_id
 * @property string $label
 */
class MediaTag extends Model
{
    protected $fillable = [
        'organization_id',
        'label',
    ];
}
