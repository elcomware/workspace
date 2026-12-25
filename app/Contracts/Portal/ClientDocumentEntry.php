<?php

namespace App\Contracts\Portal;

/** Metadata only, never attachment bytes or unchecked private storage links. */
final readonly class ClientDocumentEntry
{
    public function __construct(public ClientDocumentKind $kind, public int $id, public string $date, public string $title, public ?string $reference, public string $state, public ?string $locale, public string $viewUrl, public ?string $downloadUrl = null, public ?string $previewUrl = null) {}

    /** @return array{string,string,int} */
    public function order(): array
    {
        return [$this->date, $this->kind->value, $this->id];
    }
}
