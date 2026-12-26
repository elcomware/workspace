<?php

namespace App\Contracts\Portal;

final readonly class ClientDocumentCursor
{
    public function __construct(public string $date, public ClientDocumentKind $kind, public int $id) {}

    /** @return array{string,string,int} */
    public function order(): array
    {
        return [$this->date, $this->kind->value, $this->id];
    }
}
