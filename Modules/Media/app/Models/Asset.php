<?php

namespace Modules\Media\Models;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property string $disk
 * @property string $object_key
 * @property string $original_name
 * @property string $media_type
 * @property int $bytes
 * @property string $sha256
 * @property string $scan_status
 * @property string|null $ulid
 * @property int|null $uploaded_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable([
    'organization_id',
    'disk',
    'object_key',
    'ulid',
    'original_name',
    'media_type',
    'bytes',
    'sha256',
    'scan_status',
    'uploaded_by',
])]
class Asset extends Model
{
    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<Membership, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'uploaded_by');
    }
}
