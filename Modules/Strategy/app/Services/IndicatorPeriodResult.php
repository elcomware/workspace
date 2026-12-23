<?php

namespace Modules\Strategy\Services;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * One interpretation of a chronological authoritative series across a report range.
 * A reporting window cannot be split or counted twice across quarters.
 *
 * @phpstan-type Row array{start:string,end:string,actual:string|null,numerator:string|null,denominator:string|null,reducer:string}
 */
final class IndicatorPeriodResult
{
    /** @param list<Row> $series */
    public static function actual(array $series, string $method, string $start, string $end, string $asOf): ?string
    {
        $values = [];
        $numerator = BigDecimal::zero();
        $denominator = BigDecimal::zero();
        $ratios = 0;

        foreach ($series as $row) {
            if ($row['end'] < $start || $row['start'] > $end || $row['start'] > $asOf) {
                continue;
            }
            if ($row['start'] < $start || $row['end'] > $end) {
                return null;
            }
            // An unfinished window cannot make earlier closed windows unreported.
            if ($row['end'] > $asOf) {
                continue;
            }
            if ($row['actual'] === null) {
                return null;
            }
            $values[] = BigDecimal::of($row['actual']);
            if ($row['reducer'] === 'ratio') {
                if ($row['numerator'] === null || $row['denominator'] === null || ! BigDecimal::of($row['denominator'])->isPositive()) {
                    return null;
                }
                $ratios++;
                $numerator = $numerator->plus($row['numerator']);
                $denominator = $denominator->plus($row['denominator']);
            }
        }

        if ($values === []) {
            return null;
        }
        if ($ratios > 0) {
            // Scalar percentages have no denominator and cannot be aggregated as ratios.
            return $ratios === count($values)
                ? (string) $numerator->multipliedBy(100)->dividedBy($denominator, 6, RoundingMode::HalfUp)
                : null;
        }
        $sum = BigDecimal::zero();
        foreach ($values as $value) {
            $sum = $sum->plus($value);
        }

        return (string) match (strtolower($method)) {
            'average' => $sum->dividedBy(count($values), 6, RoundingMode::HalfUp),
            'total', 'sum' => $sum->toScale(6, RoundingMode::HalfUp),
            default => $values[count($values) - 1]->toScale(6, RoundingMode::HalfUp),
        };
    }
}
