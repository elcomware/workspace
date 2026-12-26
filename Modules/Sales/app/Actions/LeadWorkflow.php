<?php

namespace Modules\Sales\Actions;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Access\MemberDirectory;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Sales\Models\Account;
use Modules\Sales\Models\Activity;
use Modules\Sales\Models\Contact;
use Modules\Sales\Models\Enquiry;
use Modules\Sales\Models\FollowUp;
use Modules\Sales\Models\Opportunity;
use Modules\Sales\Models\PipelineStage;
use Modules\Sales\Models\Proposal;

/**
 * The office pipeline treats an unconverted enquiry and an opportunity as one
 * "lead" (keys "e12" and "o5"). These operations work on either kind.
 */
final class LeadWorkflow
{
    public const array STAGES = ['New', 'Discovery', 'Proposal', 'Won', 'Lost'];

    public const array CLOSURE_REASONS = [
        'not_fit' => 'Our decline / not a fit',
        'client_declined' => 'Client declined',
        'withdrawn' => 'Withdrawn or no response',
        'other' => 'Duplicate / other',
    ];

    public function __construct(
        private readonly EnsureDefaultPipeline $ensurePipeline,
        private readonly ConvertEnquiryToOpportunity $convert,
        private readonly MoveOpportunityStage $moveStage,
        private readonly CreateProposal $createProposal,
        private readonly MemberDirectory $members,
        private readonly AuditTrail $audit,
    ) {}

    public function resolve(Organization $organization, string $key): Enquiry|Opportunity
    {
        $id = (int) substr($key, 1);
        $lead = match ($key[0] ?? '') {
            'e' => Enquiry::query()->where('organization_id', $organization->id)->whereKey($id)->first(),
            'o' => Opportunity::query()->where('organization_id', $organization->id)->whereKey($id)->first(),
            default => null,
        };
        abort_if($lead === null, 404);

        // A converted enquiry is represented by its opportunity.
        if ($lead instanceof Enquiry && $lead->opportunity()->exists()) {
            $opportunity = $lead->opportunity()->first();
            abort_unless($opportunity instanceof Opportunity, 404);

            return $opportunity;
        }

        return $lead;
    }

    /** Find the pipeline stage for a lane, adding it at the end of the pipeline when missing. */
    public function stageFor(Organization $organization, string $lane): PipelineStage
    {
        $pipeline = $this->ensurePipeline->handle($organization);
        $stage = PipelineStage::query()
            ->where('organization_id', $organization->id)
            ->where('pipeline_id', $pipeline->id)
            ->whereRaw('LOWER(name) = ?', [strtolower($lane)])
            ->first();
        if ($stage instanceof PipelineStage) {
            return $stage;
        }

        $min = PipelineStage::query()->where('organization_id', $organization->id)->where('pipeline_id', $pipeline->id)->min('position');
        $max = PipelineStage::query()->where('organization_id', $organization->id)->where('pipeline_id', $pipeline->id)->max('position');
        $position = $lane === 'New' ? (is_numeric($min) ? (int) $min - 1 : 0) : (is_numeric($max) ? (int) $max + 1 : 0);

        return PipelineStage::create([
            'organization_id' => $organization->id,
            'pipeline_id' => $pipeline->id,
            'name' => $lane,
            'position' => $position,
            'probability' => match ($lane) {
                'New' => '10.0000',
                'Discovery' => '30.0000',
                'Proposal' => '60.0000',
                'Won' => '100.0000',
                default => '0.0000',
            },
        ]);
    }

    public function log(Organization $organization, ?Membership $actor, Enquiry|Opportunity $lead, string $kind, string $body, ?string $author = null): Activity
    {
        $name = $author ?? ($actor !== null ? ($this->members->displayNames($organization->id)[$actor->id] ?? $actor->user->name) : 'Team');

        return Activity::create([
            'organization_id' => $organization->id,
            'enquiry_id' => $lead instanceof Enquiry ? $lead->id : null,
            'opportunity_id' => $lead instanceof Opportunity ? $lead->id : null,
            'author_id' => $actor?->id,
            'author_name' => $name,
            'kind' => $kind,
            'body' => $body,
        ]);
    }

