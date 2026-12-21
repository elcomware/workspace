<?php

namespace App\Contracts\Delivery;

use Illuminate\Container\Attributes\Bind;

#[Bind(NullClientReviews::class)]
interface ClientReviews
{
    /** @param list<int> $projects
     * @return array<int,int> */
    public function pending(int $organizationId, array $projects): array;

    /** @param list<int> $projects
     * @return array<int,list<array{title:string,url:string}>> */
    public function decisions(int $organizationId, array $projects): array;
}
