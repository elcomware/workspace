<?php

namespace Modules\Performance\Support;

use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use JsonException;

/** Validates the version-one definition; scores are calculated only in later review stages. */
final class ReviewTemplateDefinition
{
    private const AXES = ['performance', 'development'];

    private const FULL_WEIGHT = 1000000;

    /**
     * Drafts can have unfinished labels/totals; publishing requires completeness.
     *
     * @param  array<string, mixed>  $definition
     * @return array<string, mixed>
     */
    public function validate(array $definition, bool $publish = true): array
    {
        try {
            if (strlen(json_encode($definition, JSON_THROW_ON_ERROR)) > 500000) {
                $this->fail('definition', 'The template definition is too large.');
            }
        } catch (JsonException) {
            $this->fail('definition', 'The template definition is invalid.');
        }
        $weight = ['required', 'string', 'regex:/^(?:0|[1-9][0-9]?|100)(?:\.[0-9]{1,4})?$/D'];
        $score = ['sometimes', 'string', 'regex:/^(?:0|[1-9][0-9]?|100)(?:\.[0-9]{1,6})?$/D'];
        $key = ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/D'];
        $label = ['present', 'array:en,fr'];
        $language = ['sometimes', 'nullable', 'string', 'max:200'];

        Validator::make(['definition' => $definition], [
            'definition' => ['required', 'array:schema_version,name,reviewers,sections'],
            'definition.schema_version' => ['required', 'integer', 'in:1'],
            'definition.name' => $label,
            'definition.name.en' => $language,
            'definition.name.fr' => $language,
            'definition.reviewers' => ['present', 'array', 'list', 'max:3'],
            'definition.reviewers.*' => ['required', 'array:role,performance,development'],
            'definition.reviewers.*.role' => ['required', 'in:self,peer,manager', 'distinct'],
            'definition.reviewers.*.performance' => $weight,
            'definition.reviewers.*.development' => $weight,
            'definition.sections' => ['present', 'array', 'list', 'max:30'],
            'definition.sections.*' => ['required', 'array:key,axis,label,weight,questions'],
            'definition.sections.*.key' => [...$key, 'distinct'],
            'definition.sections.*.axis' => ['required', 'in:performance,development'],
            'definition.sections.*.label' => $label,
            'definition.sections.*.label.en' => $language,
            'definition.sections.*.label.fr' => $language,
            'definition.sections.*.weight' => $weight,
            'definition.sections.*.questions' => ['present', 'array', 'list', 'max:50'],
            'definition.sections.*.questions.*' => ['required', 'array:key,type,label,pillar,required,weight,na_policy,scoring,options,choice_sets,otherwise_score,numeric_rule,rubric'],
            'definition.sections.*.questions.*.key' => [...$key, 'distinct'],
            'definition.sections.*.questions.*.type' => ['required', 'in:single_choice,multiple_choice,rating,numeric,short_text,rich_text'],
            'definition.sections.*.questions.*.label' => $label,
            'definition.sections.*.questions.*.label.en' => $language,
            'definition.sections.*.questions.*.label.fr' => $language,
            'definition.sections.*.questions.*.pillar' => ['nullable', 'in:people,process,purpose'],
            'definition.sections.*.questions.*.required' => ['required', 'boolean'],
            'definition.sections.*.questions.*.weight' => $weight,
            'definition.sections.*.questions.*.na_policy' => ['required', 'in:not_allowed,exclude,zero'],
            'definition.sections.*.questions.*.scoring' => ['required', 'in:qualitative,choice,numeric,rubric'],
            'definition.sections.*.questions.*.options' => ['sometimes', 'array', 'list', 'max:50'],
            'definition.sections.*.questions.*.options.*' => ['required', 'array:key,label,score'],
            'definition.sections.*.questions.*.options.*.key' => $key,
            'definition.sections.*.questions.*.options.*.label' => $label,
            'definition.sections.*.questions.*.options.*.label.en' => $language,
            'definition.sections.*.questions.*.options.*.label.fr' => $language,
            'definition.sections.*.questions.*.options.*.score' => $score,
            'definition.sections.*.questions.*.choice_sets' => ['sometimes', 'array', 'list', 'max:100'],
            'definition.sections.*.questions.*.choice_sets.*' => ['required', 'array:option_keys,score'],
            'definition.sections.*.questions.*.choice_sets.*.option_keys' => ['required', 'array', 'list', 'min:1', 'max:50'],
            'definition.sections.*.questions.*.choice_sets.*.option_keys.*' => $key,
            'definition.sections.*.questions.*.choice_sets.*.score' => $score,
            'definition.sections.*.questions.*.otherwise_score' => $score,
            'definition.sections.*.questions.*.numeric_rule' => ['sometimes', 'array:minimum,maximum,direction'],
            'definition.sections.*.questions.*.numeric_rule.minimum' => ['sometimes', 'string', 'regex:/^-?[0-9]{1,12}(?:\.[0-9]{1,6})?$/D'],
            'definition.sections.*.questions.*.numeric_rule.maximum' => ['sometimes', 'string', 'regex:/^-?[0-9]{1,12}(?:\.[0-9]{1,6})?$/D'],
            'definition.sections.*.questions.*.numeric_rule.direction' => ['sometimes', 'in:higher,lower'],
            'definition.sections.*.questions.*.rubric' => ['sometimes', 'array', 'list', 'max:20'],
            'definition.sections.*.questions.*.rubric.*' => ['required', 'array:key,label,score'],
            'definition.sections.*.questions.*.rubric.*.key' => $key,
            'definition.sections.*.questions.*.rubric.*.label' => $label,
            'definition.sections.*.questions.*.rubric.*.label.en' => $language,
            'definition.sections.*.questions.*.rubric.*.label.fr' => $language,
            'definition.sections.*.questions.*.rubric.*.score' => $score,
        ])->validate();

        if ($definition['schema_version'] !== 1) {
            $this->fail('definition.schema_version', 'Unsupported template definition version.');
        }
        $this->label($definition['name'], $publish, 'definition.name');
        $sectionTotals = ['performance' => 0, 'development' => 0];
        $axisScored = ['performance' => false, 'development' => false];
        foreach ($definition['sections'] as $sectionIndex => $section) {
            $path = "definition.sections.$sectionIndex";
            $this->label($section['label'], $publish, $path.'.label');
            $sectionWeight = $this->units($section['weight'], 4, $path.'.weight');
            $questionTotal = 0;
            $scored = false;
            foreach ($section['questions'] as $questionIndex => $question) {
                $questionPath = $path.".questions.$questionIndex";
                if (! is_bool($question['required'])) {
                    $this->fail($questionPath.'.required', 'Choose whether the answer is required.');
                }
                $this->label($question['label'], $publish, $questionPath.'.label');
                $questionWeight = $this->units($question['weight'], 4, $questionPath.'.weight');
                $this->question($question, $publish, $questionPath);
                if ($question['scoring'] === 'qualitative') {
                    if ($questionWeight !== 0 || $question['na_policy'] === 'zero') {
                        $this->fail($questionPath.'.weight', 'Qualitative questions cannot contribute to a score.');
                    }
                } else {
                    if ($publish && $questionWeight === 0) {
                        $this->fail($questionPath.'.weight', 'Scored items need a positive weight.');
                    }
                    $scored = true;
                    $questionTotal += $questionWeight;
                }
            }
            if ($publish && $section['questions'] === []) {
                $this->fail($path.'.questions', 'Add at least one question to each section.');
            }
            if ($publish && $scored && ($questionTotal !== self::FULL_WEIGHT || $sectionWeight === 0)) {
                $this->fail($path.'.weight', 'Scored section and question weights must total 100%.');
            }
            if (! $scored && $sectionWeight !== 0 && $publish) {
                $this->fail($path.'.weight', 'Qualitative questions cannot contribute to a score.');
            }
            if ($scored) {
                $axisScored[$section['axis']] = true;
                $sectionTotals[$section['axis']] += $sectionWeight;
            }
        }

        if ($publish && ($definition['sections'] === [] || $definition['reviewers'] === [])) {
            $this->fail('definition', 'Add sections and reviewers before publishing.');
        }
        foreach (self::AXES as $axis) {
            $reviewerTotal = 0;
            foreach ($definition['reviewers'] as $index => $reviewer) {
                $reviewerTotal += $this->units($reviewer[$axis], 4, "definition.reviewers.$index.$axis");
            }
            $expected = $axisScored[$axis] ? self::FULL_WEIGHT : 0;
            if ($publish && ($sectionTotals[$axis] !== $expected || $reviewerTotal !== $expected)) {
                $this->fail('definition.reviewers', 'Scored section and reviewer weights must total 100% for each assessed axis.');
            }
        }

        return $definition;
    }

