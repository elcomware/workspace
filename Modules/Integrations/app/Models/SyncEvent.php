<?php

namespace Modules\Integrations\Models;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $integration_id
 * @property string $external_key
 * @property string $direction
 * @property string $topic
 * @property int $attempts
 * @property string $status
 * @property Carbon|null $next_attempt_at
 * @property string|null $error_code
 */
class SyncEvent extends Model
{
    protected $fillable = [
        'organization_id',
        'integration_id',
        'external_key',
        'direction',
        'topic',
        'attempts',
        'status',
        'next_attempt_at',
        'error_code',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'next_attempt_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<Integration, $this> */
    public function integration(): BelongsTo
    {
        return $this->belongsTo(Integration::class, 'integration_id');
    }
}
