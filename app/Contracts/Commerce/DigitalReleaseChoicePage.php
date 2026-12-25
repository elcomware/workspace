<?php

namespace App\Contracts\Commerce;

final readonly class DigitalReleaseChoicePage
{
    /** @param list<DigitalReleaseChoice> $options */
    public function __construct(public array $options = [], public ?int $nextBeforeId = null) {}
}