    /** @param array<string, mixed> $question */
    private function question(array $question, bool $publish, string $path): void
    {
        $choice = in_array($question['type'], ['single_choice', 'multiple_choice'], true);
        $number = in_array($question['type'], ['numeric', 'rating'], true);
        $mode = $question['scoring'];
        if (($mode === 'choice' && ! $choice) || ($mode === 'numeric' && ! $number)) {
            $this->fail($path.'.scoring', 'Question scoring does not match its answer type.');
        }
        if (! $choice && isset($question['options'])) {
            $this->fail($path.'.options', 'Only choice questions can have options.');
        }
        if ($choice) {
            $options = $question['options'] ?? [];
            $this->distinctLabels($options, $publish, $path.'.options');
            if ($publish && count($options) < 2) {
                $this->fail($path.'.options', 'Add at least two choices.');
            }
            foreach ($options as $index => $option) {
                if ($mode === 'choice' && $question['type'] === 'single_choice') {
                    $this->score($option, $publish, $path.".options.$index");
                } elseif (isset($option['score'])) {
                    $this->fail($path.'.options', 'Only scored single choices have individual option scores.');
                }
            }
        }
        $exactSets = $mode === 'choice' && $question['type'] === 'multiple_choice';
        if ($exactSets) {
            $sets = $question['choice_sets'] ?? [];
            if ($publish && ($sets === [] || ! isset($question['otherwise_score']))) {
                $this->fail($path.'.choice_sets', 'Define the scored choice combinations and the remaining score.');
            }
            if (isset($question['otherwise_score'])) {
                $this->units($question['otherwise_score'], 6, $path.'.otherwise_score');
            }
            $known = array_fill_keys(array_column($question['options'] ?? [], 'key'), true);
            $seen = [];
            foreach ($sets as $index => $set) {
                $keys = $set['option_keys'];
                sort($keys);
                $signature = implode(':', $keys);
                if (count($keys) !== count(array_unique($keys)) || array_diff($keys, array_keys($known)) !== [] || isset($seen[$signature])) {
                    $this->fail($path.'.choice_sets', 'Choose distinct combinations of existing options.');
                }
                $seen[$signature] = true;
                $this->score($set, $publish, $path.".choice_sets.$index");
            }
        } elseif (isset($question['choice_sets']) || isset($question['otherwise_score'])) {
            $this->fail($path.'.choice_sets', 'Only scored multiple choices have choice combinations.');
        }
        if ($mode === 'numeric') {
            $rule = $question['numeric_rule'] ?? [];
            if (isset($rule['minimum'], $rule['maximum'], $rule['direction'])) {
                if (BigDecimal::of($rule['minimum'])->compareTo(BigDecimal::of($rule['maximum'])) >= 0
                    || ($question['type'] === 'rating' && (str_contains($rule['minimum'], '.') || str_contains($rule['maximum'], '.')))) {
                    $this->fail($path.'.numeric_rule', 'Enter a valid scoring range.');
                }
            } elseif ($publish) {
                $this->fail($path.'.numeric_rule', 'Enter a valid scoring range.');
            }
        } elseif (isset($question['numeric_rule'])) {
            $this->fail($path.'.numeric_rule', 'Only numeric scoring uses a scoring range.');
        }
        if ($mode === 'rubric') {
            $rubric = $question['rubric'] ?? [];
            $this->distinctLabels($rubric, $publish, $path.'.rubric');
            if ($publish && count($rubric) < 2) {
                $this->fail($path.'.rubric', 'Add at least two rubric levels.');
            }
            $scores = [];
            foreach ($rubric as $index => $level) {
                $units = $this->score($level, $publish, $path.".rubric.$index");
                if ($units !== null) {
                    if (isset($scores[$units])) {
                        $this->fail($path.'.rubric', 'Rubric levels need distinct scores.');
                    }
                    $scores[$units] = true;
                }
            }
        } elseif (isset($question['rubric'])) {
            $this->fail($path.'.rubric', 'Only rubric scoring uses rubric levels.');
        }
    }

