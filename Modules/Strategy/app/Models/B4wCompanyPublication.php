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
 * @property array<string,mixed> $snapshot
 */
final class B4wCompanyPublication extends Model
{
    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['organization_id', 'plan_id', 'year', 'version_id', 'revision', 'previous_id', 'published_by', 'reason', 'snapshot'];

    /** @return array<string,string> */
    protected function casts(): array
    {
        return ['year' => 'integer', 'revision' => 'integer', 'snapshot' => 'array'];
    }

    protected static function booted(): void
    {
        self::updating(static fn () => throw new LogicException('Published company B4W results are immutable.'));
        self::deleting(static fn () => throw new LogicException('Published company B4W results are immutable.'));
    }
}
