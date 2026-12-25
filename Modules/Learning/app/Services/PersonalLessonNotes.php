<?php

namespace Modules\Learning\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Learning\Models\LearningGrant;

/** The consumer must first authorize the exact lesson within the frozen grant. */
final class PersonalLessonNotes
{
    /** @return array{body:string,revision:int,updatedAt:string|null} */
    public function read(LearningGrant $grant, int $node): array
    {
        $row = $this->query($grant, $node)->first(['body', 'revision', 'updated_at']);

        return $row === null ? ['body' => '', 'revision' => 0, 'updatedAt' => null] : ['body' => (string) $row->body, 'revision' => (int) $row->revision, 'updatedAt' => Carbon::parse($row->updated_at)->toIso8601String()];
    }

    /** Called under the learner grant row lock. The editor uses the shared safe text markup, not raw HTML rendering.
     * @return array{body:string,revision:int,updatedAt:string}
     */
    public function save(LearningGrant $grant, int $node, string $body, int $revision): array
    {
        if (strlen($body) > 16000 || mb_strlen($body) > 12000) {
            throw ValidationException::withMessages(['body' => __('Keep your note within the allowed length.')]);
        }
        $query = $this->query($grant, $node);
        $current = (clone $query)->first(['revision']);
        if (($current === null ? 0 : (int) $current->revision) !== $revision) {
            throw ValidationException::withMessages(['revision' => __('This note has changed. Reload before saving.')]);
        }
        $next = $revision + 1;
        $now = now();
        if ($current === null) {
            DB::table('learning_lesson_notes')->insert(['organization_id' => $grant->organization_id, 'grant_id' => $grant->id, 'release_id' => $grant->release_id, 'user_id' => $grant->user_id, 'node_id' => $node, 'body' => $body, 'revision' => $next, 'created_at' => $now, 'updated_at' => $now]);
        } else {
            $query->update(['body' => $body, 'revision' => $next, 'updated_at' => $now]);
        }

        return ['body' => $body, 'revision' => $next, 'updatedAt' => $now->toIso8601String()];
    }

    private function query(LearningGrant $grant, int $node): Builder
    {
        return DB::table('learning_lesson_notes')->where('organization_id', $grant->organization_id)->where('grant_id', $grant->id)->where('release_id', $grant->release_id)->where('user_id', $grant->user_id)->where('node_id', $node);
    }
}
