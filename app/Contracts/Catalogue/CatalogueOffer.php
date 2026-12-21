<?php

namespace App\Contracts\Catalogue;

/** One sellable offer and the price in effect today. */
final readonly class CatalogueOffer
{
    public function __construct(
        public int $id,
        public string $code,
        public string $name,
        /** Decimal string, "0.0000" when the offer has no current price. */
        public string $priceAmount,
        public ?string $priceCurrency,
    ) {}
}
