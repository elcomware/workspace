<?php

namespace Modules\Portal\Services\Commerce\Lifecycle;

use InvalidArgumentException;

/** Pure value over already validated current hold facts; never a persisted event consumer or authority. */
final readonly class EntitlementRestrictions
{
    /** @var list<string> */
    private array $activeHoldKeys;

    /** @param list<string> $activeHoldKeys */
    public function __construct(array $activeHoldKeys = [], public bool $revoked = false)
    {
        foreach ($activeHoldKeys as $key) {
            if (trim($key) === '') {
                throw new InvalidArgumentException('A hold must have a distinct source identity.');
            }
        }
        $this->activeHoldKeys = array_values(array_unique($activeHoldKeys));
    }

    public function activeHoldCount(): int
    {
        return count($this->activeHoldKeys);
    }

    public function withHold(string $key): self
    {
        return new self([...$this->activeHoldKeys, $key], $this->revoked);
    }

    public function withoutHold(string $key): self
    {
        return new self(array_values(array_filter($this->activeHoldKeys, static fn (string $active): bool => $active !== $key)), $this->revoked);
    }

    public function revoke(): self
    {
        return new self($this->activeHoldKeys, true);
    }
}
