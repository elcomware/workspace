<?php

namespace Modules\Performance\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * An immutable published assessment definition.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $template_id
 * @property int $version
 * @property array<string, mixed> $definition
 */
#[Fillable(['organization_id', 'template_id', 'version', 'definition', 'published_by', 'published_at'])]
final class ReviewTemplateVersion extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['definition' => 'array', 'published_at' => 'immutable_datetime', 'version' => 'integer'];
    }

    protected static function booted(): void
    {
        self::updating(static fn () => throw new LogicException('Published review template versions are immutable.'));
        self::deleting(static fn () => throw new LogicException('Published review template versions are immutable.'));
    }
}
