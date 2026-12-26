<?php

namespace Modules\Sales\Actions;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Marketing\CampaignDirectory;
use App\Contracts\Marketing\CampaignSummary;
use App\Contracts\Publishing\BriefQuestion;
use App\Contracts\Publishing\SiteContent;
use App\Contracts\Publishing\SiteSummary;
use App\Contracts\Sales\EnquirySubmissionConflict;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Sales\Models\Answer;
use Modules\Sales\Models\Contact;
use Modules\Sales\Models\Enquiry;

final class CaptureEnquiry
{
    public function __construct(
        private readonly AuditTrail $audit,
        private readonly AccessControl $access,
        private readonly SiteContent $siteContent,
        private readonly CampaignDirectory $campaigns,
    ) {}

    /**
     * @param  array{
     *     site_id: int|null,
     *     contact_id: int|null,
     *     campaign_id: int|null,
     *     sender: string,
     *     email: string|null,
     *     needs: string,
     *     answers: array<int, array{question_id: int, response: mixed}>,
     *     organisation?: string|null,
     *     phone?: string|null,
     *     channel?: string,
     *     owner_id?: int|null,
     *     next_action?: string|null,
     *     follow_up_on?: string|null,
     *     brief?: array<string, mixed>|null,
     *     attribution?: array<string, mixed>|null,
     *     public_submission?: array{id: string, digest: string},
     *     fixed_request?: array{snapshot: array<string, int|string|null>, language: string},
     * }  $data
     */
    public function handle(Organization $organization, ?Membership $actor, array $data): Enquiry
    {
        if ($data['site_id'] !== null && ! in_array($data['site_id'], array_map(static fn (SiteSummary $site): int => $site->id, $this->siteContent->sites($organization->id)), true)) {
            throw ValidationException::withMessages([
                'site_id' => 'Selected site does not belong to this organisation.',
            ]);
        }

        if ($data['contact_id'] !== null && ! Contact::query()->where('organization_id', $organization->id)->whereKey($data['contact_id'])->exists()) {
            throw ValidationException::withMessages([
                'contact_id' => 'Selected contact does not belong to this organisation.',
            ]);
        }

        if ($data['campaign_id'] !== null && ! in_array($data['campaign_id'], array_map(static fn (CampaignSummary $c): int => $c->id, $this->campaigns->forOrganization($organization->id)), true)) {
            throw ValidationException::withMessages([
                'campaign_id' => 'Selected campaign does not belong to this organisation.',
            ]);
        }

        $questionIds = array_values(array_unique(array_map(
            static fn (array $answer): int => $answer['question_id'],
            $data['answers'],
        )));

        if ($questionIds !== []) {
            $known = array_map(static fn (BriefQuestion $q): int => $q->id, $this->siteContent->questions($organization->id));
            $validCount = count(array_intersect($questionIds, $known));

            if ($validCount !== count($questionIds)) {
                throw ValidationException::withMessages([
                    'answers' => 'One or more questionnaire questions do not belong to this organisation.',
                ]);
            }
        }

        $ownerId = $data['owner_id'] ?? null;
        if ($ownerId !== null && ! Membership::query()->where('organization_id', $organization->id)->whereKey($ownerId)->exists()) {
            throw ValidationException::withMessages([
                'owner_id' => 'Selected owner must belong to this organisation.',
            ]);
        }

        return DB::transaction(function () use ($organization, $actor, $data, $ownerId): Enquiry {
            if ($actor !== null) {
                $actor = $this->access->lockGlobalPermission($organization, $actor, 'sales.pipeline.view');
                $actor = $this->access->lockGlobalPermission($organization, $actor, 'sales.pipeline.create');
                if ($data['contact_id'] !== null) {
                    $actor = $this->access->lockGlobalPermission($organization, $actor, 'sales.contacts.view');
                }
            }
            $attributes = [
                'organization_id' => $organization->id,
                'site_id' => $data['site_id'],
                'contact_id' => $data['contact_id'],
                'campaign_id' => $data['campaign_id'],
                'sender' => trim($data['sender']),
                'email' => $data['email'] !== null && trim($data['email']) !== '' ? strtolower(trim($data['email'])) : null,
                'needs' => trim($data['needs']),
                'received_at' => now(),
                'status' => 'new',
                'organisation' => $data['organisation'] ?? null,
                'phone' => $data['phone'] ?? null,
                'channel' => $data['channel'] ?? 'email',
                'owner_id' => $ownerId,
                'next_action' => $data['next_action'] ?? null,
                'follow_up_on' => $data['follow_up_on'] ?? null,
                'brief' => $data['brief'] ?? null,
                'attribution' => $data['attribution'] ?? null,
            ];

            $submission = $actor === null ? ($data['public_submission'] ?? null) : null;
            if ($submission === null) {
                $enquiry = Enquiry::create($attributes);
            } else {
                // Unique tuple is the concurrent arbiter. Laravel's savepoint-aware firstOrCreate
                // recovers only when that tuple exists; unrelated integrity failures still bubble.
                $enquiry = Enquiry::query()->firstOrCreate(
                    ['organization_id' => $organization->id, 'public_request_id' => $submission['id']],
                    $attributes + ['public_request_digest' => $submission['digest']],
                );
                if (! $enquiry->wasRecentlyCreated) {
                    if ($enquiry->public_request_digest === null || ! hash_equals($enquiry->public_request_digest, $submission['digest'])) {
                        throw new EnquirySubmissionConflict;
                    }

                    return $enquiry;
                }
            }

            if ($submission !== null && isset($data['fixed_request'])) {
                DB::table('enquiry_fixed_requests')->insert([
                    'organization_id' => $organization->id,
                    'enquiry_id' => $enquiry->id,
                    'snapshot' => json_encode($data['fixed_request']['snapshot'], JSON_THROW_ON_ERROR),
                    'language' => $data['fixed_request']['language'],
                    'created_at' => now(),
                ]);
            }

            foreach ($data['answers'] as $answer) {
                Answer::query()->updateOrCreate(
                    [
                        'organization_id' => $organization->id,
                        'enquiry_id' => $enquiry->id,
                        'question_id' => $answer['question_id'],
                    ],
                    [
                        'response' => $answer['response'],
                    ],
                );
            }

            $this->audit->record(
                $organization,
                $actor,
                $actor instanceof Membership ? 'sales.enquiry.captured' : 'sales.enquiry.submitted_publicly',
                'enquiry',
                $enquiry->id,
                [
                    'campaign_id' => $enquiry->campaign_id,
                    'site_id' => $enquiry->site_id,
                    'answers_count' => count($data['answers']),
                ],
            );

            return $enquiry;
        });
    }
}
