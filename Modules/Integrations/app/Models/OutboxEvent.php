<?php

namespace Modules\Integrations\Models;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property string $topic
 * @property string $event_key
 * @property array<string, mixed> $payload
 * @property Carbon $queued_at
 * @property Carbon|null $delivered_at
 */
class OutboxEvent extends Model
{
    protected $fillable = [
        'organization_id',
        'topic',
        'event_key',
        'payload',
        'queued_at',
        'delivered_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'queued_at' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
