<?php

use Illuminate\Validation\ValidationException;
use Modules\Learning\Services\AssessmentScoring;
use Tests\TestCase;

uses(TestCase::class);

/** @return array<string,mixed> */
function learningAssessmentFixture(): array
{
    return [
        'sections' => [
            ['id' => 'knowledge', 'weight' => 4000, 'titles' => ['en' => 'Knowledge', 'fr' => 'Connaissances'], 'questions' => [
                ['id' => 'single', 'type' => 'single', 'weight' => 5000, 'prompts' => ['en' => 'Choose A', 'fr' => 'Choisir A'], 'choices' => [['id' => 'a', 'labels' => ['en' => 'A', 'fr' => 'A']], ['id' => 'b', 'labels' => ['en' => 'B', 'fr' => 'B']]], 'correct' => ['a'], 'rubric' => []],
                ['id' => 'multi', 'type' => 'multiple', 'weight' => 5000, 'prompts' => ['en' => 'Choose A and B', 'fr' => 'Choisir A et B'], 'choices' => [['id' => 'a', 'labels' => ['en' => 'A', 'fr' => 'A']], ['id' => 'b', 'labels' => ['en' => 'B', 'fr' => 'B']], ['id' => 'c', 'labels' => ['en' => 'C', 'fr' => 'C']]], 'correct' => ['a', 'b'], 'rubric' => []],
            ]],
            ['id' => 'practice', 'weight' => 6000, 'titles' => ['en' => 'Practice', 'fr' => 'Pratique'], 'questions' => [
                ['id' => 'reflection', 'type' => 'rich', 'weight' => 10000, 'prompts' => ['en' => 'Explain your approach', 'fr' => 'Expliquez votre démarche'], 'choices' => [], 'correct' => [], 'rubric' => [
                    ['id' => 'evidence', 'weight' => 7000, 'labels' => ['en' => 'Evidence', 'fr' => 'Preuves']],
                    ['id' => 'clarity', 'weight' => 3000, 'labels' => ['en' => 'Clarity', 'fr' => 'Clarté']],
                ]],
            ]],
        ],
        'titles' => ['en' => 'Learning assessment', 'fr' => 'Évaluation'],
        'instructions' => ['en' => 'Answer each question', 'fr' => 'Répondez à chaque question'],
        'kind' => 'summative', 'max_attempts' => 2, 'time_limit_minutes' => 30, 'pass_threshold' => 7000, 'feedback' => 'reviewed',
    ];
}

it('scores exact choice sets and hierarchical weights without treating pending manual evidence as zero', function (): void {
    $scoring = app(AssessmentScoring::class);
    $definition = $scoring->validate(learningAssessmentFixture(), ['en', 'fr']);
    $answers = $scoring->answers($definition, ['single' => ['a'], 'multi' => ['b', 'a'], 'reflection' => '<b>Evidence</b>']);
    $pending = $scoring->score($definition, $answers, []);
    expect($pending['score'])->toBeNull()->and($pending['passed'])->toBeNull()->and($pending['pending'])->toBe(['reflection']);
    $graded = $scoring->score($definition, $answers, ['reflection' => ['evidence' => 8000, 'clarity' => 5000]]);
    // 100% knowledge, 71% practice; 0.4 + 0.6*0.71 = 82.6%.
    expect($graded['score'])->toBe(8260)->and($graded['passed'])->toBeTrue();
    $wrong = $scoring->answers($definition, ['single' => ['a'], 'multi' => ['a', 'c'], 'reflection' => 'Evidence']);
    $partial = $scoring->score($definition, $wrong, ['reflection' => ['evidence' => 0, 'clarity' => 0]]);
    expect($partial['score'])->toBe(2000)->and($partial['passed'])->toBeFalse();
});

it('rejects malformed definitions, duplicate answer options and missing evidence before scoring', function (): void {
    $scoring = app(AssessmentScoring::class);
    $broken = learningAssessmentFixture();
    $broken['sections'][0]['questions'][0]['weight'] = 4000;
    expect(fn () => $scoring->validate($broken, ['en', 'fr']))->toThrow(ValidationException::class);
    $broken = learningAssessmentFixture();
    unset($broken['sections'][0]['questions'][0]['prompts']['fr']);
    expect(fn () => $scoring->validate($broken, ['en', 'fr']))->toThrow(ValidationException::class);
    $definition = $scoring->validate(learningAssessmentFixture(), ['en', 'fr']);
    expect(fn () => $scoring->answers($definition, ['single' => ['a', 'a'], 'multi' => ['a', 'b'], 'reflection' => 'Evidence']))->toThrow(ValidationException::class)
        ->and(fn () => $scoring->answers($definition, ['single' => ['a'], 'multi' => ['a', 'b'], 'reflection' => '<p>&nbsp;</p>']))->toThrow(ValidationException::class)
        ->and(fn () => $scoring->answers($definition, ['single' => ['a'], 'multi' => ['a', 'b']]))->toThrow(ValidationException::class);
});

it('allows an unfinished bilingual draft but refuses to publish incomplete weights or translation text', function (): void {
    $scoring = app(AssessmentScoring::class);
    $draft = learningAssessmentFixture();
    $draft['sections'][0]['questions'][0]['prompts']['fr'] = '';
    $draft['sections'][0]['questions'][0]['weight'] = 0;
    $draft['sections'][0]['questions'][0]['correct'] = [];
    expect($scoring->validate($draft, ['en', 'fr'], true))->toBe($draft);
    expect(fn () => $scoring->validate($draft, ['en', 'fr']))->toThrow(ValidationException::class);
});

it('preserves incomplete localized text in a draft after request normalization', function () {
    $definition = learningAssessmentFixture();
    $definition['titles']['fr'] = null;
    $definition['sections'][0]['questions'][0]['prompts']['fr'] = null;
    $scoring = new AssessmentScoring;
    $draft = $scoring->validate($definition, ['en', 'fr'], true);
    expect($draft['titles']['fr'])->toBe('')->and($draft['sections'][0]['questions'][0]['prompts']['fr'])->toBe('');
    expect(fn () => $scoring->validate($draft, ['en', 'fr']))->toThrow(ValidationException::class);
});
