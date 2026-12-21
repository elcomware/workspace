<?php

namespace App\Contracts\Delivery;

final class NullClientReviews implements ClientReviews
{
    /** @param list<int> $projects
     * @return array<int,int> */
    public function pending(int $organizationId, array $projects): array
    {
        return [];
    }

    /** @param list<int> $projects
     * @return array<int,list<array{title:string,url:string}>> */
    public function decisions(int $organizationId, array $projects): array
    {
        return [];
    }
}
