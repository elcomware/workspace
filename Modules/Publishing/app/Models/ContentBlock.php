<?php

namespace Modules\Publishing\Models;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $version_id
 * @property int $position
 * @property string $kind
 * @property array<string, mixed> $settings
 * @property array<string, mixed> $body
 * @property int|null $media_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'version_id', 'position', 'kind', 'settings', 'body', 'media_id'])]
class ContentBlock extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'settings' => 'array',
            'body' => 'array',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<PageVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(PageVersion::class, 'version_id');
    }
}
