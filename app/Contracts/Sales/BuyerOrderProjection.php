<?php

namespace App\Contracts\Sales;

/** In-process match for a verified consumed intent, not a public order identifier or access assertion. */
final readonly class BuyerOrderProjection
{
    public function __construct(public int $lineId, public BuyerOrderSummary $summary) {}
}
