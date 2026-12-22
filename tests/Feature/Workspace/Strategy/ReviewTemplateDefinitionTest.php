<?php

use Illuminate\Validation\ValidationException;
use Modules\Performance\Support\ReviewTemplateDefinition;

function reviewTemplateDefinitionFixture(): array
{
    return [
        'schema_version' => 1,
        'name' => ['en' => 'Annual contribution', 'fr' => 'Contribution annuelle'],
        'reviewers' => [
            ['role' => 'self', 'performance' => '20', 'development' => '50'],
            ['role' => 'peer', 'performance' => '20', 'development' => '0'],
            ['role' => 'manager', 'performance' => '60', 'development' => '50'],
        ],
        'sections' => [
            ['key' => 'delivery', 'axis' => 'performance', 'label' => ['en' => 'Delivery'], 'weight' => '100', 'questions' => [
                ['key' => 'check', 'type' => 'single_choice', 'label' => ['en' => 'Was the check completed?'], 'pillar' => 'process', 'required' => true, 'weight' => '33.3333', 'na_policy' => 'not_allowed', 'scoring' => 'choice',
                    'options' => [['key' => 'yes', 'label' => ['en' => 'Yes'], 'score' => '100'], ['key' => 'no', 'label' => ['en' => 'No'], 'score' => '0']]],
                ['key' => 'outcome', 'type' => 'multiple_choice', 'label' => ['en' => 'Evidence'], 'pillar' => 'purpose', 'required' => true, 'weight' => '33.3333', 'na_policy' => 'exclude', 'scoring' => 'choice',
                    'options' => [['key' => 'record', 'label' => ['en' => 'Record']], ['key' => 'feedback', 'label' => ['en' => 'Feedback']]],
                    'choice_sets' => [['option_keys' => ['record', 'feedback'], 'score' => '100'], ['option_keys' => ['record'], 'score' => '50']], 'otherwise_score' => '0'],
                ['key' => 'measurement', 'type' => 'numeric', 'label' => ['en' => 'Output'], 'pillar' => 'process', 'required' => true, 'weight' => '33.3334', 'na_policy' => 'not_allowed', 'scoring' => 'numeric', 'numeric_rule' => ['minimum' => '0', 'maximum' => '10', 'direction' => 'higher']],
                ['key' => 'comment', 'type' => 'short_text', 'label' => ['en' => 'Comment'], 'pillar' => 'people', 'required' => false, 'weight' => '0', 'na_policy' => 'not_allowed', 'scoring' => 'qualitative'],
            ]],
            ['key' => 'growth', 'axis' => 'development', 'label' => ['fr' => 'Développement'], 'weight' => '100', 'questions' => [
                ['key' => 'growth-story', 'type' => 'rich_text', 'label' => ['en' => 'Learning evidence'], 'pillar' => 'people', 'required' => true, 'weight' => '100', 'na_policy' => 'not_allowed', 'scoring' => 'rubric',
                    'rubric' => [['key' => 'starting', 'label' => ['en' => 'Starting'], 'score' => '0'], ['key' => 'independent', 'label' => ['en' => 'Independent'], 'score' => '100']]],
            ]],
        ],
    ];
}

it('accepts exactly weighted bilingual definitions and qualitative questions without score', function () {
    $definition = reviewTemplateDefinitionFixture();
    expect(app(ReviewTemplateDefinition::class)->validate($definition))->toBe($definition);
});

it('rejects invalid or ambiguous totals, sources and scoring configuration', function () {
    $validator = app(ReviewTemplateDefinition::class);
    $mutations = [
        fn (&$d) => $d['sections'][0]['questions'][0]['weight'] = '33.3332',
        fn (&$d) => $d['sections'][0]['weight'] = '-1',
        fn (&$d) => $d['reviewers'][0]['performance'] = '20.0001',
        fn (&$d) => $d['sections'][0]['questions'][3]['weight'] = '1',
        fn (&$d) => $d['sections'][0]['questions'][0]['options'][1]['score'] = '101',
        fn (&$d) => $d['sections'][0]['questions'][0]['options'][1]['key'] = 'yes',
        fn (&$d) => $d['sections'][0]['questions'][0]['options'][1]['label']['en'] = ' yes ',
        fn (&$d) => $d['sections'][0]['questions'][1]['choice_sets'][1]['option_keys'] = ['feedback', 'record'],
        fn (&$d) => $d['sections'][0]['questions'][1]['choice_sets'][0]['option_keys'] = ['unknown'],
        fn (&$d) => $d['sections'][0]['questions'][2]['numeric_rule']['maximum'] = '0',
        fn (&$d) => $d['sections'][0]['questions'][3]['type'] = 'html',
        fn (&$d) => $d['sections'][1]['questions'][0]['key'] = 'check',
        fn (&$d) => $d['sections'][1]['questions'][0]['scoring'] = 'numeric',
        fn (&$d) => $d['sections'][1]['questions'][0]['na_policy'] = 'implicit',
        fn (&$d) => $d['sections'][1]['questions'][0]['rubric'][0]['score'] = '100',
        fn (&$d) => $d['sections'][0]['questions'][0]['options'][1]['label'] = ['fr' => 'Yes'],
        fn (&$d) => $d['sections'][0]['questions'][0]['required'] = '1',
        fn (&$d) => $d['schema_version'] = '1',
        fn (&$d) => $d['sections'][0]['questions'][0]['weight'] = 33.3333,
        fn (&$d) => $d['sections'][0]['questions'][0]['weight'] = '100.0001',
        fn (&$d) => $d['sections'][0]['questions'][0]['unexpected'] = 'raw',
        function (&$d) {
            $d['sections'][0]['questions'][2]['type'] = 'rating';
            $d['sections'][0]['questions'][2]['numeric_rule']['minimum'] = '0.5';
        },
    ];
    foreach ($mutations as $mutate) {
        $definition = reviewTemplateDefinitionFixture();
        $mutate($definition);
        expect(fn () => $validator->validate($definition))->toThrow(ValidationException::class);
    }
});

it('allows partially drafted totals but never allows unsupported question types or unsafe schema', function () {
    $definition = reviewTemplateDefinitionFixture();
    $definition['sections'][0]['questions'][0]['weight'] = '10';
    expect(app(ReviewTemplateDefinition::class)->validate($definition, false))->toBe($definition);
    expect(fn () => app(ReviewTemplateDefinition::class)->validate($definition))->toThrow(ValidationException::class);
    $definition['sections'][0]['questions'][0]['type'] = 'script';
    expect(fn () => app(ReviewTemplateDefinition::class)->validate($definition, false))->toThrow(ValidationException::class);
});

it('allows a purely qualitative template with explicit non-scored axes', function () {
    $definition = reviewTemplateDefinitionFixture();
    $definition['reviewers'] = [['role' => 'manager', 'performance' => '0', 'development' => '0']];
    $definition['sections'] = [['key' => 'comments', 'axis' => 'performance', 'label' => ['en' => 'Comments'], 'weight' => '0', 'questions' => [
        ['key' => 'note', 'type' => 'rich_text', 'label' => ['en' => 'Evidence'], 'pillar' => 'purpose', 'required' => false, 'weight' => '0', 'na_policy' => 'exclude', 'scoring' => 'qualitative'],
    ]]];
    expect(app(ReviewTemplateDefinition::class)->validate($definition))->toBe($definition);
    $definition['reviewers'][0]['performance'] = '100';
    expect(fn () => app(ReviewTemplateDefinition::class)->validate($definition))->toThrow(ValidationException::class);
});
