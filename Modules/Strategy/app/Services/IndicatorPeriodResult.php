<?php

namespace Modules\Strategy\Services;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * One interpretation of a chronological authoritative series across a report range.
 * A reporting window cannot be split or counted twice across quarters.
 *
 * @phpstan-type Row array{start:string,end:string,actual:string|null,numerator:string|null,denominator:string|null,reducer:string,source?:string,scalar_sum?:string|null,scalar_count?:int}
 */
final class IndicatorPeriodResult
{
    /** @param list<Row> $series */
    public static function actual(array $series, string $method, string $start, string $end, string $asOf): ?string
    {
        return self::resolved($series, $method, $start, $end, $asOf)['actual'];
    }

    /** @param list<Row> $series
     * @return array{actual:string|null, selected:list<int>}
     */
    public static function resolved(array $series, string $method, string $start, string $end, string $asOf): array
    {
        $unknown = ['actual' => null, 'selected' => []];
        $selected = [];
        $values = [];
        $scalarRows = [];
        $numerator = BigDecimal::zero();
        $denominator = BigDecimal::zero();
        $ratios = 0;

        foreach ($series as $index => $row) {
            if ($row['end'] < $start || $row['start'] > $end || $row['start'] > $asOf) {
                continue;
            }
            if ($row['start'] < $start || $row['end'] > $end) {
                return $unknown;
            }
            // An unfinished window cannot make earlier closed windows unreported.
            if ($row['end'] > $asOf) {
                continue;
            }
            if ($row['actual'] === null) {
                return $unknown;
            }
            $values[] = BigDecimal::of($row['actual']);
            $selected[] = $index;
            $scalarRows[] = $row;
            if ($row['reducer'] === 'ratio') {
                if ($row['numerator'] === null || $row['denominator'] === null || ! BigDecimal::of($row['denominator'])->isPositive()) {
                    return $unknown;
                }
                $ratios++;
                $numerator = $numerator->plus($row['numerator']);
                $denominator = $denominator->plus($row['denominator']);
            }
        }

        if ($values === []) {
            return $unknown;
        }
        if ($ratios > 0) {
            // Scalar percentages have no denominator and cannot be aggregated as ratios.
            return $ratios === count($values)
                ? ['actual' => (string) $numerator->multipliedBy(100)->dividedBy($denominator, 6, RoundingMode::HalfUp), 'selected' => $selected]
                : $unknown;
        }
        $operation = strtolower($method);
        if (! in_array($operation, ['average', 'total', 'sum'], true)) {
            // Latest may use a single or latest snapshot, not a sum or average
            // masquerading as an individual observation.
            $last = $scalarRows[count($scalarRows) - 1];

            return in_array($last['reducer'], ['latest', 'single'], true)
                ? ['actual' => (string) $values[count($values) - 1]->toScale(6, RoundingMode::HalfUp), 'selected' => [$selected[count($selected) - 1]]]
                : $unknown;
        }

        $sum = BigDecimal::zero();
        $count = 0;
        foreach ($scalarRows as $row) {
            $samples = $row['scalar_count'] ?? 1;
            $rawSum = $row['scalar_sum'] ?? $row['actual'];
            if ($samples < 1 || ($row['source'] ?? 'manual') === 'key_result'
                || ($row['reducer'] === 'latest' && $samples !== 1)
                || ($operation === 'average' && $row['reducer'] === 'sum')
                || ($operation !== 'average' && $row['reducer'] === 'average')) {
                return $unknown;
            }
            $sum = $sum->plus($rawSum);
            $count += $samples;
        }

        return ['actual' => (string) ($operation === 'average'
            ? $sum->dividedBy($count, 6, RoundingMode::HalfUp)
            : $sum->toScale(6, RoundingMode::HalfUp)), 'selected' => $selected];
    }
}
