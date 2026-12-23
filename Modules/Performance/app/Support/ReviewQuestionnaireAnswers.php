<?php

namespace Modules\Performance\Support;

use Illuminate\Validation\ValidationException;
use JsonException;

final class ReviewQuestionnaireAnswers
{
    public function __construct(private readonly ReviewRichText $richText) {}

    /**
     * The definition must come from a published, validated template version.
     *
     * @param  array<string, mixed>  $definition
     * @param  array<array-key, mixed>  $submitted
     * @return list<array{question_key: string, value?: mixed, not_applicable?: true, reason?: string}>
     */
    public function validate(array $definition, array $submitted): array
    {
        if (! array_is_list($submitted) || count($submitted) > 1500) {
            $this->reject('answers', 'Enter a valid list of answers.');
        }
        try {
            if (strlen(json_encode($submitted, JSON_THROW_ON_ERROR)) > 1000000) {
                $this->reject('answers', 'The questionnaire answers are too large.');
            }
        } catch (JsonException) {
            $this->reject('answers', 'Enter a valid list of answers.');
        }

        $byKey = [];
        foreach ($submitted as $index => $answer) {
            if (! is_array($answer) || ! is_string($answer['question_key'] ?? null) || isset($byKey[$answer['question_key']])) {
                $this->reject("answers.$index", 'Enter each answer once.');
            }
            $byKey[$answer['question_key']] = $answer;
        }

        $checked = [];
        foreach ($definition['sections'] as $section) {
            foreach ($section['questions'] as $question) {
                $key = $question['key'];
                $path = "answers.$key";
                if (! isset($byKey[$key])) {
                    if ($question['required']) {
                        $this->reject($path, 'Answer this required question.');
                    }

                    continue;
                }
                $answer = $byKey[$key];
                unset($byKey[$key]);

                if (($answer['not_applicable'] ?? null) === true) {
                    $reason = is_string($answer['reason'] ?? null) ? trim($answer['reason']) : '';
                    if (array_diff(array_keys($answer), ['question_key', 'not_applicable', 'reason']) !== []
                        || $question['na_policy'] === 'not_allowed' || $reason === '' || mb_strlen($reason) > 500) {
                        $this->reject($path, 'Choose an allowed answer or explain why it does not apply.');
                    }
                    $checked[] = ['question_key' => $key, 'not_applicable' => true, 'reason' => $reason];

                    continue;
                }

                if (array_diff(array_keys($answer), ['question_key', 'value']) !== [] || ! array_key_exists('value', $answer)) {
                    $this->reject($path, 'Enter a valid answer.');
                }
                $value = $answer['value'];
                $checked[] = ['question_key' => $key, 'value' => match ($question['type']) {
                    'single_choice', 'multiple_choice' => $this->choices($question, $value, $path),
                    'rating', 'numeric' => $this->decimal($question, $value, $path),
                    'short_text' => $this->shortText($value, $path),
                    'rich_text' => $this->rich($value, $path),
                    default => $this->reject($path, 'Enter a valid answer.'),
                }];
            }
        }
        if ($byKey !== []) {
            $this->reject('answers', 'Remove answers that are not in this questionnaire.');
        }

        return $checked;
    }

    /** @param array<string,mixed> $question
     * @return string|list<string>
     */
    private function choices(array $question, mixed $value, string $path): string|array
    {
        $single = $question['type'] === 'single_choice';
        $keys = $single ? [$value] : $value;
        $allowed = array_column($question['options'] ?? [], 'key');
        if (! is_array($keys) || ! array_is_list($keys) || $keys === [] || count($keys) > count($allowed)) {
            $this->reject($path, 'Choose valid options.');
        }
        $seen = [];
        foreach ($keys as $key) {
            if (! is_string($key) || ! in_array($key, $allowed, true) || isset($seen[$key])) {
                $this->reject($path, 'Choose each valid option once.');
            }
            $seen[$key] = true;
        }
        if ($single) {
            return $keys[0];
        }
        sort($keys, SORT_STRING);

        return $keys;
    }

    /** @param array<string,mixed> $question */
    private function decimal(array $question, mixed $value, string $path): string
    {
        $fraction = $question['type'] === 'rating' ? '' : '(?:\.[0-9]{1,6})?';
        if (! is_string($value) || preg_match('/^-?[0-9]{1,12}'.$fraction.'$/D', $value) !== 1) {
            $this->reject($path, 'Enter a valid number.');
        }
        $units = $this->decimalUnits($value);
        $rule = $question['numeric_rule'] ?? null;
        if ($rule !== null && ($units < $this->decimalUnits($rule['minimum']) || $units > $this->decimalUnits($rule['maximum']))) {
            $this->reject($path, 'Enter a number in the questionnaire range.');
        }
        $absolute = abs($units);
        $whole = (string) intdiv($absolute, 1000000);
        $decimal = rtrim(str_pad((string) ($absolute % 1000000), 6, '0', STR_PAD_LEFT), '0');

        return ($units < 0 ? '-' : '').$whole.($decimal === '' ? '' : '.'.$decimal);
    }

    private function decimalUnits(string $value): int
    {
        [$whole, $fraction] = array_pad(explode('.', ltrim($value, '-'), 2), 2, '');
        $units = ((int) $whole * 1000000) + (int) str_pad($fraction, 6, '0');

        return str_starts_with($value, '-') ? -$units : $units;
    }

    private function shortText(mixed $value, string $path): string
    {
        if (! is_string($value) || trim($value) === '' || mb_strlen($value) > 2000) {
            $this->reject($path, 'Enter a short answer.');
        }

        return trim($value);
    }

    /** @return array<string,mixed> */
    private function rich(mixed $value, string $path): array
    {
        if (! is_array($value)) {
            $this->reject($path, 'Enter a valid formatted answer.');
        }
        try {
            return $this->richText->validate($value);
        } catch (ValidationException) {
            $this->reject($path, 'Enter a valid formatted answer.');
        }
    }

    private function reject(string $path, string $message): never
    {
        throw ValidationException::withMessages([$path => __($message)]);
    }
}
