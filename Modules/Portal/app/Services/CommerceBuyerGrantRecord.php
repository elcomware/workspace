<?php

namespace Modules\Portal\Services;

use App\Contracts\Sales\BuyerOrderSummary;
use JsonSerializable;
use Modules\Portal\Models\CommerceEntitlementGrant;

/** Server-only retained exact order/grant pair; never a current access assertion or props. */
final readonly class CommerceBuyerGrantRecord implements JsonSerializable
{
    public function __construct(public BuyerOrderSummary $order, public CommerceEntitlementGrant $grant) {}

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
}
