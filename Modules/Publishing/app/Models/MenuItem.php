<?php

namespace Modules\Publishing\Models;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $menu_id
 * @property int|null $parent_id
 * @property string|null $key
 * @property string $label
 * @property string|null $description
 * @property int $position
 * @property string|null $icon
 * @property int|null $route_id
 * @property string|null $external_url
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'menu_id', 'parent_id', 'key', 'label', 'description', 'position', 'icon', 'hidden', 'route_id', 'external_url'])]
class MenuItem extends Model
{
    /** @return array<string,string> */
    protected function casts(): array
    {
        return ['icon_media' => 'array'];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<Menu, $this> */
    public function menu(): BelongsTo
    {
        return $this->belongsTo(Menu::class);
    }

    /** @return BelongsTo<MenuItem, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return HasMany<MenuItem, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('position');
    }

    /** @return BelongsTo<PageRoute, $this> */
    public function route(): BelongsTo
    {
        return $this->belongsTo(PageRoute::class, 'route_id');
    }
}
