<?php

namespace Modules\Strategy\Services;

use Illuminate\Validation\ValidationException;
use Modules\Strategy\Models\Indicator;
use Modules\Strategy\Models\IndicatorSourcePeriod;
use Modules\Strategy\Models\Measurement;

/** Preserve one interpretable measure for the entire annual objective. Indicator lock required. */
final class IndicatorSourceCompatibility
{
    /** @return array<string,list<string>> */
    public static function options(Indicator $indicator): array
    {
        $options = match (strtolower($indicator->method)) {
            'average' => ['manual' => ['average'], 'contribution' => ['single']],
            'total', 'sum' => ['manual' => ['sum'], 'contribution' => ['single', 'sum']],
            default => ['manual' => ['latest'], 'key_result' => ['latest'], 'contribution' => ['single']],
        };
        if ($indicator->unit === '%') {
            $options['contribution'][] = 'ratio';
        }

        return $options;
    }

    /** @param list<array{start:string,end:string,reducer:string,source:string}> $rows
     * @return array<string,list<string>>
     */
    public static function available(Indicator $indicator, int $year, array $rows): array
    {
        $ratio = $scalar = false;
        foreach ($rows as $row) {
            if ((int) substr($row['end'], 0, 4) !== $year) {
                continue;
            }
            if ($row['reducer'] === 'ratio') {
                $ratio = true;
            } else {
                $scalar = true;
            }
        }
        if ($ratio) {
            return $scalar ? [] : ['contribution' => ['ratio']];
        }
        $options = self::options($indicator);
        if ($scalar && isset($options['contribution'])) {
            $options['contribution'] = array_values(array_filter($options['contribution'], static fn (string $reducer): bool => $reducer !== 'ratio'));
        }

        return $options;
    }

    public static function assertCompatible(Indicator $indicator, string $year, string $source, string $reducer): void
    {
        if (! in_array($reducer, self::options($indicator)[$source] ?? [], true)) {
            self::invalid('Choose a source calculation compatible with this indicator.');
        }
        $periods = IndicatorSourcePeriod::query()->where('organization_id', $indicator->organization_id)
            ->where('indicator_id', $indicator->id)->whereDate('period_start', '>=', $year.'-01-01')->whereDate('period_end', '<=', $year.'-12-31');
        if ($reducer === 'ratio') {
            if ($periods->where('reducer', '<>', 'ratio')->exists()
                || Measurement::query()->where('organization_id', $indicator->organization_id)->where('indicator_id', $indicator->id)
                    ->whereDate('period_end', '>=', $year.'-01-01')->whereDate('period_end', '<=', $year.'-12-31')->exists()) {
                self::invalid('Ratio results need a separate indicator from scalar readings.');
            }
        } elseif ($periods->where('reducer', 'ratio')->exists()) {
            self::invalid('Ratio results need a separate indicator from scalar readings.');
        }
    }

    private static function invalid(string $message): never
    {
        throw ValidationException::withMessages(['source' => __($message)]);
    }
}
