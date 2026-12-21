<?php

namespace Modules\Documents\Models;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property string $name
 * @property int|null $logo_id
 * @property int|null $letterhead_id
 * @property string $footer
 * @property array<string, mixed> $colors
 * @property array<string, mixed> $typography
 * @property string $organisation
 * @property string $address
 * @property string $contact
 * @property string $layout
 * @property string $logo
 * @property list<string>|null $uses
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'name', 'logo_id', 'letterhead_id', 'footer', 'colors', 'typography', 'organisation', 'address', 'contact', 'layout', 'logo', 'logo_media', 'uses'])]
class BrandProfile extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'logo_media' => 'array', 'colors' => 'array',
            'typography' => 'array',
            'uses' => 'array',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return HasMany<Template, $this> */
    public function templates(): HasMany
    {
        return $this->hasMany(Template::class, 'brand_id');
    }
}
