<?php

namespace App\Contracts\Catalogue;

/** Immutable reviewed commercial access policy; deliberately not a grant or settlement. */
final readonly class DigitalAccessWindow
{
    public function __construct(public string $startBasis, public ?int $durationDays, public bool $nonExpiring) {}

    public function validFor(FulfilmentKind $kind, ?int $premiumDays): bool
    {
        if ($this->startBasis !== 'verified_settlement' || $kind === FulfilmentKind::Service) {
            return false;
        }
        if ($this->nonExpiring) {
            return $this->durationDays === null && in_array($kind, [FulfilmentKind::Software, FulfilmentKind::Template], true);
        }

        return $this->durationDays !== null && $this->durationDays >= 1 && $this->durationDays <= 3660
            && ($kind !== FulfilmentKind::Premium || $this->durationDays === $premiumDays);
    }

    /** @return array{version:int,startBasis:string,durationDays:?int,nonExpiring:bool} */
    public function facts(): array
    {
        return ['version' => 1, 'startBasis' => $this->startBasis, 'durationDays' => $this->durationDays, 'nonExpiring' => $this->nonExpiring];
    }

    public static function read(mixed $facts, FulfilmentKind $kind, ?int $premiumDays): ?self
    {
        if (! is_array($facts) || count($facts) !== 4 || ($facts['version'] ?? null) !== 1
            || ! is_string($facts['startBasis'] ?? null) || ! is_bool($facts['nonExpiring'] ?? null)
            || ! array_key_exists('durationDays', $facts) || ($facts['durationDays'] !== null && ! is_int($facts['durationDays']))) {
            return null;
        }
        $window = new self($facts['startBasis'], $facts['durationDays'], $facts['nonExpiring']);

        return $window->validFor($kind, $premiumDays) ? $window : null;
    }
}
