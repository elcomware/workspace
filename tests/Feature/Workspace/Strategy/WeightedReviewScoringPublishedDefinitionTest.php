<?php

use Modules\Performance\Models\ReviewTemplateVersion;
use Modules\Performance\Services\WeightedReviewScoring;
use Modules\Performance\Support\ReviewQuestionnaireAnswers;
use Modules\Performance\Support\ReviewTemplateDefinition;

it('scores only frozen rules and validator-normalized answers, rounding once at six places', function (): void {
    $definition = app(ReviewTemplateDefinition::class)->validate([
        'schema_version' => 1,
        'name' => ['en' => 'Synthetic review', 'fr' => 'Évaluation'],
        'reviewers' => [['role' => 'self', 'performance' => '100', 'development' => '0']],
        'sections' => [[
            'key' => 'results', 'axis' => 'performance', 'label' => ['en' => 'Results', 'fr' => 'Résultats'], 'weight' => '100',
            'questions' => [
                ['key' => 'numeric', 'type' => 'numeric', 'label' => ['en' => 'Measured outcome', 'fr' => 'Résultat mesuré'], 'pillar' => 'purpose', 'required' => true, 'weight' => '50', 'na_policy' => 'not_allowed', 'scoring' => 'numeric', 'numeric_rule' => ['minimum' => '0', 'maximum' => '3', 'direction' => 'higher']],
                ['key' => 'choice', 'type' => 'single_choice', 'label' => ['en' => 'Milestone', 'fr' => 'Jalon'], 'pillar' => 'process', 'required' => true, 'weight' => '50', 'na_policy' => 'not_allowed', 'scoring' => 'choice', 'options' => [
                    ['key' => 'first', 'label' => ['en' => 'First', 'fr' => 'Premier'], 'score' => '0'],
                    ['key' => 'second', 'label' => ['en' => 'Second', 'fr' => 'Deuxième'], 'score' => '100'],
                ]],
            ],
        ]],
    ]);
    $version = new ReviewTemplateVersion(['definition' => $definition]);
    $normalized = app(ReviewQuestionnaireAnswers::class)->validate($version->definition, [
        ['question_key' => 'numeric', 'value' => '02.000000'],
        ['question_key' => 'choice', 'value' => 'first'],
    ]);
    $result = (new WeightedReviewScoring)->calculate($version->definition, ['self' => $normalized]);
    expect($normalized[0]['value'])->toBe('2')
        ->and($result['reviewers']['self']['sections']['results']['questions']['numeric']['score'])->toBe('66.666667')
        // Averaging the rounded display values would give 33.333334.
        ->and($result['axes']['performance']['score'])->toBe('33.333333')
        ->and($result['evidenceComplete'])->toBeTrue();
});
