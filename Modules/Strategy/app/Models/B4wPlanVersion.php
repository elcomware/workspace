<?php

namespace Modules\Strategy\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $plan_id
 * @property int $annual_plan_id
 * @property int $revision
 * @property string $period_start
 * @property string $period_end
 * @property array<string, mixed> $configuration
 */
final class B4wPlanVersion extends Model
{
    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['organization_id', 'plan_id', 'annual_plan_id', 'previous_id', 'recorded_by', 'revision', 'period_start', 'period_end', 'configuration'];

    /** @return array<string,string> */
    protected function casts(): array
    {
        return ['configuration' => 'array', 'revision' => 'integer'];
    }

    protected static function booted(): void
    {
        self::updating(static fn () => throw new LogicException('Recorded B4W rules are immutable.'));
        self::deleting(static fn () => throw new LogicException('Recorded B4W rules are immutable.'));
    }
}
