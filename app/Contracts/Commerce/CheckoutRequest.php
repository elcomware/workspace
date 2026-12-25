<?php

namespace App\Contracts\Commerce;

use InvalidArgumentException;

/** Immutable checkout facts read from a server-owned accepted order. Amount is in whole XOF. */
final readonly class CheckoutRequest
{
    public string $reference;

    public int $amount;

    public string $currency;

    public function __construct(mixed $reference, mixed $amount, mixed $currency)
    {
        if (! is_string($reference) || preg_match('/\A[A-Za-z0-9_-]{8,128}\z/', $reference) !== 1 || ! is_int($amount) || $amount <= 0 || $amount > 9_007_199_254_740_991 || $currency !== 'XOF') {
            throw new InvalidArgumentException('Invalid hosted checkout facts.');
        }

        $this->reference = $reference;
        $this->amount = $amount;
        $this->currency = $currency;
    }
}
