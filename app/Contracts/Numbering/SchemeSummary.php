<?php

namespace App\Contracts\Numbering;

/** One numbering rule as the settings screen shows it. */
final readonly class SchemeSummary
{
    /**
     * @param  array{today:array{date:string,year:?int,sequence:?int},calendar:array{date:string,year:?int,sequence:?int},fiscal:?array{date:string,year:?int,sequence:?int}}  $samples
     */
    public function __construct(
        public int $id,
        public string $documentType,
        public string $label,
        public string $pattern,
        public string $reset,
        public int $startAt,
        public ?int $legalEntityId,
        public ?string $legalEntityName,
        public bool $perEntity,
        public ?string $scopeLabel,
        public string $nextNumber,
        public int $nextSequence,
        public string $nextYearNumber,
        public bool $used,
        public bool $isDefault,
        public array $samples,
    ) {}
}
