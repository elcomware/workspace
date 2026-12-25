<?php

namespace Modules\Portal\Services;

use App\Contracts\Catalogue\FulfilmentKind;
use App\Models\Organization;
use App\Models\User;

/** Retained file-grant metadata; never a current access or settlement assertion. */
final class CommerceBuyerDownloads
{
    public function __construct(private readonly CommerceBuyerGrantDirectory $directory) {}

    /** @return array{downloads:list<array<string,mixed>>,hasMore:bool} */
    public function page(Organization $organization, User $buyer, int $page): array
    {
        $result = $this->directory->page($organization, $buyer, $page, [FulfilmentKind::Software, FulfilmentKind::Template]);
        $downloads = [];
        foreach ($result['records'] as $record) {
            $order = $record->order;
            $grant = $record->grant;
            $release = $grant->delivery['release'] ?? null;
            if (! is_array($release) || ! is_string($release['label'] ?? null) || ! is_int($release['revision'] ?? null)) {
                continue;
            }
            $downloads[] = ['id' => $grant->id, 'titleEn' => $order->titleEn, 'titleFr' => $order->titleFr,
                'reference' => $order->reference, 'fulfilment' => $order->fulfilment, 'label' => $release['label'], 'revision' => $release['revision'],
                'startsAt' => $grant->starts_at->toISOString(), 'expiresAt' => $grant->expires_at?->toISOString(), 'issuedAt' => $grant->issued_at->toISOString()];
        }

        return ['downloads' => $downloads, 'hasMore' => $result['hasMore']];
    }
}
