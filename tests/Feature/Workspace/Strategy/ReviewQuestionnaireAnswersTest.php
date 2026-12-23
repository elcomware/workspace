<?php

use Illuminate\Validation\ValidationException;
use Modules\Performance\Support\ReviewQuestionnaireAnswers;
use Modules\Performance\Support\ReviewRichText;

it('validates immutable questionnaire answers against frozen keys and rule bounds', function (): void {
    $service = new ReviewQuestionnaireAnswers(new ReviewRichText);
    $definition = ['sections' => [['questions' => [
        ['key' => 'metric', 'required' => true, 'type' => 'numeric', 'na_policy' => 'not_allowed',
            'numeric_rule' => ['minimum' => '-999999999999.999999', 'maximum' => '999999999999.999999', 'direction' => 'higher']],
        ['key' => 'choices', 'required' => true, 'type' => 'multiple_choice', 'na_policy' => 'exclude',
            'options' => [['key' => 'a'], ['key' => 'b']]],
        ['key' => 'rich', 'required' => true, 'type' => 'rich_text', 'na_policy' => 'not_allowed'],
        ['key' => 'optional', 'required' => false, 'type' => 'short_text', 'na_policy' => 'not_allowed'],
    ]]]];
    $rich = ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Recorded evidence']]]]];
    $submitted = [
        ['question_key' => 'rich', 'value' => $rich],
        ['question_key' => 'metric', 'value' => '-000000000001.230000'],
        ['question_key' => 'choices', 'value' => ['b', 'a']],
    ];

    expect($service->validate($definition, $submitted))->toBe([
        ['question_key' => 'metric', 'value' => '-1.23'],
        ['question_key' => 'choices', 'value' => ['a', 'b']],
        ['question_key' => 'rich', 'value' => $rich],
    ]);
    $allowedNa = $submitted;
    $allowedNa[2] = ['question_key' => 'choices', 'not_applicable' => true, 'reason' => ' Not in scope '];
    expect($service->validate($definition, $allowedNa)[1])->toBe(['question_key' => 'choices', 'not_applicable' => true, 'reason' => 'Not in scope']);

    foreach ([
        [$submitted[0], $submitted[2]],
        [...$submitted, $submitted[0]],
        [...$submitted, ['question_key' => 'unknown', 'value' => 'x']],
        [$submitted[0], $submitted[1] + ['score' => '99'], $submitted[2]],
        [$submitted[0], ['question_key' => 'metric', 'value' => '1000000000000.000000'], $submitted[2]],
        [$submitted[0], ['question_key' => 'metric', 'not_applicable' => true, 'reason' => 'Not measured'], $submitted[2]],
        [$submitted[0], $submitted[1], ['question_key' => 'choices', 'value' => ['a', 'a']]],
        [['question_key' => 'rich', 'value' => ['type' => 'doc', 'content' => [['type' => 'script']]]], $submitted[1], $submitted[2]],
    ] as $invalid) {
        expect(fn () => $service->validate($definition, $invalid))->toThrow(ValidationException::class);
    }
});

it('keeps omitted optional answers empty and validates choice rating and short text', function () {
    $service = new ReviewQuestionnaireAnswers(new ReviewRichText);
    $definition = ['sections' => [['questions' => [
        ['key' => 'one', 'required' => true, 'type' => 'single_choice', 'na_policy' => 'not_allowed', 'options' => [['key' => 'a'], ['key' => 'b']]],
        ['key' => 'rating', 'required' => true, 'type' => 'rating', 'na_policy' => 'not_allowed', 'numeric_rule' => ['minimum' => '1', 'maximum' => '5']],
        ['key' => 'short', 'required' => true, 'type' => 'short_text', 'na_policy' => 'not_allowed'],
        ['key' => 'optional', 'required' => false, 'type' => 'numeric', 'na_policy' => 'exclude'],
    ]]]];
    $answers = [['question_key' => 'one', 'value' => 'a'], ['question_key' => 'rating', 'value' => '05'], ['question_key' => 'short', 'value' => ' Clear ']];
    expect($service->validate($definition, $answers))->toBe([['question_key' => 'one', 'value' => 'a'], ['question_key' => 'rating', 'value' => '5'], ['question_key' => 'short', 'value' => 'Clear']]);
    foreach ([
        array_replace($answers, [0 => ['question_key' => 'one', 'value' => ['a']]]),
        array_replace($answers, [1 => ['question_key' => 'rating', 'value' => '4.5']]),
        array_replace($answers, [1 => ['question_key' => 'rating', 'value' => '6']]),
        array_replace($answers, [2 => ['question_key' => 'short', 'value' => '   ']]),
    ] as $invalid) {
        expect(fn () => $service->validate($definition, $invalid))->toThrow(ValidationException::class);
    }
});
