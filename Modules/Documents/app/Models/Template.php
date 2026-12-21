<?php

namespace Modules\Documents\Models;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int|null $brand_id
 * @property string $kind
 * @property string $name
 * @property int $revision
 * @property array<string, mixed> $layout
 * @property array<string, mixed> $body
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'brand_id', 'kind', 'name', 'revision', 'layout', 'body'])]
class Template extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'revision' => 'integer',
            'layout' => 'array',
            'body' => 'array',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<BrandProfile, $this> */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(BrandProfile::class, 'brand_id');
    }
}
