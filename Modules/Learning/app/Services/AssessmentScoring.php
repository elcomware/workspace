<?php

namespace Modules\Learning\Services;

use Illuminate\Validation\ValidationException;

/** Immutable assessment policy and exact hierarchical scoring in basis points. */
final class AssessmentScoring
{
    private const SCALE = 10000;

    /** @param array<string,mixed> $definition
     * @param  list<string>  $locales
     * @return array<string,mixed>
     */
    public function validate(array $definition, array $locales, bool $draft = false): array
    {
        if ($draft) {
            $definition = $this->normalizeDraftText($definition);
        }
        $this->keys($definition, ['sections', 'titles', 'instructions', 'kind', 'max_attempts', 'time_limit_minutes', 'pass_threshold', 'feedback']);
        if ($locales === [] || count($locales) > 12 || ! in_array($definition['kind'], ['diagnostic', 'formative', 'summative'], true) || ! in_array($definition['feedback'], ['immediate', 'reviewed'], true)) {
            $this->invalid();
        }
        $this->integer($definition['max_attempts'], 1, 20);
        if ($definition['time_limit_minutes'] !== null) {
            $this->integer($definition['time_limit_minutes'], 1, 1440);
        }
        if ($definition['pass_threshold'] !== null) {
            $this->integer($definition['pass_threshold'], 0, self::SCALE);
        }
        if (! $draft && $definition['kind'] === 'summative' && $definition['pass_threshold'] === null) {
            $this->invalid();
        }
        $this->localized($definition['titles'], $locales, 180, ! $draft);
        $this->localized($definition['instructions'], $locales, 4000, false);
        $this->list($definition['sections'], 1, 20);
        $sectionIds = [];
        $questionIds = [];
        $sectionWeight = 0;
        $fileQuestions = 0;
        foreach ($definition['sections'] as $section) {
            $this->keys($section, ['id', 'weight', 'titles', 'questions']);
            $this->uniqueId($section['id'], $sectionIds);
            $sectionWeight += $this->integer($section['weight'], $draft ? 0 : 1, self::SCALE);
            $this->localized($section['titles'], $locales, 180, ! $draft);
            $this->list($section['questions'], 1, 100);
            $questionWeight = 0;
            foreach ($section['questions'] as $question) {
                $this->keys($question, ['id', 'type', 'weight', 'prompts', 'choices', 'correct', 'rubric']);
                $this->uniqueId($question['id'], $questionIds);
                if (count($questionIds) > 100) {
                    $this->invalid();
                }
                $questionWeight += $this->integer($question['weight'], $draft ? 0 : 1, self::SCALE);
                $this->localized($question['prompts'], $locales, 8000, ! $draft);
                if (in_array($question['type'], ['single', 'multiple'], true)) {
                    $this->list($question['choices'], 2, 20);
                    $this->list($question['correct'], $draft ? 0 : 1, 20);
                    $this->list($question['rubric'], 0, 0);
                    $choiceIds = [];
                    foreach ($question['choices'] as $choice) {
                        $this->keys($choice, ['id', 'labels']);
                        $this->uniqueId($choice['id'], $choiceIds);
                        $this->localized($choice['labels'], $locales, 1000, ! $draft);
                    }
                    if ($question['correct'] !== []) {
                        $this->choiceSet($question['correct'], $choiceIds, $question['type'] === 'single');
                    }
                } elseif (in_array($question['type'], ['short', 'rich', 'file'], true)) {
                    if ($question['type'] === 'file' && ++$fileQuestions > 10) {
                        $this->invalid();
                    }
                    $this->list($question['choices'], 0, 0);
                    $this->list($question['correct'], 0, 0);
                    $this->list($question['rubric'], 1, 10);
                    $rubricIds = [];
                    $rubricWeight = 0;
                    foreach ($question['rubric'] as $criterion) {
                        $this->keys($criterion, ['id', 'weight', 'labels']);
                        $this->uniqueId($criterion['id'], $rubricIds);
                        $rubricWeight += $this->integer($criterion['weight'], $draft ? 0 : 1, self::SCALE);
                        $this->localized($criterion['labels'], $locales, 1000, ! $draft);
                    }
                    if (! $draft && $rubricWeight !== self::SCALE) {
                        $this->invalid();
                    }
                } else {
                    $this->invalid();
                }
            }
            if (! $draft && $questionWeight !== self::SCALE) {
                $this->invalid();
            }
        }
        if ((! $draft && $sectionWeight !== self::SCALE) || strlen(json_encode($definition, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)) > 350000) {
            $this->invalid();
        }

        return $definition;
    }

    /** @param array<string,mixed> $definition
     * @param  array<string,mixed>  $answers
     * @return array<string,mixed>
     */
    public function answers(array $definition, array $answers, bool $partial = false): array
    {
        $result = [];
        foreach ($definition['sections'] as $section) {
            foreach ($section['questions'] as $q) {
                $id = $q['id'];
                if (! array_key_exists($id, $answers)) {
                    if ($partial) {
                        continue;
                    }
                    $this->invalid('answers');
                }
                $value = $answers[$id];
                if (in_array($q['type'], ['single', 'multiple'], true)) {
                    $ids = array_fill_keys(array_column($q['choices'], 'id'), true);
                    $result[$id] = $partial && $value === [] ? [] : $this->choiceSet($value, $ids, $q['type'] === 'single', 'answers');
                } elseif ($q['type'] === 'file') {
                    if (! is_string($value) || (! ($partial && $value === '') && preg_match('/^[0-9A-HJKMNP-TV-Z]{26}$/D', $value) !== 1)) {
                        $this->invalid('answers');
                    }
                    $result[$id] = $value;
                } else {
                    $this->text($value, $q['type'] === 'short' ? 2000 : 64000, ! $partial, 'answers');
                    if (! $partial && $q['type'] === 'rich' && preg_match('/[^\s\p{Z}]/u', html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8')) !== 1) {
                        $this->invalid('answers');
                    }
                    $result[$id] = $value;
                }
            }
        }
        if (count($result) !== count($answers) || strlen(json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)) > 300000) {
            $this->invalid('answers');
        }

        return $result;
    }

