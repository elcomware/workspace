<?php

namespace Modules\Learning\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $offering_id
 * @property int $release_id
 * @property string $rule
 * @property array<string,mixed>|null $requirements
 * @property Carbon|null $frozen_at
 */
final class LearningCompletionPolicy extends Model
{
    protected $fillable = ['organization_id', 'offering_id', 'release_id', 'rule', 'requirements', 'frozen_at'];

    protected function casts(): array
    {
        return ['requirements' => 'array', 'frozen_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        self::updating(function (self $row): void {
            if ($row->getOriginal('frozen_at') !== null) {
                throw new \LogicException('Published completion policies are immutable.');
            }
        });
        self::deleting(function (self $row): void {
            if ($row->frozen_at !== null) {
                throw new \LogicException('Published completion policies are retained.');
            }
        });
    }
}
