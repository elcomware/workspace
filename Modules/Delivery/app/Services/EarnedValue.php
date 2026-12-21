<?php

namespace Modules\Delivery\Services;

final class EarnedValue
{
    /** @return array<string,float|null> */
    public static function metrics(float $budget, float $pv, float $ev, float $ac): array
    {
        $spi = $pv > 0 ? $ev / $pv : null;
        $enough = $budget > 0 && min($ev, $ac) >= $budget * 0.05;
        $cpi = $enough ? $ev / $ac : null;
        $eac = $cpi > 0 ? $budget / $cpi : null;

        return compact('budget', 'pv', 'ev', 'ac', 'spi', 'cpi', 'eac') + ['sv' => $ev - $pv, 'cv' => $ev - $ac, 'etc' => $eac === null ? null : $eac - $ac, 'vac' => $eac === null ? null : $budget - $eac];
    }
}
