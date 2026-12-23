<?php

use Modules\Strategy\Services\B4wScorer;
use PHPUnit\Framework\TestCase;

/**
 * @phpstan-import-type Leaf from B4wScorer
 * @phpstan-import-type Element from B4wScorer
 */
final class B4wScorerTest extends TestCase
{
    /** @return Leaf */
    private static function leaf(int $id, ?string $actual, int $weight = 1000000): array
    {
        return ['indicator' => $id, 'weight' => $weight, 'direction' => 'increase', 'baseline' => '0', 'target' => '100', 'actual' => $actual];
    }

    /** @return array{people:non-empty-list<Element>,process:non-empty-list<Element>,purpose:non-empty-list<Element>} */
    private static function pillars(?string $p, ?string $q, ?string $r): array
    {
        return [
            'people' => [['weight' => 1000000, 'leaves' => [self::leaf(1, $p)]]],
            'process' => [['weight' => 1000000, 'leaves' => [self::leaf(2, $q)]]],
            'purpose' => [['weight' => 1000000, 'leaves' => [self::leaf(3, $r)]]],
        ];
    }

    public function test_geometric_mean(): void
    {
        $scorer = new B4wScorer;
        expect($scorer->score(self::pillars('100', '100', '12.5'))['score'])->toBe('50.00')
            ->and($scorer->score(self::pillars('100', '100', '0'))['score'])->toBe('0.00')
            ->and($scorer->score(self::pillars('100', null, '0'))['score'])->toBeNull()
            ->and($scorer->score(self::pillars('1', '1', '1.015075125'))['score'])->toBe('1.01')
            ->and($scorer->score(self::pillars('1', '1', '1.015075124'))['score'])->toBe('1.00');
    }

    public function test_nested_weights(): void
    {
        $scorer = new B4wScorer;
        $data = self::pillars('100', '100', '100');
        $data['people'] = [
            ['weight' => 200000, 'leaves' => [self::leaf(5, '25', 750000), self::leaf(6, '100', 250000)]],
            ['weight' => 800000, 'leaves' => [self::leaf(7, '75')]],
        ];
        $result = $scorer->score($data);
        expect($result['pillars']['people']['score'])->toBe('68.75')
            ->and($result['pillars']['people']['elements'][0]['score'])->toBe('43.75')
            ->and($result['pillars']['people']['elements'][0]['leaves'][0])->toBe(['indicator' => 5, 'score' => '25.00']);
        $data['people'][0]['leaves'][0]['actual'] = null;
        expect($scorer->score($data)['pillars']['people']['score'])->toBeNull();
    }

    public function test_group_requires_positive_bounded_weights_and_exact_total(): void
    {
        $data = self::pillars('100', '100', '100');
        $data['people'] = [['weight' => 1000000, 'leaves' => array_map(static fn (int $id): array => self::leaf($id, '25', 1), range(10, 110))]];
        expect(fn () => (new B4wScorer)->score($data))->toThrow(InvalidArgumentException::class, 'Choose 1 to 100 scored children in each group.');
        $data['people'] = [['weight' => 999999, 'leaves' => [self::leaf(1, '25')]]];
        expect(fn () => (new B4wScorer)->score($data))->toThrow(InvalidArgumentException::class, 'Sibling weights must total exactly 100%.');
    }

    public function test_total_leaves_are_bounded_across_pillars(): void
    {
        $data = self::pillars('100', '100', '100');
        $data['people'] = self::largePillar(1);
        $data['process'] = self::largePillar(201);
        $data['purpose'] = self::largePillar(401);
        expect(fn () => (new B4wScorer)->score($data))->toThrow(InvalidArgumentException::class, 'Choose no more than 300 scored indicators.');
    }

    /** @return non-empty-list<Element> */
    private static function largePillar(int $start): array
    {
        return [
            ['weight' => 500000, 'leaves' => array_map(static fn (int $id): array => self::leaf($id, '25', 10000), range($start, $start + 99))],
            ['weight' => 500000, 'leaves' => array_map(static fn (int $id): array => self::leaf($id, '100', 10000), range($start + 100, $start + 199))],
        ];
    }

    public function test_direction_and_invalid_rules(): void
    {
        $scorer = new B4wScorer;
        $data = self::pillars('100', '100', '100');
        $data['people'][0]['leaves'][0] = ['indicator' => 1, 'weight' => 1000000, 'direction' => 'decrease', 'baseline' => '999999999999.000001', 'target' => '999999999999.000000', 'actual' => '999999999999.0000005'];
        expect($scorer->score($data)['pillars']['people']['score'])->toBe('50.00');
        $data['people'][0]['leaves'][0]['actual'] = '999999999998.999999';
        expect($scorer->score($data)['pillars']['people']['score'])->toBe('100.00');
        $data['people'][0]['leaves'][0]['actual'] = '999999999999.000002';
        expect($scorer->score($data)['pillars']['people']['score'])->toBe('0.00');

        foreach ([
            ['indicator' => 2],
            ['target' => '999999999999.000001', 'actual' => null],
            ['direction' => 'maintain'],
            ['weight' => 999999],
            ['weight' => -1],
            ['actual' => '1e0'],
        ] as $overrides) {
            $bad = $data;
            $bad['people'][0]['leaves'][0] = array_replace($bad['people'][0]['leaves'][0], $overrides);
            expect(fn () => $scorer->score($bad))->toThrow(InvalidArgumentException::class);
        }
    }
}
