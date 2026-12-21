<?php

namespace Modules\Media\Models;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Modules\Media\Services\PublicCopies;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $library_id
 * @property int $folder_id
 * @property string $title
 * @property string $kind
 * @property int $owner_id
 * @property string $status
 * @property string $public_id
 * @property Carbon|null $retain_until
 * @property Carbon|null $trashed_at
 * @property int|null $trashed_by
 * @property int|null $current_version_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class MediaItem extends Model
{
    protected $fillable = [
        'organization_id',
        'library_id',
        'folder_id',
        'title',
        'kind',
        'owner_id',
        'status',
        'public_id',
        'retain_until',
        'trashed_at',
        'trashed_by',
        'current_version_id',
    ];

    protected static function booted(): void
    {
        // Trashing an item or moving it to another space always removes its public copies.
        static::saved(static function (self $item): void {
            if (($item->wasChanged('trashed_at') && $item->trashed_at !== null) || $item->wasChanged('library_id')) {
                app(PublicCopies::class)->withdraw($item);
            }
        });
        static::deleting(static function (self $item): void {
            app(PublicCopies::class)->withdraw($item);
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'retain_until' => 'date',
            'trashed_at' => 'datetime',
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

    /** @return BelongsTo<Membership, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'owner_id');
    }

    /** @return BelongsTo<MediaVersion, $this> */
    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(MediaVersion::class, 'current_version_id');
    }

    /** @return HasMany<MediaVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(MediaVersion::class, 'item_id');
    }

    /** @return HasMany<MediaHold, $this> */
    public function holds(): HasMany
    {
        return $this->hasMany(MediaHold::class, 'item_id');
    }

    /** @return BelongsToMany<MediaTag, $this> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(MediaTag::class, 'media_item_tags', 'item_id', 'tag_id');
    }
}
