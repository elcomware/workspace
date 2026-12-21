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
 * @property int $task_id Delivery task id (looked up through App\Contracts\Delivery\PortfolioSnapshot)
 * @property string $external_id
 * @property Carbon $synced_at
 */
class ExternalTask extends Model
{
    protected $fillable = [
        'organization_id',
        'integration_id',
        'task_id',
        'external_id',
        'synced_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'synced_at' => 'datetime',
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
