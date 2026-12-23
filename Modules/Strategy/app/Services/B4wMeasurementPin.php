<?php

namespace Modules\Strategy\Services;

/** Exact current indicator definition stamp for a stale-editor check, not an authorization credential. */
final class B4wMeasurementPin
{
    /** @param array<string,mixed> $pin */
    public static function stamp(int $org, int $plan, int $year, array $pin): string
    {
        return hash('sha256', json_encode([
            'b4w-pin-v1', $org, $plan, $year, (string) $pin['indicator'], (string) $pin['objective'],
            (string) $pin['annual_plan_id'], $pin['label'], $pin['direction'], $pin['unit'],
            $pin['method'], (string) $pin['baseline'], (string) $pin['target'],
        ], JSON_THROW_ON_ERROR));
    }
}
