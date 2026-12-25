<?php

namespace App\Contracts\Commerce;

/** Previously reviewed label and immutable version; current eligibility is checked separately. */
final readonly class DigitalReleaseChoice
{
    public function __construct(public int $id, public string $label, public int $revision) {}
}
