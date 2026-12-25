<?php

namespace App\Contracts\Sales;

use App\Contracts\Learning\VerifiedTrainingSeatHold;
use JsonSerializable;
use LogicException;

final readonly class TrainingOrderReservation implements JsonSerializable
{
    public AcceptedOrderSnapshot $order;

    public string $seatReference;

    public string $state;

    public ?string $claimToken;

    public ?string $expiresAt;

    public function __construct(AcceptedOrderSnapshot $order, #[\SensitiveParameter] VerifiedTrainingSeatHold $hold)
    {
        $this->order = $order;
        $this->seatReference = $hold->reference;
        $this->state = $hold->state;
        $this->claimToken = $hold->claimToken;
        $this->expiresAt = $hold->expiresAt;
    }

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

    /** @return array<string,mixed> */
    public function __serialize(): array
    {
        throw new LogicException('Private training reservation cannot be serialized.');
    }

    /** @param array<string,mixed> $data */
    public function __unserialize(#[\SensitiveParameter] array $data): void
    {
        throw new LogicException('Private training reservation cannot be serialized.');
    }
}
