<?php

use Modules\Strategy\Models\B4wCompanyPublication;
use Modules\Strategy\Services\B4wCompanyPublicationMovement;
use Modules\Strategy\Services\B4wFivePointPresentation;

function b4wMovementFixture(int $id, ?int $prior, string $people): B4wCompanyPublication
{
    $rules = $basis = [];
    foreach (['people', 'process', 'purpose'] as $index => $pillar) {
        $metric = $index + 1;
        $rules[$pillar] = [['key' => 'section', 'label' => ['en' => 'Section', 'fr' => 'Section'], 'weight' => 1000000, 'leaves' => [[
            'indicator' => $metric, 'weight' => 1000000, 'direction' => 'increase',
            'baseline' => '0', 'target' => '3', 'label' => 'Synthetic measure', 'unit' => 'count',
        ]]]];
        $basis[$metric] = [
            'actual' => $index === 0 ? $people : '2', 'state' => 'recorded',
            'windows' => [['id' => 'manual-'.$id, 'start' => '2026-12-31', 'end' => '2026-12-31', 'source' => 'manual', 'reducer' => 'latest', 'expected' => 1, 'received' => 1, 'scalar_count' => 1]],
            'provenance' => ['private-token'],
            'observations' => [['note' => 'Private synthetic source']],
        ];
    }

    return (new B4wCompanyPublication)->forceFill([
        'id' => $id, 'organization_id' => 40, 'plan_id' => 7, 'year' => 2026,
        'version_id' => 11, 'revision' => $id, 'previous_id' => $prior,
        'snapshot' => ['period_start' => '2026-01-01', 'period_end' => '2026-12-31', 'rules' => $rules, 'basis' => $basis,
            'score' => ['score' => $people === '0' ? '0.00' : '52.91'],
            'coverage' => ['known_indicators' => 3, 'configured_indicators' => 3],
            'anchor_coverage' => ['complete' => true, 'selected' => [91], 'available' => [91], 'recorded_available' => [91]],
            'five_point' => ['score' => $people === '0' ? '0.00' : '2.65', 'method' => B4wFivePointPresentation::METHOD, 'thresholds' => ['1', '2', '3', '4']],
        ],
    ]);
}

it('isolates same-year publication corrections and calculates exact once-rounded movement without leaking evidence', function (): void {
    $service = new B4wCompanyPublicationMovement;
    $old = b4wMovementFixture(1, null, '0');
    $new = b4wMovementFixture(2, 1, '1');
    $result = $service->compare($new, $old);
    expect($result['state'])->toBe('comparable')
        ->and($result['pillars']['people'])->toBe(['before' => '0.000000', 'after' => '33.333333', 'delta' => '33.333333'])
        ->and($result['metrics'][0]['beforeActual'])->toBe('0')
        ->and($result['metrics'][0]['actualDelta'])->toBe('1')
        ->and($result['sections'][0]['delta'])->toBe('33.333333')
        ->and($result['coverage'])->toBe(3)
        ->and($result['overallBefore'])->toBe('0.00')->and($result['overallAfter'])->toBe('2.65')
        ->and(json_encode($result, JSON_THROW_ON_ERROR))->not->toContain('private-token', 'Private synthetic source', 'manual-', 'provenance', 'observations', 'indicator');
});

it('fails closed when the predecessor, methodology, window coverage or actual is unsupported', function (): void {
    $service = new B4wCompanyPublicationMovement;
    $old = b4wMovementFixture(1, null, '0');
    $new = b4wMovementFixture(2, 1, '1');
    expect($service->compare($old, null)['state'])->toBe('no_prior');
    expect($service->compare($new, null)['state'])->toBe('unavailable');
    $foreign = (clone $old)->forceFill(['organization_id' => 41]);
    expect($service->compare($new, $foreign)['state'])->toBe('unavailable');
    $revisedRules = (clone $old)->forceFill(['version_id' => 12]);
    expect($service->compare($new, $revisedRules)['state'])->toBe('methodology_changed');
    $config = $old->snapshot;
    $config['basis'][1]['windows'][0]['start'] = '2026-12-30';
    expect($service->compare($new, (clone $old)->forceFill(['snapshot' => $config]))['state'])->toBe('coverage_changed');
    $config = $old->snapshot;
    $config['basis'][1]['windows'][0]['scalar_count'] = 2;
    expect($service->compare($new, (clone $old)->forceFill(['snapshot' => $config]))['state'])->toBe('coverage_changed');
    $config = $old->snapshot;
    $config['basis'][1]['windows'][0]['id'] = 'source-3';
    expect($service->compare($new, (clone $old)->forceFill(['snapshot' => $config]))['state'])->toBe('coverage_changed');
    $config = $old->snapshot;
    $config['basis'][1]['actual'] = null;
    expect($service->compare($new, (clone $old)->forceFill(['snapshot' => $config]))['state'])->toBe('incomplete');
});

it('keeps genuine zero, negative movement, and malformed rules distinct', function (): void {
    $service = new B4wCompanyPublicationMovement;
    $before = b4wMovementFixture(1, null, '1');
    $after = b4wMovementFixture(2, 1, '0');
    $result = $service->compare($after, $before);
    expect($result['state'])->toBe('comparable')
        ->and($result['metrics'][0]['actualDelta'])->toBe('-1')
        ->and($result['pillars']['people']['delta'])->toBe('-33.333333')
        ->and($result['overallAfter'])->toBe('0.00');
    $oldSnapshot = $before->snapshot;
    $newSnapshot = $after->snapshot;
    $oldSnapshot['rules']['people'][0]['leaves'][0]['weight'] = 2;
    $newSnapshot['rules'] = $oldSnapshot['rules'];
    expect($service->compare((clone $after)->forceFill(['snapshot' => $newSnapshot]), (clone $before)->forceFill(['snapshot' => $oldSnapshot]))['state'])->toBe('unavailable');
});

it('ranks exact weighted pillar-point changes rather than raw normalized differences', function (): void {
    $service = new B4wCompanyPublicationMovement;
    $old = b4wMovementFixture(1, null, '0');
    $new = b4wMovementFixture(2, 1, '3');
    $before = $old->snapshot;
    $after = $new->snapshot;
    $rules = $before['rules'];
    $rules['people'][0]['leaves'][0]['weight'] = 100000;
    $rules['people'][0]['leaves'][0]['label'] = 'Low weight, large raw movement';
    $rules['people'][0]['leaves'][] = array_replace($rules['people'][0]['leaves'][0], ['indicator' => 4, 'weight' => 900000, 'label' => 'High weight, smaller raw movement']);
    $before['rules'] = $after['rules'] = $rules;
    $before['basis'][4] = $before['basis'][1];
    $after['basis'][4] = array_replace($after['basis'][1], ['actual' => '1.5']);
    $before['coverage'] = $after['coverage'] = ['configured_indicators' => 4, 'known_indicators' => 4];
    $result = $service->compare($new->forceFill(['snapshot' => $after]), $old->forceFill(['snapshot' => $before]));
    expect($result['state'])->toBe('comparable')
        ->and($result['pillars']['people']['delta'])->toBe('55.000000')
        ->and($result['metrics'][0]['label'])->toBe('High weight, smaller raw movement')
        ->and($result['metrics'][0]['pillarDelta'])->toBe('45.000000')
        ->and($result['metrics'][1]['pillarDelta'])->toBe('10.000000')
        ->and($result['sections'][0]['pillarDelta'])->toBe('55.000000');
});
