<?php

namespace Modules\Performance\Services;

use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/**
 * Pure scoring of the immutable published definition and validated reviewer evidence.
 * Rounded values are display outputs only, never inputs to any higher-level weight.
 *
 * @phpstan-type Score array{state:string, score:?string}
 * @phpstan-type Result array{state:string, value:?BigRational}
 * @phpstan-type Reviewer array{axes:array<string,Score>, sections:array<string,array{state:string,score:?string,questions:array<string,Score>}>}
 */
final class WeightedReviewScoring
{
    private const AXES = ['performance', 'development'];

    /**
     * No missing item is treated as zero or excluded. An explicit 'exclude' N/A
     * is removed from its local denominator; a wholly excluded child contributes
     * no weight to its parent. An explicit 'zero' retains its configured weight.
     *
     * @param  array<string,mixed>  $definition  The frozen ReviewTemplateVersion definition.
     * @param  array<string,list<array{question_key:string,value?:mixed,not_applicable?:true,reason?:string}>>  $answers  Validated submissions by published role.
     * @param  array<string,array<string,string>>  $rubrics  Explicit human-selected rubric keys by role and question.
     * @return array{axes:array<string,Score>,reviewers:array<string,Reviewer>,evidenceComplete:bool}
     */
    public function calculate(array $definition, array $answers, array $rubrics = []): array
    {
        $result = $this->calculateExact($definition, $answers, $rubrics);
        unset($result['exactAxes']);

        return $result;
    }

    /**
     * Internal snapshot path. The exact axes never use rounded display values.
     *
     * @param  array<string,mixed>  $definition  The frozen ReviewTemplateVersion definition.
     * @param  array<string,list<array{question_key:string,value?:mixed,not_applicable?:true,reason?:string}>>  $answers  Validated submissions by published role.
     * @param  array<string,array<string,string>>  $rubrics  Explicit human-selected rubric keys by role and question.
     * @return array{axes:array<string,Score>,reviewers:array<string,Reviewer>,evidenceComplete:bool,exactAxes:array<string,?string>}
     */
    public function calculateExact(array $definition, array $answers, array $rubrics = []): array
    {
        $roles = array_column($definition['reviewers'], null, 'role');
        if (array_diff_key($answers, $roles) !== [] || array_diff_key($rubrics, $roles) !== []) {
            throw new InvalidArgumentException('Evidence does not belong to a published reviewer role.');
        }
        $reviewers = [];
        $axisInputs = array_fill_keys(self::AXES, []);
        $evidenceComplete = true;

        foreach ($roles as $role => $rule) {
            $evidence = array_column($answers[$role] ?? [], null, 'question_key');
            $manual = $rubrics[$role] ?? [];
            $sections = [];
            $sectionInputs = array_fill_keys(self::AXES, []);
            foreach ($definition['sections'] as $section) {
                $items = [];
                $questions = [];
                foreach ($section['questions'] as $question) {
                    $key = $question['key'];
                    $result = $this->question($question, $evidence[$key] ?? null, $manual[$key] ?? null);
                    unset($evidence[$key], $manual[$key]);
                    if ($result['state'] === 'missing_required') {
                        $evidenceComplete = false;
                    }
                    $items[] = [$question['weight'], $result];
                    $questions[$key] = $this->display($result);
                }
                $result = $this->weighted($items);
                $sections[$section['key']] = $this->display($result) + ['questions' => $questions];
                $sectionInputs[$section['axis']][] = [$section['weight'], $result];
            }
            if ($evidence !== [] || $manual !== []) {
                throw new InvalidArgumentException('Evidence does not belong to a published question.');
            }
            $reviewerAxes = [];
            foreach (self::AXES as $axis) {
                $result = $this->weighted($sectionInputs[$axis]);
                $reviewerAxes[$axis] = $this->display($result);
                $axisInputs[$axis][] = [$rule[$axis], $result];
            }
            $reviewers[$role] = ['axes' => $reviewerAxes, 'sections' => $sections];
        }

        $axes = [];
        $exactAxes = [];
        foreach (self::AXES as $axis) {
            $result = $this->weighted($axisInputs[$axis]);
            $axes[$axis] = $this->display($result);
            $exactAxes[$axis] = $result['value'] === null ? null : (string) $result['value'];
            if ($result['state'] === 'incomplete') {
                $evidenceComplete = false;
            }
        }

        return compact('axes', 'reviewers', 'evidenceComplete', 'exactAxes');
    }