    /** @param array<string, mixed> $label */
    private function label(array $label, bool $publish, string $path): void
    {
        if ($publish && trim((string) ($label['en'] ?? '')) === '' && trim((string) ($label['fr'] ?? '')) === '') {
            $this->fail($path, 'Enter a label in at least one language.');
        }
    }

    /** @param list<array<string, mixed>> $items */
    private function distinctLabels(array $items, bool $publish, string $path): void
    {
        $ids = [];
        $labels = ['en' => [], 'fr' => []];
        foreach ($items as $index => $item) {
            if (isset($ids[$item['key']])) {
                $this->fail($path, 'Use distinct option or rubric keys.');
            }
            $ids[$item['key']] = true;
            $this->label($item['label'], $publish, $path.".$index.label");
            foreach (array_keys($labels) as $language) {
                $text = trim((string) ($item['label'][$language] ?? ''));
                if ($text === '') {
                    $other = $language === 'en' ? 'fr' : 'en';
                    $text = trim((string) ($item['label'][$other] ?? ''));
                }
                $normalized = mb_strtolower($text);
                if ($normalized === '') {
                    continue;
                }
                if (isset($labels[$language][$normalized])) {
                    $this->fail($path, 'Use distinct choice or rubric labels.');
                }
                $labels[$language][$normalized] = true;
            }
        }
    }

    /** @param array<string, mixed> $item */
    private function score(array $item, bool $publish, string $path): ?int
    {
        if (! isset($item['score'])) {
            if ($publish) {
                $this->fail($path.'.score', 'Enter a score from 0 to 100.');
            }

            return null;
        }

        return $this->units($item['score'], 6, $path.'.score');
    }

    private function units(string $decimal, int $scale, string $path): int
    {
        [$whole, $fraction] = array_pad(explode('.', $decimal, 2), 2, '');
        $factor = 10 ** $scale;
        $units = (int) $whole * $factor + (int) str_pad($fraction, $scale, '0');
        if ($units > 100 * $factor) {
            $this->fail($path, 'Enter a value from 0 to 100.');
        }

        return $units;
    }

    private function fail(string $path, string $message): never
    {
        throw ValidationException::withMessages([$path => __($message)]);
    }
}