    /** Move a lead to a lane. An enquiry moved past New becomes an opportunity. */
    public function moveTo(Organization $organization, Membership $actor, Enquiry|Opportunity $lead, string $lane): Enquiry|Opportunity
    {
        if (! in_array($lane, self::STAGES, true)) {
            throw ValidationException::withMessages(['stage' => 'Choose a pipeline stage.']);
        }
        if ($lane === 'Won') {
            throw ValidationException::withMessages(['stage' => 'Accept a shared proposal to move an enquiry to Won.']);
        }

        if ($lead instanceof Enquiry) {
            if ($lane === 'New' || $lane === 'Lost') {
                $status = $lane === 'New' ? 'new' : 'lost';
                if ($lead->status !== $status) {
                    $lead->forceFill(['status' => $status])->save();
                    $this->log($organization, $actor, $lead, 'Stage', $lane === 'New' ? 'Reopened the enquiry.' : 'Moved to Lost.');
                }

                return $lead;
            }

            return $this->convert->handle($organization, $actor, $lead, [
                'account_id' => null,
                'account_name' => $lead->organisation !== null && trim($lead->organisation) !== '' ? $lead->organisation : null,
                'stage_id' => $this->stageFor($organization, $lane)->id,
                'owner_id' => $lead->owner_id,
                'title' => null,
                'outputs' => null,
                'forecast' => '0',
                'currency' => null,
                'expected_close' => null,
            ]);
        }

        $current = PipelineStage::query()->where('organization_id', $organization->id)->whereKey($lead->stage_id)->value('name');
        if (is_string($current) && strcasecmp($current, 'Won') === 0) {
            throw ValidationException::withMessages(['stage' => 'This enquiry is already won.']);
        }

        return $this->moveStage->handle($organization, $actor, $lead, $this->stageFor($organization, $lane)->id);
    }

    /** Close an undecided lead without altering its proposal or contract. */
    public function close(Organization $organization, Membership $actor, Enquiry|Opportunity $lead, string $reason, ?string $note): void
    {
        DB::transaction(function () use ($organization, $actor, $lead, $reason, $note): void {
            $locked = ($lead instanceof Enquiry ? Enquiry::query() : Opportunity::query())
                ->where('organization_id', $organization->id)->whereKey($lead->id)->lockForUpdate()->firstOrFail();
            $from = $locked instanceof Enquiry
                ? ($locked->status === 'new' ? 'New' : 'Lost')
                : PipelineStage::query()->where('organization_id', $organization->id)->whereKey($locked->stage_id)->value('name');
            if (! in_array($from, ['New', 'Discovery', 'Proposal'], true)) {
                throw ValidationException::withMessages(['stage' => 'Only open enquiries can be closed.']);
            }

            $this->moveTo($organization, $actor, $locked, 'Lost');
            if ($locked instanceof Enquiry) {
                $locked->forceFill(['next_action' => null, 'follow_up_on' => null])->save();
            } else {
                FollowUp::query()->where('organization_id', $organization->id)
                    ->where('opportunity_id', $locked->id)->whereNull('completed_at')
                    ->update(['completed_at' => now(), 'outcome' => 'Closed with enquiry', 'updated_at' => now()]);
            }
            $this->log($organization, $actor, $locked, 'Closure', 'Closed from '.$from.' · '.self::CLOSURE_REASONS[$reason].($note ? "\n".$note : ''));
            $this->audit->record($organization, $actor, 'sales.lead.closed', $locked instanceof Enquiry ? 'enquiry' : 'opportunity', $locked->id, [
                'from_stage' => $from,
                'reason' => $reason,
            ]);
        });
    }

