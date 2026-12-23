<?php

namespace Tests\Unit\Strategy;

use InvalidArgumentException;
use Modules\Strategy\Services\B4wCompanyAssessment;
use Modules\Strategy\Services\B4wScorer;

function companyRules(): array
{
    $rules = [];
    foreach (['people', 'process', 'purpose'] as $index => $pillar) {
        $rules[$pillar] = [['weight' => 1000000, 'leaves' => [['indicator' => $index + 1, 'weight' => 1000000,
            'annual_plan_id' => $index === 2 ? 2 : 1, 'direction' => 'increase', 'baseline' => '0', 'target' => '100',
            'domain' => $index === 2 ? 'operations' : 'strategic', 'function' => $index === 0 ? 'governance' : 'management']]]];
    }

    return $rules;
}

it('combines global leaf weights once across explicit anchors and both attribution lenses', function () {
    $assessment = new B4wCompanyAssessment(new B4wScorer);
    $evidence = [1 => ['actual' => '100', 'provenance' => ['manual_measurement:11']], 2 => ['actual' => '100', 'provenance' => ['key_result_checkin:11']], 3 => ['actual' => '12.5', 'provenance' => ['contribution_checkin:11']]];
    $result = $assessment->evaluate(companyRules(), $evidence);
    expect($result['score']['score'])->toBe('50.00')
        ->and($result['coverage']['known_indicators'])->toBe(3)
        ->and($result['coverage']['selected_anchors'][1])->toBe(['configured' => 2, 'known' => 2])
        ->and($result['attribution']['domains']['strategic'])->toBe([1, 2])
        ->and($result['attribution']['functions']['management'])->toBe([2, 3]);
});

it('fails closed for duplicated source identity and untraceable actuals while preserving genuine zero', function () {
    $assessment = new B4wCompanyAssessment(new B4wScorer);
    $evidence = [1 => ['actual' => '100', 'provenance' => ['manual_measurement:11']], 2 => ['actual' => '100', 'provenance' => ['manual_measurement:11']], 3 => ['actual' => '0', 'provenance' => ['contribution_checkin:11']]];
    $result = $assessment->evaluate(companyRules(), $evidence);
    expect($result['score']['score'])->toBeNull()
        ->and($result['basis'][1]['state'])->toBe('duplicate_provenance')
        ->and($result['basis'][2]['actual'])->toBeNull()
        ->and($result['basis'][3]['actual'])->toBe('0')
        ->and($result['coverage']['known_indicators'])->toBe(1);
    $evidence[2]['provenance'] = ['manual_measurement:22'];
    expect($assessment->evaluate(companyRules(), $evidence)['score']['score'])->toBe('0.00');
    $evidence[2]['provenance'] = [];
    expect($assessment->evaluate(companyRules(), $evidence)['score']['score'])->toBeNull();
});

it('rejects duplicate indicator credits and invalid attribution instead of distributing or relabelling weights', function () {
    $assessment = new B4wCompanyAssessment(new B4wScorer);
    $rules = companyRules();
    $rules['process'][0]['leaves'][0]['indicator'] = 1;
    expect(fn () => $assessment->evaluate($rules, []))->toThrow(InvalidArgumentException::class);
    $rules = companyRules();
    $rules['process'][0]['leaves'][0]['domain'] = 'unknown';
    expect(fn () => $assessment->evaluate($rules, []))->toThrow(InvalidArgumentException::class);
});

it('uses global weights, shows exact attribution contributions and never averages anchor scores', function () {
    $assessment = new B4wCompanyAssessment(new B4wScorer);
    $rules = companyRules();
    $rules['people'][0]['leaves'][0]['weight'] = 250000;
    $rules['people'][0]['leaves'][] = ['indicator' => 4, 'weight' => 750000, 'annual_plan_id' => 2, 'direction' => 'increase', 'baseline' => '0', 'target' => '100', 'domain' => 'operations', 'function' => 'operations'];
    $evidence = [
        1 => ['actual' => '100', 'provenance' => ['manual_measurement:11']],
        2 => ['actual' => '100', 'provenance' => ['key_result_checkin:11']],
        3 => ['actual' => '100', 'provenance' => ['contribution_checkin:11']],
        4 => ['actual' => '0', 'provenance' => ['manual_measurement:12']],
    ];
    $result = $assessment->evaluate($rules, $evidence);
    expect($result['score']['score'])->toBe('63.00')
        ->and($result['score']['pillars']['people']['score'])->toBe('25.00')
        ->and($result['lens_scores']['domains']['strategic']['people'])->toBe(['configured_weight' => '25.00', 'known_weight' => '25.00', 'known_points' => '25.00', 'points' => '25.00'])
        ->and($result['lens_scores']['domains']['operations']['people'])->toBe(['configured_weight' => '75.00', 'known_weight' => '75.00', 'known_points' => '0.00', 'points' => '0.00'])
        ->and($result['lens_scores']['functions']['operations']['people']['points'])->toBe('0.00');
    unset($evidence[4]);
    $missing = $assessment->evaluate($rules, $evidence);
    expect($missing['score']['score'])->toBeNull()
        ->and($missing['lens_scores']['domains']['operations']['people'])->toBe(['configured_weight' => '75.00', 'known_weight' => '0.00', 'known_points' => '0.00', 'points' => null]);
});
