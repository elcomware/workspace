<?php

namespace Modules\Learning\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $grant_id
 * @property int $release_id
 * @property int $version_id
 * @property int $user_id
 * @property int $attempt_no
 * @property string $locale
 * @property string $state
 * @property Carbon $started_at
 * @property Carbon|null $deadline_at
 * @property Carbon|null $submitted_at
 * @property array<string,mixed>|null $answers
 * @property array<string,mixed>|null $draft_answers
 * @property int $draft_revision
 * @property array<string,mixed>|null $marks
 * @property int|null $score
 * @property bool|null $passed
 * @property int|null $graded_by
 * @property string|null $feedback
 * @property Carbon|null $released_at
 */
final class LearningAttempt extends Model
{
    protected $fillable = ['organization_id', 'grant_id', 'release_id', 'version_id', 'user_id', 'attempt_no', 'locale', 'state', 'started_at', 'deadline_at', 'submitted_at', 'answers', 'draft_answers', 'draft_revision', 'marks', 'score', 'passed', 'graded_by', 'feedback', 'released_at'];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'deadline_at' => 'datetime', 'submitted_at' => 'datetime', 'released_at' => 'datetime', 'answers' => 'array', 'draft_answers' => 'array', 'draft_revision' => 'integer', 'marks' => 'array', 'score' => 'integer', 'passed' => 'boolean'];
    }
}