    /** Stage, owner, next action and follow-up date, as saved from the lead's Next step panel. */
    public function saveNextStep(Organization $organization, Membership $actor, Enquiry|Opportunity $lead, string $lane, int $ownerId, ?string $nextAction, ?string $followUp): Enquiry|Opportunity
    {
        if (! Membership::query()->where('organization_id', $organization->id)->whereKey($ownerId)->exists()) {
            throw ValidationException::withMessages(['owner_id' => 'Selected owner must belong to this organisation.']);
        }

        return DB::transaction(function () use ($organization, $actor, $lead, $lane, $ownerId, $nextAction, $followUp): Enquiry|Opportunity {
            $lead = $this->moveTo($organization, $actor, $lead, $lane);

            if ($lead instanceof Enquiry) {
                $lead->forceFill([
                    'owner_id' => $ownerId,
                    'next_action' => $nextAction,
                    'follow_up_on' => $followUp,
                ])->save();
            } else {
                $lead->forceFill(['owner_id' => $ownerId])->save();
                $this->scheduleFollowUp($organization, $lead, $ownerId, $nextAction, $followUp);
            }

            $names = $this->members->displayNames($organization->id);
            $this->log($organization, $actor, $lead, 'Next step', implode(' · ', array_filter([$lane, $names[$ownerId] ?? null, $nextAction, $followUp])));
            $this->audit->record($organization, $actor, 'sales.lead.next_step', $lead instanceof Enquiry ? 'enquiry' : 'opportunity', $lead->id, ['stage' => $lane, 'owner_id' => $ownerId]);

            return $lead;
        });
    }

    /** Replace the open follow-up of an opportunity (or add one). */
    public function scheduleFollowUp(Organization $organization, Opportunity $opportunity, int $ownerId, ?string $subject, ?string $due): void
    {
        $open = FollowUp::query()
            ->where('organization_id', $organization->id)
            ->where('opportunity_id', $opportunity->id)
            ->whereNull('completed_at')
            ->orderBy('due_at')
            ->first();

        if (($subject === null || $subject === '') && ($due === null || $due === '')) {
            return;
        }

        $values = [
            'assigned_to' => $ownerId,
            'subject' => $subject !== null && $subject !== '' ? $subject : 'Follow up',
            'due_at' => Carbon::parse($due !== null && $due !== '' ? $due : now()->addDay()->toDateString())->setTime(9, 0),
        ];

        if ($open instanceof FollowUp) {
            $open->forceFill($values)->save();
        } else {
            FollowUp::create([
                'organization_id' => $organization->id,
                'opportunity_id' => $opportunity->id,
                ...$values,
                'outcome' => null,
                'completed_at' => null,
            ]);
        }
    }

    /**
     * Contact and brief, as edited in the enquiry form.
     *
     * @param  array{name: string, organisation: string|null, channel: string, contact: string, objective: string, owner_id: int, brief: array<string, mixed>}  $data
     */
    public function updateBrief(Organization $organization, Membership $actor, Enquiry|Opportunity $lead, array $data): void
    {
        if (! Membership::query()->where('organization_id', $organization->id)->whereKey($data['owner_id'])->exists()) {
            throw ValidationException::withMessages(['owner_id' => 'Selected owner must belong to this organisation.']);
        }
        $email = $data['channel'] === 'email' ? strtolower($data['contact']) : null;
        $phone = $data['channel'] === 'email' ? null : $data['contact'];

        DB::transaction(function () use ($organization, $actor, $lead, $data, $email, $phone): void {
            if ($lead instanceof Enquiry) {
                $lead->forceFill([
                    'sender' => $data['name'],
                    'organisation' => $data['organisation'],
                    'channel' => $data['channel'],
                    'email' => $email,
                    'phone' => $phone,
                    'needs' => $data['objective'],
                    'owner_id' => $data['owner_id'],
                    'brief' => $data['brief'],
                ])->save();
            } else {
                $lead->forceFill([
                    'needs' => $data['objective'],
                    'owner_id' => $data['owner_id'],
                    'brief' => $data['brief'],
                ])->save();
                $contact = $lead->contact_id !== null ? Contact::query()->where('organization_id', $organization->id)->whereKey($lead->contact_id)->first() : null;
                if ($contact instanceof Contact) {
                    $contact->forceFill(['name' => $data['name'], 'email' => $email ?? $contact->email, 'phone' => $phone ?? $contact->phone])->save();
                }
                $org = $data['organisation'];
                if ($org !== null && trim($org) !== '') {
                    Account::query()->where('organization_id', $organization->id)->whereKey($lead->account_id)->update(['name' => trim($org), 'updated_at' => now()]);
                }
                if ($lead->enquiry_id !== null) {
                    Enquiry::query()->where('organization_id', $organization->id)->whereKey($lead->enquiry_id)->update([
                        'sender' => $data['name'],
                        'channel' => $data['channel'],
                        'email' => $email,
                        'phone' => $phone,
                        'updated_at' => now(),
                    ]);
                }
            }
            $this->log($organization, $actor, $lead, 'Note', 'Updated contact and brief.');
        });
    }

