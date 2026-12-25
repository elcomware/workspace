<?php

namespace Modules\Portal\Services\Commerce;

/** A reservation is not a completed output, dispatch, download or retry authority. */
final readonly class GenerationReservation
{
    public function __construct(public int $id, public int $grantId) {}
}
