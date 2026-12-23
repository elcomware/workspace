<?php

namespace Modules\Integrations\Services\Google;

use LogicException;

/** Private transient worker credential; never serialize or project it. */
final readonly class PersonalCalendarCreateAuthorization
{
    public function __construct(#[\SensitiveParameter] private string $access, #[\SensitiveParameter] private string $binding) {}

    public function access(): string
    {
        return $this->access;
    }

    public function binding(): string
    {
        return $this->binding;
    }

    public function __serialize(): never
    {
        throw new LogicException('Calendar credentials cannot be serialized.');
    }

    /** @return array<string, never> */
    public function __debugInfo(): array
    {
        return [];
    }
}
