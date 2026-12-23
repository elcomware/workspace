<?php

namespace App\Contracts\Finance;

final readonly class ClientInvoice
{
    /**
     * @param  list<array{description:string,quantity:string,price:string,taxRate:string}>  $lines
     * @param  list<array{reference:string,paid:string,method:string,amount:float}>  $receipts
     */
    public function __construct(public string $id, public string $reference, public string $issued, public string $due, public string $currency, public ?float $amount, public ?float $balance, public string $status, public array $lines = [], public array $receipts = [], public string $amountState = 'legacy') {}
}
