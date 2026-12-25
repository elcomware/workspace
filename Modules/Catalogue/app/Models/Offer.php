<?php

namespace Modules\Catalogue\Models;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $group_id
 * @property string $code
 * @property string $name
 * @property string $description
 * @property string $before_sale
 * @property string $after_sale
 * @property string $delivery_kind
 * @property bool $active
 * @property array<string, mixed>|null $draft_content
 * @property array<string, mixed>|null $published_content
 * @property string|null $purchase_publication_token
 * @property Carbon|null $published_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable([
    'organization_id',
    'group_id',
    'code',
    'name',
    'description',
    'before_sale',
    'after_sale',
    'delivery_kind',
    'active',
    'draft_content',
    'published_content',
    'published_at',
])]
class Offer extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'draft_content' => 'array',
            'published_content' => 'array',
            'published_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<ServiceGroup, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(ServiceGroup::class, 'group_id');
    }

    /** @return HasMany<OfferPrice, $this> */
    public function prices(): HasMany
    {
        return $this->hasMany(OfferPrice::class)->orderByDesc('effective_from');
    }

    /** @return HasMany<OfferPublication, $this> */
    public function publications(): HasMany
    {
        return $this->hasMany(OfferPublication::class)->orderByDesc('replaced_at');
    }

    /** @return HasMany<OfferOutput, $this> */
    public function outputs(): HasMany
    {
        return $this->hasMany(OfferOutput::class);
    }
}
