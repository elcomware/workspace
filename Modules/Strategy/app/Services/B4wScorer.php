<?php

namespace Modules\Strategy\Services;

use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/**
 * Pure scoring only. The caller supplies one pinned, compatible evidence set.
 * Weights are ten-thousandths of one percent; 1,000,000 means 100%.
 *
 * @phpstan-import-type FivePointResult from B4wFivePointPresentation
 *
 * @phpstan-type Leaf array{indicator:int,weight:int,direction:string,baseline:string,target:string,actual:string|null}
 * @phpstan-type Element array{weight:int,leaves:list<Leaf>}
 * @phpstan-type ScoredLeaf array{indicator:int,score:string|null}
 * @phpstan-type ScoredElement array{score:string|null,leaves:list<ScoredLeaf>}
 * @phpstan-type ScoredPillar array{score:string|null,elements:list<ScoredElement>}
 * @phpstan-type Contribution array{pillar:string,weight:string,points:string|null}
 */
final class B4wScorer
{
    private const FULL_WEIGHT = 1000000;

    private const MAX_LEAVES = 300;

    private const PILLARS = ['people', 'process', 'purpose'];

    /**
     * Null means unknown. All positively weighted leaves must be known before
     * their parent is scored. Two decimal places are presentation only.
     *
     * @param  array<string,list<Element>>  $pillars
     * @return array{score:string|null,pillars:array<string,ScoredPillar>}
     */
    public function score(array $pillars): array
    {
        $result = $this->evaluate($pillars, false);

        return ['score' => $result['score'], 'pillars' => $result['pillars']];
    }

    /** Exact leaf contribution points for attribution, not a second score.
     * @param  array<string,list<Element>>  $pillars
     * @param  array<string,mixed>|null  $presentationPolicy
     * @return array{score:string|null,pillars:array<string,ScoredPillar>,contributions:array<int,Contribution>,five_point?:FivePointResult}
     */
    public function detailed(array $pillars, ?array $presentationPolicy = null): array
    {
        return $this->evaluate($pillars, true, $presentationPolicy);
    }

    /** @param array<string,list<Element>> $pillars
     * @param  array<string,mixed>|null  $presentationPolicy
     * @return array{score:string|null,pillars:array<string,ScoredPillar>,contributions:array<int,Contribution>,five_point?:FivePointResult}
     */
    private function evaluate(array $pillars, bool $trace, ?array $presentationPolicy = null): array
    {
        if (count($pillars) !== 3 || array_diff(self::PILLARS, array_keys($pillars)) !== []) {
            throw new InvalidArgumentException('Exactly People, Process and Purpose are required.');
        }

        // Bound the entire plan before starting any rational arithmetic.
        $leafCount = 0;
        foreach ($pillars as $elements) {
            foreach ($elements as $element) {
                $leafCount += count($element['leaves']);
                if ($leafCount > self::MAX_LEAVES) {
                    throw new InvalidArgumentException('Choose no more than 300 scored indicators.');
                }
            }
        }

        $seen = [];
        $product = BigRational::one();
        $complete = true;
        $results = [];
        $contributions = [];
        $totals = [];
        foreach (self::PILLARS as $pillar) {
            $elements = $pillars[$pillar];
            self::weights(array_column($elements, 'weight'));
            $pillarTotal = BigRational::zero();
            $pillarComplete = true;
            $elementResults = [];
            foreach ($elements as $element) {
                $leaves = $element['leaves'];
                self::weights(array_column($leaves, 'weight'));
                $elementTotal = BigRational::zero();
                $elementComplete = true;
                $leafResults = [];
                foreach ($leaves as $leaf) {
                    $indicator = $leaf['indicator'];
                    if ($indicator < 1 || isset($seen[$indicator])) {
                        throw new InvalidArgumentException('Each indicator can earn score once.');
                    }
                    $seen[$indicator] = true;
                    $score = self::normalize($leaf);
                    if ($trace) {
                        $fraction = BigRational::of($leaf['weight'])->multipliedBy($element['weight'])
                            ->dividedBy(self::FULL_WEIGHT)->dividedBy(self::FULL_WEIGHT);
                        $contributions[$indicator] = ['pillar' => $pillar, 'weight' => (string) $fraction->multipliedBy(100),
                            'points' => $score === null ? null : (string) $score->multipliedBy($fraction)];
                    }
                    $leafResults[] = ['indicator' => $indicator, 'score' => self::display($score)];
                    if ($score === null) {
                        $elementComplete = false;
                    } else {
                        $elementTotal = $elementTotal->plus(self::weighted($score, $leaf['weight']));
                    }
                }
                $elementResults[] = ['score' => self::display($elementComplete ? $elementTotal : null), 'leaves' => $leafResults];
                if ($elementComplete) {
                    $pillarTotal = $pillarTotal->plus(self::weighted($elementTotal, $element['weight']));
                } else {
                    $pillarComplete = false;
                }
            }
            $totals[$pillar] = $pillarComplete ? $pillarTotal : null;
            $results[$pillar] = ['score' => self::display($pillarComplete ? $pillarTotal : null), 'elements' => $elementResults];
            if ($pillarComplete) {
                $product = $product->multipliedBy($pillarTotal);
            } else {
                $complete = false;
            }
        }

        return ['score' => $complete ? self::cubeRootForDisplay($product) : null, 'pillars' => $results, 'contributions' => $contributions]
            + ($presentationPolicy === null ? [] : ['five_point' => (new B4wFivePointPresentation)->evaluate($totals, $presentationPolicy)]);
    }

