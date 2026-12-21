<?php

namespace Modules\Reporting\Models;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $organization_id
 * @property string $name
 * @property int $owner_id
 * @property string $source
 * @property string $chart_type
 * @property array<string, mixed> $filters
 * @property string $scope
 */
class Report extends Model
{
    protected $fillable = [
        'organization_id',
        'name',
        'owner_id',
        'source',
        'chart_type',
        'filters',
        'scope',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'filters' => 'array',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<Membership, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'owner_id');
    }

    /** @return HasMany<ReportRun, $this> */
    public function runs(): HasMany
    {
        return $this->hasMany(ReportRun::class, 'report_id');
    }
}
