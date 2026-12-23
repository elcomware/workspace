<?php

namespace Modules\Strategy\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $plan_id
 * @property int $year
 * @property int $revision
 * @property array<string,mixed> $configuration
 * @property list<int> $available_anchors
 */
final class B4wCompanyVersion extends Model
{
    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['organization_id', 'plan_id', 'year', 'revision', 'previous_id', 'recorded_by', 'configuration', 'available_anchors'];

    /** @return array<string,string> */
    protected function casts(): array
    {
        return ['year' => 'integer', 'revision' => 'integer', 'configuration' => 'array', 'available_anchors' => 'array'];
    }

    protected static function booted(): void
    {
        self::updating(static fn () => throw new LogicException('Recorded company B4W rules are immutable.'));
        self::deleting(static fn () => throw new LogicException('Recorded company B4W rules are immutable.'));
    }
}
