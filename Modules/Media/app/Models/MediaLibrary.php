<?php

namespace Modules\Media\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Media\Services\DigitalReleases\PrivateReleaseEligibility;

/**
 * @property string|null $team_icon
 * @property string|null $archived_at
 * @property int $id
 * @property int $owner_id
 * @property int $organization_id
 * @property string $code
 * @property string $title
 * @property string $classification
 * @property string|null $module
 * @property string $visibility
 * @property bool $restricted_root
 * @property int|null $default_retention_days
 * @property int|null $quota_bytes
 * @property array<int, string>|null $folder_template
 * @property string|null $scope_type
 * @property int|null $scope_id
 */
final class MediaLibrary extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'restricted_root' => 'boolean',
            'default_retention_days' => 'integer',
            'quota_bytes' => 'integer',
            'folder_template' => 'array',
            'scope_id' => 'integer',
        ];
    }

    /**
     * Only publishable, public-capable spaces may ever hold a public copy.
     * Restricted, client and project spaces never can.
     */
    public function allowsPublicCopies(): bool
    {
        return $this->code !== PrivateReleaseEligibility::SPACE
            && $this->visibility === 'public-capable'
            && $this->classification === 'publishable'
            && ! $this->restricted_root
            && $this->scope_type === null
            && $this->archived_at === null;
    }

    public function checkCapacity(int $additional): void
    {
        if (! $this->quota_bytes) {
            return;
        }
        $used = DB::table('media_items as mi')
            ->join('media_versions as mv', 'mv.id', '=', 'mi.current_version_id')
            ->join('assets as a', 'a.id', '=', 'mv.asset_id')
            ->where('mi.library_id', $this->id)->whereNull('mi.trashed_at')->sum('a.bytes');
        if ($used + $additional > $this->quota_bytes) {
            throw ValidationException::withMessages(['quota' => 'This would exceed the space quota.']);
        }
    }

    /** @return HasMany<MediaFolder, $this> */
    public function folders(): HasMany
    {
        return $this->hasMany(MediaFolder::class, 'library_id');
    }
}
