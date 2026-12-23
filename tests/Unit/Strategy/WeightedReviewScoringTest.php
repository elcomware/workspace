<?php

use Modules\Performance\Services\WeightedReviewScoring;

function scoreItem(string $key, string $weight, array $overrides = []): array
{
    return $overrides + ['key' => $key, 'type' => 'numeric', 'scoring' => 'numeric', 'required' => true, 'weight' => $weight, 'na_policy' => 'not_allowed', 'numeric_rule' => ['minimum' => '0', 'maximum' => '3', 'direction' => 'higher']];
}

function scoreDefinition(): array
{
    return [
        'reviewers' => [
            ['role' => 'self', 'performance' => '25', 'development' => '0'],
            ['role' => 'manager', 'performance' => '75', 'development' => '100'],
        ],
        'sections' => [
            ['key' => 'results', 'axis' => 'performance', 'weight' => '40', 'questions' => [
                scoreItem('result_a', '25'),
                scoreItem('result_b', '75', ['na_policy' => 'exclude']),
            ]],
            ['key' => 'practice', 'axis' => 'performance', 'weight' => '60', 'questions' => [scoreItem('practice', '100', ['na_policy' => 'zero'])]],
            ['key' => 'growth', 'axis' => 'development', 'weight' => '100', 'questions' => [
                scoreItem('rubric', '100', ['type' => 'rich_text', 'scoring' => 'rubric', 'rubric' => [['key' => 'initial', 'score' => '0'], ['key' => 'strong', 'score' => '88.123456']]]),
                scoreItem('reflection', '0', ['type' => 'short_text', 'scoring' => 'qualitative']),
            ]],
        ],
    ];
}

function scoreAnswers(): array
{
    $answer = static fn (string $key, string $value): array => ['question_key' => $key, 'value' => $value];
    $evidence = ['question_key' => 'rubric', 'value' => ['type' => 'doc', 'content' => []]];
    $na = static fn (string $key): array => ['question_key' => $key, 'not_applicable' => true, 'reason' => 'Not in scope'];

    return [
        'self' => [$answer('result_a', '1'), $na('result_b'), $answer('practice', '3'), $evidence, $answer('reflection', 'Evidence')],
        'manager' => [$answer('result_a', '3'), $answer('result_b', '2'), $na('practice'), $evidence, $answer('reflection', 'More evidence')],
    ];
}

it('calculates nested rational scores and independent axes from frozen rules without scoring comments', function (): void {
    $calculator = new WeightedReviewScoring;
    $old = scoreDefinition();
    $answers = scoreAnswers();
    $result = $calculator->calculate($old, $answers, ['manager' => ['rubric' => 'strong']]);
    expect($result['axes']['performance'])->toBe(['state' => 'scored', 'score' => '40.833333'])
        ->and($result['axes']['development'])->toBe(['state' => 'scored', 'score' => '88.123456'])
        ->and($result['reviewers']['self']['sections']['results']['questions']['result_b']['state'])->toBe('excluded')
        ->and($result['reviewers']['manager']['sections']['practice']['score'])->toBe('0.000000')
        ->and($result['reviewers']['manager']['sections']['growth']['questions']['reflection'])->toBe(['state' => 'qualitative', 'score' => null])
        ->and($result['evidenceComplete'])->toBeTrue();
    $new = $old;
    $new['sections'][2]['questions'][0]['rubric'][1]['score'] = '100';
    expect($calculator->calculate($new, $answers, ['manager' => ['rubric' => 'strong']])['axes']['development']['score'])->toBe('100.000000')
        ->and($calculator->calculate($old, $answers, ['manager' => ['rubric' => 'strong']]))->toBe($result);
});

it('keeps missing optional scored answers, pending rubrics and missing required qualitative evidence unknown', function (): void {
    $calculator = new WeightedReviewScoring;
    $definition = scoreDefinition();
    $definition['sections'][0]['questions'][1]['required'] = false;
    $answers = scoreAnswers();
    unset($answers['manager'][1], $answers['manager'][4]);
    $answers['manager'] = array_values($answers['manager']);
    $result = $calculator->calculate($definition, $answers);
    expect($result['axes']['performance']['state'])->toBe('incomplete')
        ->and($result['axes']['development']['score'])->toBeNull()
        ->and($result['reviewers']['manager']['sections']['growth']['questions']['rubric']['state'])->toBe('pending_rubric')
        ->and($result['reviewers']['manager']['sections']['growth']['questions']['reflection']['state'])->toBe('missing_required')
        ->and($result['evidenceComplete'])->toBeFalse();
    expect(fn () => $calculator->calculate($definition, scoreAnswers(), ['manager' => ['rubric' => 'not_published']]))->toThrow(InvalidArgumentException::class);
});

it('uses exact choice sets, inverse numeric bounds, and no score for an entirely excluded axis', function (): void {
    $calculator = new WeightedReviewScoring;
    $d = ['reviewers' => [['role' => 'self', 'performance' => '100', 'development' => '0']], 'sections' => [
        ['key' => 'axis', 'axis' => 'performance', 'weight' => '100', 'questions' => [
            scoreItem('set', '40', ['type' => 'multiple_choice', 'scoring' => 'choice', 'choice_sets' => [['option_keys' => ['b', 'a'], 'score' => '100']], 'otherwise_score' => '11']),
            scoreItem('minimum', '60', ['na_policy' => 'exclude', 'numeric_rule' => ['minimum' => '-999999999999.123456', 'maximum' => '999999999999.123456', 'direction' => 'lower']]),
        ]],
    ]];
    $answers = ['self' => [['question_key' => 'set', 'value' => ['a', 'b']], ['question_key' => 'minimum', 'value' => '-999999999999.123456']]];
    expect($calculator->calculate($d, $answers)['axes']['performance']['score'])->toBe('100.000000');
    $answers['self'][0]['value'] = ['a'];
    expect($calculator->calculate($d, $answers)['axes']['performance']['score'])->toBe('64.400000');
    $d['sections'][0]['questions'] = [scoreItem('minimum', '100', ['na_policy' => 'exclude'])];
    $result = $calculator->calculate($d, ['self' => [['question_key' => 'minimum', 'not_applicable' => true, 'reason' => 'Not in scope']]]);
    expect($result['axes']['performance'])->toBe(['state' => 'excluded', 'score' => null])
        ->and($result['axes']['development'])->toBe(['state' => 'not_scored', 'score' => null]);
});
