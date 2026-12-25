<?php

namespace App\Contracts\Sales;

use Illuminate\Container\Attributes\Bind;

#[Bind(NullAcceptedOrderChoices::class)]
interface AcceptedOrderChoices
{
    /** @return list<AcceptedOrderChoice> Authorized caller, bounded accepted order search. */
    public function options(int $organizationId, string $search): array;

    /**
     * Authorized caller, bounded visible page.
     *
     * @param  list<int>  $ids
     * @return array<int, AcceptedOrderChoice>
     */
    public function byIds(int $organizationId, array $ids): array;
}
