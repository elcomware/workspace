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
 * @property int $asset_id
 * @property string $kind
 * @property string $download_name
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'version_id', 'asset_id', 'kind', 'download_name'])]
class ResourceItem extends Model
{
    protected $table = 'resources';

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
