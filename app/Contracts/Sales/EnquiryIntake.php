<?php

namespace App\Contracts\Sales;

use Illuminate\Container\Attributes\Bind;

/**
 * Receives project briefs sent from the public website and records them as
 * sales enquiries for the organisation that runs the site.
 * Implemented by the Sales module.
 */
#[Bind(NullEnquiryIntake::class)]
interface EnquiryIntake
{
    /**
     * Returns null when the organisation does not exist or no module records enquiries.
     */
    public function receive(string $organizationSlug, PublicEnquiry $enquiry): ?ReceivedEnquiry;
}
