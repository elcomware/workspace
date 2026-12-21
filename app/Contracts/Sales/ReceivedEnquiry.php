<?php

namespace App\Contracts\Sales;

final readonly class ReceivedEnquiry
{
    public function __construct(
        public int $id,
        public string $status,
    ) {}
}
