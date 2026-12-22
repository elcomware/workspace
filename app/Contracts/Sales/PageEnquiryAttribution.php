<?php

namespace App\Contracts\Sales;

use Illuminate\Container\Attributes\Bind;

#[Bind(NullPageEnquiryAttribution::class)]
interface PageEnquiryAttribution
{
    /** @return list<array{page:?string,enquiries:int,opportunities:int}>|null */
    public function contactSources(int $organizationId): ?array;
}
