<?php

namespace Modules\Finance\Services;

/** Verified current line identities, no bank statement narrative or private payer data. */
final readonly class ManualReceiptSource
{
    public function __construct(
        public string $binding,
        public int $bankLineId,
        public int $receivableLineId,
        public int $receivableAccountId,
        public string $bookedOn,
    ) {}
}
