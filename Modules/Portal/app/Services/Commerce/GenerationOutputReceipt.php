<?php

namespace Modules\Portal\Services\Commerce;

/** Internal completed output metadata only. Not access or download permission. */
final readonly class GenerationOutputReceipt
{
    public function __construct(public int $id, public int $reservationId, public int $grantId) {}
}
