<?php

namespace Modules\Learning\Services;

use Modules\Learning\Models\LearningAttempt;
use Modules\Learning\Models\LearningGradeCorrection;

/** Own released submission and rubric only; never the answer key or moderation notes. */
final readonly class ReleasedAttemptReview
{
    public function __construct(private AttemptEvidence $evidence) {}

    /**
     * @param  array<string,mixed>  $definition
     * @return array<string,mixed>
     */
    public function project(LearningAttempt $attempt, array $definition, ?LearningGradeCorrection $correction): array
    {
        $locale = $attempt->locale;
        $answers = $attempt->answers ?? [];
        $marks = $correction === null ? ($attempt->marks ?? []) : $correction->marks;
        $questions = [];
        $files = null;
        foreach ($definition['sections'] as $section) {
            foreach ($section['questions'] as $question) {
                $id = $question['id'];
                $value = $answers[$id] ?? null;
                $row = ['id' => $id, 'section' => $section['titles'][$locale], 'prompt' => $question['prompts'][$locale], 'type' => $question['type'], 'answer' => null, 'answers' => [], 'file' => null, 'criteria' => []];
                if (in_array($question['type'], ['single', 'multiple'], true)) {
                    foreach ($question['choices'] as $choice) {
                        if (is_array($value) && in_array($choice['id'], $value, true)) {
                            $row['answers'][] = $choice['labels'][$locale];
                        }
                    }
                } elseif ($question['type'] === 'file') {
                    $files ??= $this->evidence->files($attempt);
                    foreach ($files as $file) {
                        if ($file['question'] === $id && $file['key'] === $value) {
                            $row['file'] = $file;
                            break;
                        }
                    }
                } else {
                    $row['answer'] = is_string($value) ? $value : null;
                }
                foreach ($question['rubric'] as $criterion) {
                    $row['criteria'][] = ['label' => $criterion['labels'][$locale], 'weight' => $criterion['weight'], 'score' => $marks[$id][$criterion['id']] ?? null];
                }
                $questions[] = $row;
            }
        }

        return ['locale' => $locale, 'startedAt' => $attempt->started_at->toIso8601String(), 'submittedAt' => $attempt->submitted_at?->toIso8601String(), 'releasedAt' => $attempt->released_at?->toIso8601String(), 'correctedAt' => $correction?->created_at->toIso8601String(), 'questions' => $questions];
    }
}