    /** @param array<string,mixed> $definition
     * @param  array<string,mixed>  $answers
     * @param  array<string,mixed>  $marks
     * @return array{score:int|null,passed:bool|null,pending:list<string>}
     */
    public function score(array $definition, array $answers, array $marks): array
    {
        $answers = $this->answers($definition, $answers);
        $pending = [];
        $seen = [];
        $numerator = 0;
        foreach ($definition['sections'] as $section) {
            foreach ($section['questions'] as $q) {
                $id = $q['id'];
                $achievement = 0;
                if (in_array($q['type'], ['single', 'multiple'], true)) {
                    $correct = $q['correct'];
                    sort($correct);
                    $achievement = $answers[$id] === $correct ? self::SCALE * self::SCALE : 0;
                } elseif (! array_key_exists($id, $marks)) {
                    $pending[] = $id;

                    continue;
                } else {
                    $seen[$id] = true;
                    $ids = array_column($q['rubric'], 'id');
                    $this->keys($marks[$id], $ids, 'marks');
                    foreach ($q['rubric'] as $criterion) {
                        $achievement += $criterion['weight'] * $this->integer($marks[$id][$criterion['id']], 0, self::SCALE, 'marks');
                    }
                }
                $numerator += $section['weight'] * $q['weight'] * $achievement;
            }
        }
        if (count($seen) !== count($marks)) {
            $this->invalid('marks');
        }
        if ($pending !== []) {
            return ['score' => null, 'passed' => null, 'pending' => $pending];
        }
        $score = intdiv($numerator + 500000000000, 1000000000000);

        return ['score' => $score, 'passed' => $definition['pass_threshold'] === null ? null : $score >= $definition['pass_threshold'], 'pending' => []];
    }

    /**
     * @param  array<string,bool>  $allowed
     * @return list<string>
     */
    private function choiceSet(mixed $value, array $allowed, bool $single, string $field = 'definition'): array
    {
        $this->list($value, 1, $single ? 1 : count($allowed), $field);
        $set = [];
        foreach ($value as $id) {
            if (! is_string($id) || ! isset($allowed[$id]) || isset($set[$id])) {
                $this->invalid($field);
            }
            $set[$id] = true;
        }
        $ids = array_keys($set);
        sort($ids);

        return $ids;
    }

    /**
     * Laravel converts empty form strings to null. A draft may contain
     * untranslated text, but nullable numeric policies remain null.
     *
     * @param  array<string,mixed>  $node
     * @return array<string,mixed>
     */
    private function normalizeDraftText(array $node): array
    {
        foreach ($node as $key => $value) {
            if (! is_array($value)) {
                continue;
            }
            if (in_array($key, ['titles', 'instructions', 'prompts', 'labels'], true)) {
                $node[$key] = array_map(fn ($text) => $text ?? '', $value);
            } elseif (in_array($key, ['sections', 'questions', 'choices', 'rubric'], true)) {
                $node[$key] = array_map(fn ($item) => is_array($item) ? $this->normalizeDraftText($item) : $item, $value);
            }
        }

        return $node;
    }

    /** @param list<string> $locales */
    private function localized(mixed $value, array $locales, int $max, bool $required): void
    {
        $this->keys($value, $locales);
        foreach ($locales as $locale) {
            $this->text($value[$locale], $max, $required);
        }
    }

    /** @param array<string,bool> $seen */
    private function uniqueId(mixed $id, array &$seen): void
    {
        if (! is_string($id) || preg_match('/^[a-z][a-z0-9_-]{0,47}$/D', $id) !== 1 || isset($seen[$id])) {
            $this->invalid();
        }
        $seen[$id] = true;
    }

    private function integer(mixed $value, int $min, int $max, string $field = 'definition'): int
    {
        if (! is_int($value) || $value < $min || $value > $max) {
            $this->invalid($field);
        }

        return $value;
    }

    private function text(mixed $value, int $max, bool $required, string $field = 'definition'): void
    {
        if (! is_string($value) || strlen($value) > $max || ! mb_check_encoding($value, 'UTF-8') || ($required && trim($value) === '') || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value)) {
            $this->invalid($field);
        }
    }

    private function list(mixed $value, int $min, int $max, string $field = 'definition'): void
    {
        if (! is_array($value) || ! array_is_list($value) || count($value) < $min || count($value) > $max) {
            $this->invalid($field);
        }
    }

    /** @param list<string> $keys */
    private function keys(mixed $value, array $keys, string $field = 'definition'): void
    {
        if (! is_array($value) || array_diff(array_keys($value), $keys) !== [] || array_diff($keys, array_keys($value)) !== []) {
            $this->invalid($field);
        }
    }

    private function invalid(string $field = 'definition'): never
    {
        throw ValidationException::withMessages([$field => __('Check the assessment content, weights and answers.')]);
    }
}
