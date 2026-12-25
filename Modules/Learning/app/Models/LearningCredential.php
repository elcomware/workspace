<?php

namespace Modules\Learning\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $completion_record_id
 * @property int $issued_by
 * @property int $revision
 * @property string $reference
 * @property string $template
 * @property string $state
 * @property array<string,mixed> $snapshot
 * @property Carbon $issued_at
 * @property string|null $storage_key
 * @property string|null $checksum
 * @property int|null $bytes
 */
final class LearningCredential extends Model
{
    protected $fillable = ['organization_id', 'completion_record_id', 'issued_by', 'revision', 'reference', 'template', 'state', 'snapshot', 'issued_at', 'storage_key', 'checksum', 'bytes'];

    protected function casts(): array
    {
        return ['snapshot' => 'array', 'issued_at' => 'datetime', 'revision' => 'integer', 'bytes' => 'integer'];
    }

    protected static function booted(): void
    {
        self::updating(function (self $row): void {
            if ($row->getOriginal('state') === 'ready' || $row->isDirty(['organization_id', 'completion_record_id', 'issued_by', 'revision', 'reference', 'template', 'snapshot', 'issued_at'])) {
                throw new \LogicException('Issued credential evidence and artifacts are immutable.');
            }
        });
        self::deleting(fn () => throw new \LogicException('Credential history is retained.'));
    }
}
