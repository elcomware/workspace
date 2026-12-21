<?php

namespace Modules\Publishing\Models;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $route_id
 * @property int $revision
 * @property string $title
 * @property string|null $description
 * @property string $status
 * @property Carbon|null $published_at
 * @property int $author_id
 * @property int|null $review_id
 * @property array<string, mixed>|null $fields
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable([
    'organization_id',
    'route_id',
    'revision',
    'title',
    'description',
    'status',
    'published_at',
    'author_id',
    'review_id',
    'fields',
])]
class PageVersion extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
            'fields' => 'array',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<PageRoute, $this> */
    public function route(): BelongsTo
    {
        return $this->belongsTo(PageRoute::class, 'route_id');
    }

    /** @return BelongsTo<Membership, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'author_id');
    }

    /** @return HasMany<ContentBlock, $this> */
    public function blocks(): HasMany
    {
        return $this->hasMany(ContentBlock::class, 'version_id')->orderBy('position');
    }

    /** @return HasMany<ResourceItem, $this> */
    public function resources(): HasMany
    {
        return $this->hasMany(ResourceItem::class, 'version_id');
    }

    /** @return HasMany<Questionnaire, $this> */
    public function questionnaires(): HasMany
    {
        return $this->hasMany(Questionnaire::class, 'version_id');
    }
}
