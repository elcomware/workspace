<?php

namespace Modules\Media\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $version_id
 * @property string $subject_ref
 * @property string $purpose
 * @property int $evidence_id
 * @property Carbon $obtained_at
 * @property Carbon|null $expires_at
 * @property Carbon|null $withdrawn_at
 */
class MediaConsent extends Model
{
    protected $fillable = [
        'organization_id',
        'version_id',
        'subject_ref',
        'purpose',
        'evidence_id',
        'obtained_at',
        'expires_at',
        'withdrawn_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'obtained_at' => 'datetime',
            'expires_at' => 'datetime',
            'withdrawn_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<MediaVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(MediaVersion::class, 'version_id');
    }
}
