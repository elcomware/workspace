<?php

namespace Modules\Media\Models;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $library_id
 * @property string $module
 * @property string $collection
 * @property int $folder_id
 * @property array<int, string> $allowed_types
 * @property int $max_bytes
 * @property int|null $max_files
 * @property bool $approval_required
 * @property string $version_policy
 */
class MediaFilingRule extends Model
{
    protected $fillable = [
        'organization_id',
        'library_id',
        'module',
        'collection',
        'folder_id',
        'allowed_types',
        'max_bytes',
        'max_files',
        'approval_required',
        'version_policy',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'allowed_types' => 'array',
            'max_bytes' => 'integer',
            'max_files' => 'integer',
            'approval_required' => 'boolean',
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
}
