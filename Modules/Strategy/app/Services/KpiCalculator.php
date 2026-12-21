<?php

namespace Modules\Strategy\Services;

final class KpiCalculator
{
    /**
     * Computes signed gap and attainment percentage handling increase, decrease,
     * maintain, missing actuals (null), zero-span baselines, and outperformance (>100%).
     *
     * @return array{gap: float|null, attainment: float|null, status: string}
     */
    public function evaluate(string $direction, float $baseline, float $target, ?float $actual): array
    {
        if ($actual === null) {
            return ['gap' => null, 'attainment' => null, 'status' => 'missing'];
        }

        if ($direction === 'decrease') {
            $gap = round($target - $actual, 6);
            $span = $baseline - $target;
            $attainment = $span != 0.0 ? round((($baseline - $actual) / $span) * 100.0, 2) : null;
        } elseif ($direction === 'maintain') {
            $gap = round(-abs($actual - $target), 6);
            $attainment = $actual === $target ? 100.0 : ($target != 0.0 ? round(max(0.0, (1.0 - abs($actual - $target) / abs($target)) * 100.0), 2) : null);
        } else {
            // increase
            $gap = round($actual - $target, 6);
            $span = $target - $baseline;
            $attainment = $span != 0.0 ? round((($actual - $baseline) / $span) * 100.0, 2) : null;
        }

        $status = $gap >= 0 ? 'on_track' : 'behind';

        return ['gap' => $gap, 'attainment' => $attainment, 'status' => $status];
    }

    /**
     * Evaluates a KPI against optional green/amber/red thresholds.
     * Falls back to attainment bands (>=85 on_track, >=60 at_risk, else off_track)
     * when explicit thresholds are not configured.
     *
     * @return array{gap: float|null, attainment: float|null, status: 'on_track'|'at_risk'|'off_track'|'missing'}
     */
    public function evaluateWithThresholds(
        string $direction,
        float $baseline,
        float $target,
        ?float $actual,
        ?float $green = null,
        ?float $amber = null,
        ?float $red = null,
    ): array {
        $base = $this->evaluate($direction, $baseline, $target, $actual);
        if ($actual === null) {
            return ['gap' => null, 'attainment' => null, 'status' => 'missing'];
        }

        if ($green !== null && $amber !== null) {
            if ($direction === 'decrease') {
                $status = match (true) {
                    $actual <= $green => 'on_track',
                    $actual <= $amber => 'at_risk',
                    default => 'off_track',
                };
            } elseif ($direction === 'maintain') {
                $delta = abs($actual - $target);
                $status = match (true) {
                    $delta <= abs($green) => 'on_track',
                    $delta <= abs($amber) => 'at_risk',
                    default => 'off_track',
                };
            } else {
                $status = match (true) {
                    $actual >= $green => 'on_track',
                    $actual >= $amber => 'at_risk',
                    default => 'off_track',
                };
            }

            return ['gap' => $base['gap'], 'attainment' => $base['attainment'], 'status' => $status];
        }

        if ($red !== null && (($direction === 'decrease' && $actual >= $red) || ($direction === 'increase' && $actual <= $red))) {
            return ['gap' => $base['gap'], 'attainment' => $base['attainment'], 'status' => 'off_track'];
        }

        $att = $base['attainment'];
        $status = match (true) {
            $att !== null && $att >= 85.0 => 'on_track',
            $att !== null && $att >= 60.0 => 'at_risk',
            $att === null && $base['gap'] !== null && $base['gap'] >= 0 => 'on_track',
            default => 'off_track',
        };

        return ['gap' => $base['gap'], 'attainment' => $base['attainment'], 'status' => $status];
    }

    /**
     * Clamped 0..100 progress for a single key result across increase,
     * decrease, and boolean metric types.
     */
    public function keyResultProgress(
        string $direction,
        float $baseline,
        float $target,
        float $current,
        string $metricType = 'number',
    ): float {
        if ($metricType === 'boolean') {
            return $current >= $target ? 100.0 : 0.0;
        }

        if ($direction === 'decrease') {
            $span = $baseline - $target;
            if ($span <= 0.0) {
                return $current <= $target ? 100.0 : 0.0;
            }
            $pct = (($baseline - $current) / $span) * 100.0;
        } elseif ($direction === 'maintain') {
            if ($target == 0.0) {
                return $current == 0.0 ? 100.0 : 0.0;
            }
            $pct = (1.0 - abs($current - $target) / abs($target)) * 100.0;
        } else {
            $span = $target - $baseline;
            if ($span <= 0.0) {
                return $current >= $target ? 100.0 : 0.0;
            }
            $pct = (($current - $baseline) / $span) * 100.0;
        }

        return round(max(0.0, min(100.0, $pct)), 1);
    }

    /**
     * Weighted average progress across an objective's key results.
     *
     * @param  list<array{progress: float, weight: float}>  $weightedKrs
     */
    public function objectiveProgress(array $weightedKrs): float
    {
        if ($weightedKrs === []) {
            return 0.0;
        }

        $sumWeight = 0.0;
        $sumWeighted = 0.0;
        foreach ($weightedKrs as $kr) {
            $w = max(0.0, $kr['weight']);
            $sumWeight += $w;
            $sumWeighted += $kr['progress'] * $w;
        }

        if ($sumWeight <= 0.0) {
            $total = array_sum(array_column($weightedKrs, 'progress'));

            return round($total / count($weightedKrs), 1);
        }

        return round($sumWeighted / $sumWeight, 1);
    }
}
