<?php

namespace Modules\Sales\Services\Contracts;

use App\Contracts\Sales\EnquiryIntake;
use App\Contracts\Sales\PublicEnquiry;
use App\Contracts\Sales\ReceivedEnquiry;
use App\Models\Organization;
use Modules\Sales\Actions\CaptureEnquiry;

/**
 * Records project briefs from the public website as new sales enquiries.
 */
final class WebsiteEnquiryIntake implements EnquiryIntake
{
    public function __construct(private readonly CaptureEnquiry $capture) {}

    public function receive(string $organizationSlug, PublicEnquiry $enquiry): ?ReceivedEnquiry
    {
        $organization = Organization::query()->where('slug', $organizationSlug)->first();

        if (! $organization instanceof Organization) {
            return null;
        }

        $details = [];

        foreach ($enquiry->details as $label => $value) {
            if (trim($value) !== '') {
                $details[] = $label.': '.trim($value);
            }
        }

        $needs = trim($enquiry->needs);

        if ($details !== []) {
            $needs .= "\n\n".implode("\n", $details);
        }

        $record = $this->capture->handle($organization, null, [
            'site_id' => null,
            'contact_id' => null,
            'campaign_id' => null,
            'sender' => $enquiry->sender,
            'email' => $enquiry->email,
            'needs' => mb_substr($needs, 0, 10000),
            'answers' => [],
        ]);

        return new ReceivedEnquiry($record->id, $record->status);
    }
}
