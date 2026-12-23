<?php

use Modules\Strategy\Services\B4wCompanyScorecardView;

it('projects only the B4W browser contract and preserves zero and unknown', function (): void {
    $pillars = $rules = [];
    foreach (['people' => '0.00', 'process' => null, 'purpose' => '50.00'] as $pillar => $score) {
        $rules[$pillar] = [['label' => ['en' => ucfirst($pillar), 'fr' => 'Libellé'], 'leaves' => [['indicator' => 123456789]]]];
        $pillars[$pillar] = ['score' => $score, 'elements' => [['score' => $score, 'leaves' => [['score' => $score, 'indicator' => 123456789]]]]];
    }
    $lenses = [];
    foreach (['domains' => ['strategic', 'business', 'operations'], 'functions' => ['governance', 'direction', 'management', 'operations']] as $lens => $groups) {
        foreach ($groups as $group) {
            foreach (array_keys($rules) as $pillar) {
                $lenses[$lens][$group][$pillar] = ['configured_weight' => '1.00', 'known_weight' => '0.00', 'known_points' => '0.00', 'points' => null, 'ignored' => 'INTERNAL'];
            }
        }
    }

    $data = (new B4wCompanyScorecardView)->project([
        'revision' => 2, 'period_start' => '2026-01-01', 'period_end' => '2026-12-31', 'as_of' => '2027-01-05',
        'score' => ['score' => null, 'pillars' => $pillars], 'rules' => $rules, 'lens_scores' => $lenses,
        'basis' => [123456789 => ['state' => 'duplicate_provenance', 'observations' => [['id' => 987654321, 'note' => 'PRIVATE']], 'provenance' => ['manual_measurement:987654321']]],
        'coverage' => ['known_indicators' => 2, 'configured_indicators' => 3],
        'anchor_coverage' => ['selected' => [123456789], 'available' => [123456789, 234567890], 'complete' => false],
        'reason' => 'PRIVATE_REASON', 'published_by' => 345678901,
    ]);

    expect($data['score'])->toBeNull()
        ->and($data['pillars']['people']['score'])->toBe('0.00')
        ->and($data['pillars']['process']['score'])->toBeNull()
        ->and($data['coverage'])->toBe(['known' => 2, 'configured' => 3, 'selectedAnchors' => 1, 'availableAnchors' => 2, 'complete' => false])
        ->and($data['gaps']['duplicate_provenance'])->toBe(1)
        ->and(json_encode($data))->not->toContain('PRIVATE', 'INTERNAL', '123456789', '234567890', '345678901', '987654321');
});
