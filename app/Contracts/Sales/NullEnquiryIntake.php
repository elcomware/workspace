<?php

namespace App\Contracts\Sales;

final class NullEnquiryIntake implements EnquiryIntake
{
    public function receive(string $organizationSlug, PublicEnquiry $enquiry): ?ReceivedEnquiry
    {
        return null;
    }
}
