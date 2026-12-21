<?php

namespace Modules\Reporting\Models;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $report_id
 * @property int $requested_by
 * @property Carbon $generated_at
 * @property int|null $file_id
 * @property array<string, mixed> $parameters
 * @property string $status
 */
class ReportRun extends Model
{
    protected $fillable = [
        'organization_id',
        'report_id',
        'requested_by',
        'generated_at',
        'file_id',
        'parameters',
        'status',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'generated_at' => 'datetime',
            'parameters' => 'array',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<Report, $this> */
    public function report(): BelongsTo
    {
        return $this->belongsTo(Report::class, 'report_id');
    }

    /** @return BelongsTo<Membership, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'requested_by');
    }
}
