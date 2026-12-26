<?php

namespace Modules\Learning\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $version
 * @property string $label
 * @property string $palette
 * @property int $published_by
 * @property Carbon $published_at
 */
final class LearningCertificateDesign extends Model
{
    public $timestamps = false;

    protected $fillable = ['organization_id', 'version', 'label', 'palette', 'published_by', 'published_at'];

    protected function casts(): array
    {
        return ['published_at' => 'datetime', 'version' => 'integer'];
    }

    protected static function booted(): void
    {
        self::updating(fn () => throw new LogicException('Published certificate designs are immutable.'));
        self::deleting(fn () => throw new LogicException('Published certificate design history is retained.'));
    }
}
