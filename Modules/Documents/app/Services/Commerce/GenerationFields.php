<?php

namespace Modules\Documents\Services\Commerce;

/** Private canonical input facts. Never use as a public presentation DTO. */
interface GenerationFields
{
    /** @return array<string, string> */
    public function facts(): array;
}
