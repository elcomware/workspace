<?php

namespace Modules\Strategy\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Strategy\Models\Indicator;
use Modules\Strategy\Models\IndicatorSourcePeriod;

/** Call under the same indicator row lock as source configuration. */
final class IndicatorMetricGuard
{
    /** @param array<string,mixed> $changes */
    public function ensureUnchanged(Indicator $indicator, array $changes, bool $objectiveMoved = false): void
    {
        $moved = $objectiveMoved || (array_key_exists('objective_id', $changes) && (string) $changes['objective_id'] !== (string) $indicator->objective_id);
        if ($moved && DB::table('b4w_company_metrics')->where('organization_id', $indicator->organization_id)->where('indicator_id', $indicator->id)->exists()) {
            throw ValidationException::withMessages(['unit' => __('This indicator is in a recorded company scorecard. Create a new indicator to move it.')]);
        }
        $changed = $objectiveMoved;
        foreach (['objective_id', 'unit', 'direction', 'cadence', 'method'] as $attribute) {
            if (array_key_exists($attribute, $changes) && (string) $changes[$attribute] !== (string) $indicator->getAttribute($attribute)) {
                $changed = true;
            }
        }
        if ($changed && IndicatorSourcePeriod::query()->where('organization_id', $indicator->organization_id)->where('indicator_id', $indicator->id)->exists()) {
            throw ValidationException::withMessages(['unit' => __('This indicator has a reporting source. Create a new indicator to change its measurement.')]);
        }
    }
}
