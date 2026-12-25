<?php

namespace Modules\Finance\Services;

use App\Contracts\Finance\ProviderClearingPolicySnapshot;
use JsonSerializable;
use LogicException;

/** Configuration/date eligibility only. Never an actual provider capture or payment. */
final readonly class ProviderCapturePolicyWindow implements JsonSerializable
{
    public function __construct(
        public ProviderClearingPolicySnapshot $policy,
        public string $postingDate,
        public string $possibleCaptureFrom,
        public string $observedAt,
        public ?string $providerCapturedAt,
        public string $timingBasis,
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
        throw new LogicException('Internal capture policy window is not serializable.');
    }

    /** @param array<string,mixed> $data */
    public function __unserialize(array $data): void
    {
        throw new LogicException('Internal capture policy window is not serializable.');
    }
}
