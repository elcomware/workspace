<?php

namespace Modules\Media\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $organization_id
 * @property string $slot_key
 * @property int $item_id
 * @property int|null $assigned_by
 */
class MediaSlotAssignment extends Model
{
    protected $fillable = ['organization_id', 'slot_key', 'item_id', 'assigned_by'];
}
