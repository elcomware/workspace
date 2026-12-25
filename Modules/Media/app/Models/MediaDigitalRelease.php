<?php

namespace Modules\Media\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $item_id
 * @property int $version_id
 * @property int $rights_id
 * @property int $evidence_version_id
 * @property int $scan_id
 * @property string $label
 * @property string $content_fingerprint
 * @property string $rights_fingerprint
 * @property string $scan_fingerprint
 * @property int $approved_by
 * @property Carbon $approved_at
 * @property int|null $withdrawn_by
 * @property Carbon|null $withdrawn_at
 */
final class MediaDigitalRelease extends Model
{
    protected $fillable = ['organization_id', 'item_id', 'version_id', 'rights_id', 'evidence_version_id', 'scan_id', 'label', 'content_fingerprint', 'rights_fingerprint', 'scan_fingerprint', 'approved_by', 'approved_at', 'withdrawn_by', 'withdrawn_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['approved_at' => 'datetime', 'withdrawn_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        self::updating(static function (self $release): void {
            if (array_diff(array_keys($release->getDirty()), ['withdrawn_by', 'withdrawn_at', 'updated_at']) !== [] || $release->getOriginal('withdrawn_at') !== null || $release->withdrawn_at === null || $release->withdrawn_by === null || $release->withdrawn_at->lt($release->approved_at)) {
                throw new LogicException('Released file metadata is immutable; only withdrawal is permitted.');
            }
        });
        self::deleting(static fn () => throw new LogicException('Release history is immutable.'));
    }
}
