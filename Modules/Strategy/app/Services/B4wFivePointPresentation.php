<?php

namespace Modules\Strategy\Services;

use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/**
 * Fixed five-point presentation of an exact 0-100 geometric score.
 * A separate, monotone attainment band is constrained by the weakest pillar.
 * These thresholds are policy, not part of the geometric mean.
 *
 * @phpstan-type FivePointResult array{method:string,thresholds:list<string>,score:string|null,geometric_level:int|null,attainment_level:int|null,pillars:array<string,array{score:string|null,level:int|null}>,limiting_pillars:list<string>}
 */
final class B4wFivePointPresentation
{
    public const METHOD = 'geo_equal_weakest_band_v1';

    private const PILLARS = ['people', 'process', 'purpose'];

    /**
     * No assumed defaults. Four strictly increasing lower bounds for levels
     * 2 through 5, on the exact 0-5 scale. Level 1 starts at genuine zero.
     *
     * @param  array<string,mixed>  $policy
     * @return array{method:string,thresholds:list<string>}
     */
    public static function policy(array $policy): array
    {
        if (count($policy) !== 2 || ($policy['method'] ?? null) !== self::METHOD
            || ! is_array($policy['thresholds'] ?? null) || ! array_is_list($policy['thresholds'])
            || count($policy['thresholds']) !== 4) {
            throw new InvalidArgumentException('Choose four ordered thresholds for the five attainment levels.');
        }
        $previous = BigRational::zero();
        $normalized = [];
        foreach ($policy['thresholds'] as $value) {
            if (! is_string($value) || ! preg_match('/^(?:[0-4](?:\.[0-9]{1,4})?|5(?:\.0{1,4})?)$/D', $value)) {
                throw new InvalidArgumentException('Enter exact thresholds between zero and five.');
            }
            $number = BigRational::of($value);
            if ($number->compareTo($previous) <= 0 || $number->compareTo(5) > 0) {
                throw new InvalidArgumentException('Thresholds must increase strictly and be greater than zero.');
            }
            $normalized[] = (string) $number->toScale(4);
            $previous = $number;
        }

        return ['method' => self::METHOD, 'thresholds' => $normalized];
    }

    /**
     * Exact pillar totals (not display strings). Score is 0-5, with a
     * once-rounded half-up comparison directly on the exact cubed value.
     * Null pillar means missing evidence, never a low attainment level.
     *
     * @param  array<string,BigRational|null>  $totals
     * @param  array<string,mixed>  $policy
     * @return FivePointResult
     */
    public function evaluate(array $totals, array $policy): array
    {
        $frozen = self::policy($policy);
        if (count($totals) !== 3 || array_diff(self::PILLARS, array_keys($totals)) !== []) {
            throw new InvalidArgumentException('Exactly People, Process and Purpose are required.');
        }
        $product = BigRational::one();
        $complete = true;
        $results = [];
        $weakest = 5;
        foreach (self::PILLARS as $pillar) {
            $value = $totals[$pillar];
            if ($value === null) {
                $complete = false;
                $results[$pillar] = ['score' => null, 'level' => null];

                continue;
            }
            if ($value->isNegative() || $value->compareTo(100) > 0) {
                throw new InvalidArgumentException('Pillar scores must be between zero and 100.');
            }

            // Rescale exact values, never divide the rounded 0-100 display.
            $scaled = $value->dividedBy(20);
            $product = $product->multipliedBy($scaled);
            $level = self::band($scaled, $frozen['thresholds']);
            $weakest = min($weakest, $level);
            $results[$pillar] = ['score' => (string) $scaled->toScale(2, RoundingMode::HalfUp), 'level' => $level];
        }

        $limiting = [];
        $geometricLevel = null;
        if ($complete) {
            $geometricLevel = 1;
            foreach ($frozen['thresholds'] as $threshold) {
                // G >= t iff exact product >= t^3, no irrational rounding.
                if ($product->compareTo(BigRational::of($threshold)->power(3)) < 0) {
                    break;
                }
                $geometricLevel++;
            }
            foreach (self::PILLARS as $pillar) {
                if ($results[$pillar]['level'] === $weakest) {
                    $limiting[] = $pillar;
                }
            }
        }

        return $frozen + [
            'score' => $complete ? self::cubeRootForDisplay($product) : null,
            'geometric_level' => $geometricLevel,
            // min(geometric band, weakest band) equals weakest band for
            // common monotone thresholds. Keep the distinction explicit.
            'attainment_level' => $complete ? $weakest : null,
            'pillars' => $results,
            'limiting_pillars' => $limiting,
        ];
    }

    /** @param list<string> $thresholds */
    private static function band(BigRational $value, array $thresholds): int
    {
        $level = 1;
        foreach ($thresholds as $threshold) {
            if ($value->compareTo($threshold) < 0) {
                break;
            }
            $level++;
        }

        return $level;
    }

    private static function cubeRootForDisplay(BigRational $product): string
    {
        $low = 0;
        $high = 500;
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
