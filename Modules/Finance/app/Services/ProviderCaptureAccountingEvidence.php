<?php

namespace Modules\Finance\Services;

use App\Contracts\Commerce\VerifiedProviderCaptureProof;
use JsonSerializable;
use LogicException;

/** Internal new-posting eligibility witness; cannot be serialized or treated as proof of settlement. */
final readonly class ProviderCaptureAccountingEvidence implements JsonSerializable
{
    /** @param numeric-string $amount */
    public function __construct(
        #[\SensitiveParameter] public VerifiedProviderCaptureProof $proof,
        #[\SensitiveParameter] public ProviderCapturePolicyWindow $window,
        public int $receivableEntryId,
        public int $receivableLineId,
        public int $fiscalPeriodId,
        public string $amount,
    ) {}

    /** @return array{} */
    public function jsonSerialize(): array
    {
        return [];
    }

    /** @return array{} */
    public function __debugInfo(): array
    {
        return [];
    }

    /** @return array{} */
    public function __serialize(): array
    {
        throw new LogicException('Internal capture context is not serializable.');
    }

    /** @param array<string,mixed> $data */
    public function __unserialize(array $data): void
    {
        throw new LogicException('Internal capture context is not serializable.');
    }
}
