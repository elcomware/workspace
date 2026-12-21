<?php

namespace Modules\People\Actions;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Documents\LetterDrafts;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\People\Models\Application;
use Modules\People\Models\JobOffer;

final class IssueJobOffer
{
    public function __construct(
        private readonly LetterDrafts $letters,
        private readonly AuditTrail $audit,
    ) {}

    public function handle(Organization $organization, Membership $actor, Application $application, string $expiresOn, string $letterBody): JobOffer
    {
        if ($application->organization_id !== $organization->id) {
            abort(404);
        }

        return DB::transaction(function () use ($organization, $actor, $application, $expiresOn, $letterBody): JobOffer {
            $letterId = $this->letters->draft($organization, $actor, 'job_offer', 'Job Offer — '.$application->candidate->full_name, $letterBody);

            $offer = JobOffer::create([
                'organization_id' => $organization->id,
                'application_id' => $application->id,
                'letter_id' => $letterId,
                'issued_at' => now(),
                'expires_on' => Carbon::parse($expiresOn)->toDateString(),
                'accepted_at' => null,
                'status' => 'issued',
            ]);

            $this->audit->record($organization, $actor, 'people.job_offer.issued', 'job_offer', $offer->id, [
                'application_id' => $application->id,
            ]);

            return $offer;
        });
    }
}
