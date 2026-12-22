<?php

namespace App\Contracts\Sales;

final class NullPageEnquiryAttribution implements PageEnquiryAttribution
{
    public function contactSources(int $organizationId): ?array
    {
        return null;
    }
}
