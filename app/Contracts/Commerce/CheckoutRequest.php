<?php

namespace App\Contracts\Commerce;

use InvalidArgumentException;

/**
 * Immutable, server-owned accepted order facts. The amount is an exact integer
 * in the currency's minor unit. The approved order policy determines currency
 * eligibility and precision; this DTO checks only shape and a safe integer bound.
 */
final readonly class CheckoutRequest
{
    public const int MAX_AMOUNT_MINOR = 9_007_199_254_740_991;

    public string $reference;

    public int $amountMinor;

    public string $currency;

    public function __construct(mixed $reference, mixed $amountMinor, mixed $currency)
    {
        if (! is_string($reference) || preg_match('/\A[A-Za-z0-9_-]{8,128}\z/', $reference) !== 1 || ! is_int($amountMinor) || $amountMinor <= 0 || $amountMinor > self::MAX_AMOUNT_MINOR || ! is_string($currency) || preg_match('/\A[A-Z]{3}\z/', $currency) !== 1) {
            throw new InvalidArgumentException('Invalid hosted checkout facts.');
        }

        $this->reference = $reference;
        $this->amountMinor = $amountMinor;
        $this->currency = $currency;
    }
}