    /**
     * Save a proposal revision for a lead. An enquiry is converted first.
     *
     * @param  array{title: string, expires_on: string, terms: string, share: bool, reference: string|null, lines: array<int, array{offer_id: int|null, description: string|null, quantity: string|float|int, unit_price: string|float|int|null, tax_rate: string|float|int}>}  $data
     */
    public function saveProposal(Organization $organization, Membership $actor, Enquiry|Opportunity $lead, array $data): Proposal
    {
        return DB::transaction(function () use ($organization, $actor, $lead, $data): Proposal {
            if ($lead instanceof Enquiry ? $lead->status === 'lost' : $this->isLost($organization, $lead)) {
                throw ValidationException::withMessages(['proposal' => 'Reopen the enquiry before preparing a proposal.']);
            }
            if ($lead instanceof Enquiry) {
                $lead = $this->moveTo($organization, $actor, $lead, 'Proposal');
            }
            /** @var Opportunity $opportunity */
            $opportunity = $lead;

            if (Proposal::query()->where('organization_id', $organization->id)->where('opportunity_id', $opportunity->id)->where('status', 'accepted')->exists()) {
                throw ValidationException::withMessages(['proposal' => 'This enquiry already has an accepted proposal.']);
            }

            // A new proposal is numbered by the numbering service; a typed reference only revises an existing proposal.
            $proposal = $this->createProposal->handle($organization, $actor, $opportunity, [
                'reference' => $data['reference'],
                'currency' => $opportunity->currency !== '' ? $opportunity->currency : $organization->currency,
                'status' => $data['share'] ? 'sent' : 'draft',
                'expires_on' => $data['expires_on'],
                'terms' => $data['terms'],
                'title' => $data['title'],
                'lines' => $data['lines'],
            ], requireExistingReference: true);

            // Earlier open revisions of the same reference are replaced by this one.
            Proposal::query()
                ->where('organization_id', $organization->id)
                ->where('reference', $proposal->reference)
                ->where('opportunity_id', $opportunity->id)
                ->where('id', '!=', $proposal->id)
                ->whereIn('status', ['draft', 'sent', 'shared'])
                ->update(['status' => 'superseded', 'updated_at' => now()]);

            $total = $proposal->lines()->get()->sum(fn ($l): float => (float) $l->quantity * (float) $l->unit_price * (1 + (float) $l->tax_rate / 100));
            $this->moveIfEarlier($organization, $actor, $opportunity, 'Proposal');
            $this->log($organization, $actor, $opportunity, 'Proposal', ($data['share'] ? 'Proposal shared for review' : 'Proposal saved').' · '.$proposal->reference.' r'.$proposal->revision.' · '.($proposal->title ?? $opportunity->title).' · '.number_format($total, 0, '.', ' ').' '.$proposal->currency);
            if ($data['share']) {
                $this->scheduleFollowUp($organization, $opportunity, $opportunity->owner_id, 'Follow up on proposal '.$proposal->reference, now()->addDays(3)->toDateString());
            }

            return $proposal;
        });
    }

