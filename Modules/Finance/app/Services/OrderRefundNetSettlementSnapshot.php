<?php

namespace Modules\Finance\Services;

/** Exact verified historical inflow, actual returned outflow and net. Not a collectible balance or credit note. */
final readonly class OrderRefundNetSettlementSnapshot
{
    /** @param list<array{receiptId:int,gross:string,returned:string,net:string}> $sources */
    public function __construct(public int $organizationId, public int $orderId, public int $invoiceId, public string $currency, public int $minorUnits, public string $orderTotal, public string $grossReceived, public string $verifiedReturned, public string $netReceived, public array $sources) {}
}