    /** @param list<int> $weights */
    private static function weights(array $weights): void
    {
        if ($weights === [] || count($weights) > 100) {
            throw new InvalidArgumentException('Choose 1 to 100 scored children in each group.');
        }
        $total = 0;
        foreach ($weights as $weight) {
            if ($weight < 1 || $weight > self::FULL_WEIGHT) {
                throw new InvalidArgumentException('Each weight must be positive and no more than 100%.');
            }
            $total += $weight;
        }
        if ($total !== self::FULL_WEIGHT) {
            throw new InvalidArgumentException('Sibling weights must total exactly 100%.');
        }
    }

    /** @param Leaf $leaf */
    public static function normalizedMetric(array $leaf): ?BigRational
    {
        return self::normalize($leaf);
    }

    /** @param Leaf $leaf */
    private static function normalize(array $leaf): ?BigRational
    {
        $base = self::decimal($leaf['baseline']);
        $target = self::decimal($leaf['target']);
        $delta = $target->minus($base);
        $direction = $leaf['direction'];
        if (! (($direction === 'increase' && $delta->isPositive()) || ($direction === 'decrease' && $delta->isNegative()))) {
            throw new InvalidArgumentException('Set a target that improves on the baseline in the chosen direction.');
        }
        if ($leaf['actual'] === null) {
            return null;
        }

        $progress = self::decimal($leaf['actual'])->minus($base)->multipliedBy(100)->dividedBy($delta);
        if ($progress->isNegative()) {
            return BigRational::zero();
        }

        return $progress->compareTo(100) > 0 ? BigRational::of(100) : $progress;
    }

    private static function decimal(string $value): BigRational
    {
        if (preg_match('/^-?[0-9]{1,14}(?:\.[0-9]{1,12})?$/D', $value) !== 1) {
            throw new InvalidArgumentException('Use a bounded fixed decimal value.');
        }

        return BigRational::of($value);
    }

    private static function weighted(BigRational $value, int $weight): BigRational
    {
        return $value->multipliedBy($weight)->dividedBy(self::FULL_WEIGHT);
    }

    private static function display(?BigRational $score): ?string
    {
        return $score === null ? null : (string) $score->toScale(2, RoundingMode::HalfUp);
    }

    private static function cubeRootForDisplay(BigRational $product): string
    {
        // Search output hundredths directly. The half-up decision at k/100
        // is product >= ((2*k-1)/200)^3, compared exactly as rationals.
        $low = 0;
        $high = 10000;
        while ($low < $high) {
            $mid = intdiv($low + $high + 1, 2);
            $threshold = BigRational::of(2 * $mid - 1)->dividedBy(200)->power(3);
            if ($product->compareTo($threshold) >= 0) {
                $low = $mid;
            } else {
                $high = $mid - 1;
            }
        }

        return (string) BigRational::of($low)->dividedBy(100)->toScale(2);
    }
}