    public function share(Organization $organization, Membership $actor, Proposal $proposal): void
    {
        DB::transaction(function () use ($organization, $actor, $proposal): void {
            $proposal = Proposal::where('organization_id', $organization->id)->whereKey($proposal->id)->lockForUpdate()->firstOrFail();
            if ($proposal->status !== 'draft' || $proposal->expires_on->toDateString() < now()->toDateString()) {
                throw ValidationException::withMessages(['proposal' => 'Only a current draft proposal can be shared.']);
            }
            $opportunity = Opportunity::query()->where('organization_id', $organization->id)->whereKey($proposal->opportunity_id)->lockForUpdate()->firstOrFail();
            if ($this->isLost($organization, $opportunity)) {
                throw ValidationException::withMessages(['proposal' => 'Reopen the enquiry before sharing a proposal.']);
            }
            $proposal->forceFill(['status' => 'sent'])->save();
            $this->moveIfEarlier($organization, $actor, $opportunity, 'Proposal');
            $this->scheduleFollowUp($organization, $opportunity, $opportunity->owner_id, 'Follow up on proposal '.$proposal->reference, now()->addDays(3)->toDateString());
            $this->log($organization, $actor, $opportunity, 'Proposal', 'Proposal shared for review · '.$proposal->reference.' r'.$proposal->revision);
            $this->audit->record($organization, $actor, 'sales.proposal.shared', 'proposal', $proposal->id);
        });
    }

    public function decline(Organization $organization, Membership $actor, Proposal $proposal, ?string $reason): void
    {
        DB::transaction(function () use ($organization, $actor, $proposal, $reason): void {
            $proposal = Proposal::where('organization_id', $organization->id)->whereKey($proposal->id)->lockForUpdate()->firstOrFail();
            if (! in_array($proposal->status, ['sent', 'shared'], true)) {
                throw ValidationException::withMessages(['proposal' => 'Only a shared proposal can be declined.']);
            }
            $proposal->forceFill(['status' => 'rejected'])->save();
            $opportunity = Opportunity::query()->where('organization_id', $organization->id)->whereKey($proposal->opportunity_id)->lockForUpdate()->firstOrFail();
            if (! $this->isLost($organization, $opportunity)) {
                $this->moveStage->handle($organization, $actor, $opportunity, $this->stageFor($organization, 'Discovery')->id);
                $this->scheduleFollowUp($organization, $opportunity, $opportunity->owner_id, 'Review feedback and adjust the scope', now()->addDay()->toDateString());
            }
            $this->log($organization, $actor, $opportunity, 'Proposal', 'Proposal declined · '.$proposal->reference.' r'.$proposal->revision.($reason !== null && trim($reason) !== '' ? "\n".trim($reason) : ''));
            $this->audit->record($organization, $actor, 'sales.proposal.declined', 'proposal', $proposal->id);
        });
    }

    private function isLost(Organization $organization, Opportunity $opportunity): bool
    {
        return PipelineStage::query()->where('organization_id', $organization->id)->whereKey($opportunity->stage_id)->whereRaw('LOWER(name) = ?', ['lost'])->exists();
    }

    private function moveIfEarlier(Organization $organization, Membership $actor, Opportunity $opportunity, string $lane): void
    {
        $current = PipelineStage::query()->where('organization_id', $organization->id)->whereKey($opportunity->stage_id)->value('name');
        $order = array_flip(self::STAGES);
        $from = is_string($current) ? ($order[ucfirst(strtolower($current))] ?? 1) : 1;
        if ($from < $order[$lane]) {
            $this->moveStage->handle($organization, $actor, $opportunity, $this->stageFor($organization, $lane)->id);
        }
    }
}
