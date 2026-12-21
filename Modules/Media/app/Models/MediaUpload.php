<?php

namespace Modules\Media\Models;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $library_id
 * @property int $folder_id
 * @property int|null $target_id
 * @property int|null $requested_by
 * @property int|null $portal_id
 * @property string|null $submission_hash
 * @property string $staging_key
 * @property string $client_name
 * @property string $declared_type
 * @property int $expected_bytes
 * @property int $received_bytes
 * @property string $status
 * @property Carbon $expires_at
 * @property Carbon|null $finished_at
 * @property int|null $result_id
 */
class MediaUpload extends Model
{
    protected $fillable = [
        'organization_id',
        'library_id',
        'folder_id',
        'target_id',
        'requested_by',
        'portal_id',
        'submission_hash',
        'staging_key',
        'client_name',
        'declared_type',
        'expected_bytes',
        'received_bytes',
        'status',
        'expires_at',
        'finished_at',
        'result_id',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'expected_bytes' => 'integer',
            'received_bytes' => 'integer',
            'expires_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<MediaLibrary, $this> */
    public function library(): BelongsTo
    {
        return $this->belongsTo(MediaLibrary::class, 'library_id');
    }

    /** @return BelongsTo<MediaFolder, $this> */
    public function folder(): BelongsTo
    {
        return $this->belongsTo(MediaFolder::class, 'folder_id');
    }

    /** @return BelongsTo<MediaItem, $this> */
    public function target(): BelongsTo
    {
        return $this->belongsTo(MediaItem::class, 'target_id');
    }

    /** @return BelongsTo<Membership, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'requested_by');
    }

    /** @return BelongsTo<Asset, $this> */
    public function result(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'result_id');
    }

    /** @return HasMany<MediaUploadPart, $this> */
    public function parts(): HasMany
    {
        return $this->hasMany(MediaUploadPart::class, 'upload_id');
    }
}