    /**
     * @param  array<string,mixed>  $question
     * @param  array{question_key:string,value?:mixed,not_applicable?:true,reason?:string}|null  $answer
     * @return Result
     */
    private function question(array $question, ?array $answer, ?string $rubric): array
    {
        $mode = $question['scoring'];
        if ($rubric !== null && ($mode !== 'rubric' || $answer === null || ! array_key_exists('value', $answer))) {
            throw new InvalidArgumentException('A rubric selection requires matching scored evidence.');
        }
        if ($answer === null) {
            return ['state' => $question['required'] ? 'missing_required' : 'not_answered', 'value' => null];
        }
        if (($answer['not_applicable'] ?? null) === true) {
            return match ($question['na_policy']) {
                'exclude' => ['state' => 'excluded', 'value' => null],
                'zero' => ['state' => 'scored', 'value' => BigRational::zero()],
                default => throw new InvalidArgumentException('The published question does not allow N/A.'),
            };
        }
        if ($mode === 'qualitative') {
            return ['state' => 'qualitative', 'value' => null];
        }
        if ($mode === 'rubric' && $rubric === null) {
            return ['state' => 'pending_rubric', 'value' => null];
        }
        $answerValue = $answer['value'] ?? null;
        $value = match ($mode) {
            'choice' => $this->choice($question, $answerValue),
            'numeric' => $this->numeric($question['numeric_rule'], $answerValue),
            'rubric' => $this->option($question['rubric'], $rubric),
            default => throw new InvalidArgumentException('Unknown published scoring method.'),
        };

        return ['state' => 'scored', 'value' => $value];
    }

    /** @param  list<array{string,Result}>  $items
     * @return Result
     */
    private function weighted(array $items): array
    {
        $numerator = $denominator = BigRational::zero();
        $configured = false;
        foreach ($items as [$weight, $result]) {
            $weight = BigRational::of($weight);
            if ($weight->isZero()) {
                continue;
            }
            $configured = true;
            if ($result['state'] === 'excluded') {
                continue;
            }
            if ($result['value'] === null) {
                return ['state' => 'incomplete', 'value' => null];
            }
            $numerator = $numerator->plus($result['value']->multipliedBy($weight));
            $denominator = $denominator->plus($weight);
        }
        if ($denominator->isZero()) {
            return ['state' => $configured ? 'excluded' : 'not_scored', 'value' => null];
        }

        return ['state' => 'scored', 'value' => $numerator->dividedBy($denominator)];
    }

    /** @param array<string,mixed> $question */
    private function choice(array $question, mixed $value): BigRational
    {
        if ($question['type'] === 'single_choice') {
            return $this->option($question['options'], $value);
        }
        if (! is_array($value) || ! array_is_list($value) || $value === []) {
            throw new InvalidArgumentException('Expected validated multiple-choice evidence.');
        }
        sort($value, SORT_STRING);
        foreach ($question['choice_sets'] as $set) {
            $expected = $set['option_keys'];
            sort($expected, SORT_STRING);
            if ($value === $expected) {
                return BigRational::of($set['score']);
            }
        }

        return BigRational::of($question['otherwise_score']);
    }

    /** @param list<array{key:string,score:string}> $options */
    private function option(array $options, mixed $key): BigRational
    {
        foreach ($options as $option) {
            if ($option['key'] === $key) {
                return BigRational::of($option['score']);
            }
        }
        throw new InvalidArgumentException('The choice is not a published scoring option.');
    }

    /** @param array{minimum:string, maximum:string, direction:string} $rule */
    private function numeric(array $rule, mixed $value): BigRational
    {
        if (! is_string($value)) {
            throw new InvalidArgumentException('Expected validated decimal evidence.');
        }
        $minimum = BigRational::of($rule['minimum']);
        $maximum = BigRational::of($rule['maximum']);
        $actual = BigRational::of($value);
        if ($actual->isLessThan($minimum) || $actual->isGreaterThan($maximum)) {
            throw new InvalidArgumentException('The decimal evidence is outside the published range.');
        }
        $distance = $rule['direction'] === 'higher' ? $actual->minus($minimum) : $maximum->minus($actual);

        return $distance->multipliedBy(100)->dividedBy($maximum->minus($minimum));
    }

    /** @param Result $result
     * @return Score
     */
    private function display(array $result): array
    {
        return [
            'state' => $result['state'],
            'score' => $result['value'] === null ? null : (string) $result['value']->toScale(6, RoundingMode::HalfUp),
        ];
    }
}
