<?php

namespace App\Contracts\Jurisdictions;

/**
 * One account from a jurisdiction's chart of accounts.
 */
final readonly class PackAccount
{
    public function __construct(
        public string $code,
        public string $nameFr,
        public ?string $nameEn,
        public int $class,
        public string $category,
        public string $normalSide,
        public ?string $parentCode,
        public bool $postable,
        public ?string $role,
        public ?string $section,
    ) {}
}
