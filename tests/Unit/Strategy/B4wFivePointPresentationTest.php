<?php

use Brick\Math\BigRational;
use Modules\Strategy\Services\B4wFivePointPresentation;
use Modules\Strategy\Services\B4wScorer;

function fivePolicy(): array
{
    return ['method' => B4wFivePointPresentation::METHOD, 'thresholds' => ['1', '2', '3', '4']];
}
function exactPillars(?string $a, ?string $b, ?string $c): array
{
    return array_map(fn ($v) => $v === null ? null : BigRational::of($v), ['people' => $a, 'process' => $b, 'purpose' => $c]);
}

it('separates raw geometric achievement from the noncompensatory level', function () {
    $service = new B4wFivePointPresentation;
    $r = $service->evaluate(exactPillars('100', '100', '25'), fivePolicy());
    expect($r['score'])->toBe('3.15')
        ->and($r['geometric_level'])->toBe(4)
        ->and($r['attainment_level'])->toBe(2)
        ->and($r['limiting_pillars'])->toBe(['purpose']);
    $equal = $service->evaluate(exactPillars('80', '80', '80'), fivePolicy());
    expect($equal['score'])->toBe('4.00')->and($equal['attainment_level'])->toBe(5);
});

it('uses exact thresholds directly and does not classify rounded displays', function () {
    $service = new B4wFivePointPresentation;
    $below = $service->evaluate(exactPillars('79.999', '80', '80'), fivePolicy());
    expect($below['score'])->toBe('4.00')
        ->and($below['pillars']['people']['score'])->toBe('4.00')
        ->and($below['geometric_level'])->toBe(4)
        ->and($below['attainment_level'])->toBe(4);
    // Double rounding 79.999% to 80.00% before dividing is not allowed.
    $direct = $service->evaluate(exactPillars('0.0999', '0.0999', '0.0999'), fivePolicy());
    expect($direct['score'])->toBe('0.00');
    $tie = $service->evaluate(exactPillars('0.1', '0.1', '0.1'), fivePolicy());
    expect($tie['score'])->toBe('0.01');
    $zero = $service->evaluate(exactPillars('0', '100', '100'), fivePolicy());
    expect($zero['score'])->toBe('0.00')->and($zero['attainment_level'])->toBe(1);
    $missing = $service->evaluate(exactPillars('0', '100', null), fivePolicy());
    expect($missing['score'])->toBeNull()->and($missing['attainment_level'])->toBeNull()
        ->and($missing['limiting_pillars'])->toBe([])->and($missing['pillars']['people']['level'])->toBe(1);
});

it('requires a strict frozen policy, with no guessed boundaries', function () {
    $base = fivePolicy();
    expect(B4wFivePointPresentation::policy($base)['thresholds'])->toBe(['1.0000', '2.0000', '3.0000', '4.0000']);
    foreach ([['0', '2', '3', '4'], ['1', '1', '3', '4'], ['1', '3', '2', '4'], ['1', '2', '3', '5.1'], ['1', '2', '3', 4], ['1', '2', '3', '4e0'], ['1', '2', '3', '4.00001']] as $bad) {
        expect(fn () => B4wFivePointPresentation::policy(['method' => B4wFivePointPresentation::METHOD, 'thresholds' => $bad]))->toThrow(InvalidArgumentException::class);
    }
    expect(fn () => B4wFivePointPresentation::policy([]))->toThrow(InvalidArgumentException::class);
});

it('is symmetric and monotone on a deterministic grid and respects harmonic-geometric-arithmetic order', function () {
    $service = new B4wFivePointPresentation;
    foreach (range(0, 100, 20) as $a) {
        foreach (range(0, 100, 20) as $b) {
            foreach (range(0, 100, 20) as $c) {
                $p = exactPillars((string) $a, (string) $b, (string) $c);
                $r = $service->evaluate($p, fivePolicy());
                $s = $service->evaluate(exactPillars((string) $c, (string) $a, (string) $b), fivePolicy());
                expect($s['score'])->toBe($r['score'])->and($s['attainment_level'])->toBe($r['attainment_level'])
                    ->and($r['attainment_level'])->toBe(min(array_column($r['pillars'], 'level')));
                $raised = $service->evaluate(exactPillars((string) min(100, $a + 1), (string) $b, (string) $c), fivePolicy());
                expect(BigRational::of($raised['score'])->compareTo($r['score']))->toBeGreaterThanOrEqual(0)
                    ->and($raised['attainment_level'])->toBeGreaterThanOrEqual($r['attainment_level']);
                $product = $p['people']->multipliedBy($p['process'])->multipliedBy($p['purpose']);
                $arithmetic = $p['people']->plus($p['process'])->plus($p['purpose'])->dividedBy(3);
                expect($product->compareTo($arithmetic->power(3)))->toBeLessThanOrEqual(0);
                if ($a > 0 && $b > 0 && $c > 0) {
                    $harmonic = BigRational::of(3)->dividedBy(BigRational::one()->dividedBy($a)->plus(BigRational::one()->dividedBy($b))->plus(BigRational::one()->dividedBy($c)));
                    expect($harmonic->power(3)->compareTo($product))->toBeLessThanOrEqual(0);
                }
            }
        }
    }
});

it('classifies exact weighted pillar totals before the original percentage display is rounded', function () {
    $inputs = [];
    foreach (['people', 'process', 'purpose'] as $i => $pillar) {
        $inputs[$pillar] = [['weight' => 1000000, 'leaves' => [[
            'indicator' => $i + 1, 'weight' => 1000000, 'direction' => 'increase',
            'baseline' => '0', 'target' => '100', 'actual' => $i === 0 ? '79.999' : '80',
        ]]]];
    }
    $scorer = new B4wScorer;
    $legacy = $scorer->detailed($inputs);
    expect($legacy)->not->toHaveKey('five_point');
    $classified = $scorer->detailed($inputs, fivePolicy());
    expect($classified['pillars']['people']['score'])->toBe('80.00')
        ->and($classified['five_point']['score'])->toBe('4.00')
        ->and($classified['five_point']['attainment_level'])->toBe(4)
        ->and($classified['five_point']['limiting_pillars'])->toBe(['people']);
    unset($classified['five_point']);
    expect($classified)->toBe($legacy);
});
