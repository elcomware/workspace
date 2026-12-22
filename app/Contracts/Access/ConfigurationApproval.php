<?php

namespace App\Contracts\Access;

final readonly class ConfigurationApproval
{
    public const string PURPOSE = 'financial_configuration';

    public function __construct(
        public string $binding,
        public int $authorUserId,
    ) {}
}
