<?php

namespace Modules\Finance\Services;

use Illuminate\Validation\ValidationException;

/** Settlement amounts are positive exact decimals within the stored NUMERIC(20,4) range. */
final class SettlementAmount
{
    /** @return numeric-string */
    public static function positive(string|int|float $value): string
    {
        // Legacy internal callers still pass numeric scalars; never perform float arithmetic.
        $text = (string) $value;
        if (! is_numeric($text) || ! preg_match('/^[0-9]{1,16}(?:\.[0-9]{1,4})?$/D', $text)) {
            throw ValidationException::withMessages(['amount' => __('Use a positive amount with at most four decimal places.')]);
        }
        $exact = bcadd($text, '0', Money::SCALE);
        if (! Money::isPositive($exact)) {
            throw ValidationException::withMessages(['amount' => __('The amount must be positive.')]);
        }

        return $exact;
    }
}
