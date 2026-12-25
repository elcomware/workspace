<?php

namespace App\Contracts\Commerce;

use App\Contracts\Catalogue\FulfilmentKind;
use JsonSerializable;
use LogicException;

/** Private, short-lived in-process current access pin; not a token or persistent permission. */
final readonly class PrivateDigitalDeliveryWitness implements JsonSerializable
{
    public function __construct(
        public int $organizationId,
        public int $buyerUserId,
        public int $orderId,
        public int $lineId,
        public int $grantId,
        public int $generation,
        public DigitalRelease $release,
        public FulfilmentKind $fulfilment,
    ) {}

    public function matches(self $other): bool
    {
        return $this->organizationId === $other->organizationId && $this->buyerUserId === $other->buyerUserId
            && $this->orderId === $other->orderId && $this->lineId === $other->lineId
            && $this->grantId === $other->grantId && $this->generation === $other->generation
            && $this->fulfilment === $other->fulfilment && get_object_vars($this->release) === get_object_vars($other->release);
    }

    /** @return array{} */
    public function jsonSerialize(): array
    {
        return [];
    }

    /** @return never */
    public function __serialize(): array
    {
        throw new LogicException('Private delivery witnesses cannot be serialized.');
    }

    /** @return array{} */
    public function __debugInfo(): array
    {
        return [];
    }
}
