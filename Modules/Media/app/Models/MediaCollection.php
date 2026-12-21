<?php

namespace Modules\Media\Models;

use App\Models\Membership;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $organization_id
 * @property string $title
 * @property int $owner_id
 * @property string|null $description
 */
class MediaCollection extends Model
{
    protected $fillable = [
        'organization_id',
        'title',
        'owner_id',
        'description',
    ];

    /** @return BelongsTo<Membership, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'owner_id');
    }

    /** @return HasMany<MediaCollectionEntry, $this> */
    public function entries(): HasMany
    {
        return $this->hasMany(MediaCollectionEntry::class, 'collection_id');
    }
}
