<?php

namespace Modules\Media\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $library_id
 * @property int|null $item_id
 * @property int|null $member_id
 * @property int|null $portal_id
 * @property string $action
 * @property string $outcome
 * @property string $request_id
 * @property Carbon $occurred_at
 * @property array<string, mixed>|null $context
 */
class MediaEvent extends Model
{
    protected $fillable = [
        'organization_id',
        'library_id',
        'item_id',
        'member_id',
        'portal_id',
        'action',
        'outcome',
        'request_id',
        'occurred_at',
        'context',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'context' => 'array',
        ];
    }

    /** @return BelongsTo<MediaLibrary, $this> */
    public function library(): BelongsTo
    {
        return $this->belongsTo(MediaLibrary::class, 'library_id');
    }
}
