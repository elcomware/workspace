<?php

namespace Modules\Media\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $asset_id
 * @property string $engine
 * @property string $signature_version
 * @property string $result
 * @property Carbon $scanned_at
 * @property string|null $details
 */
class MediaScan extends Model
{
    protected $fillable = [
        'organization_id',
        'asset_id',
        'engine',
        'signature_version',
        'result',
        'scanned_at',
        'details',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'scanned_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Asset, $this> */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'asset_id');
    }
}
