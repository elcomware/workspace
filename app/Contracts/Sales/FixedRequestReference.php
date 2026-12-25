<?php

namespace App\Contracts\Sales;

/** A visitor's reference to a reviewable offer; never a price or acceptance authority. */
final readonly class FixedRequestReference
{
    public function __construct(public string $code, public string $version, public string $language) {}
}
