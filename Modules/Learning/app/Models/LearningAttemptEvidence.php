<?php

namespace Modules\Learning\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $organization_id
 * @property int $attempt_id
 * @property string $question_key
 * @property string $public_key
 * @property string $name
 * @property string $mime
 * @property int $bytes
 * @property string $checksum
 * @property string $storage_key
 */
final class LearningAttemptEvidence extends Model
{
    protected $table = 'learning_attempt_evidence';

    protected $fillable = ['organization_id', 'attempt_id', 'question_key', 'public_key', 'name', 'mime', 'bytes', 'checksum', 'storage_key'];

    protected static function booted(): void
    {
        self::updating(fn () => throw new \LogicException('Assessment evidence is immutable.'));
        self::deleting(fn () => throw new \LogicException('Assessment evidence is retained.'));
    }
}
