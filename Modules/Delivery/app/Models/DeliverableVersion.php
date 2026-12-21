<?php

namespace Modules\Delivery\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $deliverable_id
 * @property int $revision
 * @property int|null $file_id
 * @property string|null $url
 * @property string|null $description
 * @property string $review_status
 * @property int $published_by
 * @property Carbon|null $published_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'deliverable_id', 'revision', 'file_id', 'published_by', 'published_at', 'url', 'description', 'review_status'])]
class DeliverableVersion extends Model
{
    /** @return array<string,string> */
    protected function casts(): array
    {
        return ['published_at' => 'datetime'];
    }

    /** @return BelongsTo<Deliverable,$this> */
    public function deliverable(): BelongsTo
    {
        return $this->belongsTo(Deliverable::class);
    }

    /** @return HasMany<VersionComment,$this> */
    public function comments(): HasMany
    {
        return $this->hasMany(VersionComment::class, 'version_id')->orderBy('id');
    }
}
