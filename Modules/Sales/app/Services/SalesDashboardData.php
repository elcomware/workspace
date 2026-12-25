<?php

namespace Modules\Sales\Services;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\MemberDirectory;
use App\Contracts\Access\OrganizationContactDetails;
use App\Contracts\Catalogue\CatalogueOffer;
use App\Contracts\Catalogue\OfferCatalogue;
use App\Contracts\Catalogue\OfferPortfolio;
use App\Contracts\Delivery\ProjectIntake;
use App\Contracts\Marketing\CampaignDirectory;
use App\Contracts\Marketing\CampaignSummary;
use App\Contracts\Publishing\BriefQuestion;
use App\Contracts\Publishing\SiteContent;
use App\Contracts\Publishing\SiteSummary;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Sales\Actions\EnsureDefaultPipeline;
use Modules\Sales\Models\Account;
use Modules\Sales\Models\Activity;
use Modules\Sales\Models\Answer;
use Modules\Sales\Models\Contact;
use Modules\Sales\Models\Contract;
use Modules\Sales\Models\Enquiry;
use Modules\Sales\Models\FollowUp;
use Modules\Sales\Models\Opportunity;
use Modules\Sales\Models\PipelineStage;
use Modules\Sales\Models\Proposal;
use Modules\Sales\Models\ProposalLine;

/**
 * Builds the Sales page props in the shape of the v11 office: one "lead" per
 * open enquiry or opportunity, and one "quote" per proposal revision.
 */
final class SalesDashboardData
{
    public const array LANES = ['New', 'Discovery', 'Proposal', 'Won', 'Lost'];

    public function __construct(
        private readonly ProjectIntake $intake,
        private readonly OfferPortfolio $portfolio,
        private readonly EnsureDefaultPipeline $ensurePipeline,
        private readonly AccessControl $access,
        private readonly MemberDirectory $memberDirectory,
        private readonly OfferCatalogue $catalogue,
        private readonly CampaignDirectory $campaignDirectory,
        private readonly SiteContent $siteContent,
        private readonly OrganizationContactDetails $contactDetails,
    ) {}

    /** Lane of an opportunity stage, matched on its name. */
    public static function lane(string $stageName): string
    {
        foreach (self::LANES as $lane) {
            if (strcasecmp($lane, trim($stageName)) === 0) {
                return $lane;
            }
        }

        return 'Discovery';
    }

    /** @return array<string, mixed> */
    public function forOrganization(Organization $organization, Membership $membership): array
    {
        $orgId = $organization->id;
        $pipeline = $this->ensurePipeline->handle($organization);
        $stages = PipelineStage::query()
            ->where('organization_id', $orgId)
            ->where('pipeline_id', $pipeline->id)
            ->orderBy('position')
            ->get();
        $stageById = $stages->keyBy('id');

        $memberNames = $this->memberDirectory->displayNames($orgId);
        $members = [];
        foreach ($memberNames as $id => $name) {
            $members[] = ['id' => $id, 'name' => $name];
        }

        $entry = new ProjectEntryStages($this->portfolio, $orgId);
        $offers = $this->catalogue->activeOffers($orgId);
        $offerById = [];
        foreach ($offers as $offer) {
            $offerById[$offer->id] = $offer;
        }
        $campaigns = $this->campaignDirectory->forOrganization($orgId);
        $campaignNames = [];
        foreach ($campaigns as $c) {
            $campaignNames[$c->id] = $c->name;
        }
        $sites = $this->siteContent->sites($orgId);
        $siteNames = [];
        foreach ($sites as $s) {
            $siteNames[$s->id] = $s->name;
        }
        $questions = $this->siteContent->questions($orgId);
        $questionPrompts = [];
        foreach ($questions as $q) {
            $questionPrompts[$q->id] = $q->prompt;
        }

        $selectedLead = request()->string('open')->toString();
        $directory = request()->query('view') === 'contacts' && preg_match('/^[eo][0-9]+$/D', $selectedLead) !== 1;
        $contactPage = request()->query('view') === 'contacts' ? ContactDirectory::page($orgId, $memberNames, $campaignNames) : null;
        $ids = ['c' => [], 'e' => [], 'o' => []];
        foreach ($contactPage['ids'] ?? [] as $id) {
            $ids[$id[0]][] = (int) substr($id, 1);
        }

        $accounts = $directory ? (new Account)->newCollection() : Account::query()
            ->where('organization_id', $orgId)
            ->withCount(['contacts', 'opportunities', 'contracts'])
            ->orderBy('name')
            ->get();

        $contacts = $directory && $ids['c'] === [] ? (new Contact)->newCollection() : Contact::query()
            ->where('organization_id', $orgId)
            ->when($directory, fn ($query) => $query->whereKey($ids['c']))
            ->with('account')
            ->orderBy('name')
            ->get();

        $opportunities = $directory && $ids['o'] === [] ? (new Opportunity)->newCollection() : Opportunity::query()
            ->where('organization_id', $orgId)
            ->when($directory, fn ($query) => $query->whereKey($ids['o']))
            ->with(['account', 'contact', 'stage', 'stageHistory', 'followUps', 'proposals.lines', 'proposals.contract'])
            ->orderByDesc('id')
            ->get();

        $enquiryIds = $directory ? [...$ids['e'], ...$opportunities->pluck('enquiry_id')->filter()->all()] : [];
        $enquiries = $directory && $enquiryIds === [] ? (new Enquiry)->newCollection() : Enquiry::query()
            ->where('organization_id', $orgId)
            ->when($directory, fn ($query) => $query->whereKey($enquiryIds))
            ->with(['contact.account', 'answers', 'opportunity'])
            ->orderByDesc('received_at')
            ->orderByDesc('id')
            ->get();
        $enquiryById = $enquiries->keyBy('id');

        $activities = $directory ? (new Activity)->newCollection() : Activity::query()
            ->where('organization_id', $orgId)
            ->orderByDesc('created_at')
            ->get();

        $contracts = $directory ? (new Contract)->newCollection() : Contract::query()
            ->where('organization_id', $orgId)
            ->with(['account', 'proposal'])
            ->orderByDesc('starts')
            ->orderByDesc('id')
            ->get();

        $stageNames = $stages->pluck('name', 'id');
        $name = static fn (?int $id): string => $id !== null ? ($memberNames[$id] ?? 'Member #'.$id) : 'Team';

        $sourceOf = static function (?Enquiry $e) use ($campaignNames): string {
            if (! $e instanceof Enquiry) {
                return 'Direct';
            }
            $brief = $e->brief ?? [];
            if (isset($brief['source']) && is_string($brief['source']) && $brief['source'] !== '') {
                return $brief['source'];
            }
            if ($e->campaign_id !== null && isset($campaignNames[$e->campaign_id])) {
                return $campaignNames[$e->campaign_id];
            }

            return $e->site_id !== null ? 'Website' : 'Direct';
        };

        $projectIds = $this->intake->byContract($orgId);
        $leads = [];
        $quotes = [];
        $openForecast = 0.0;
        $openDeals = 0;

        // Opportunities: Discovery, Proposal, Won, Lost (and New when the pipeline has that stage).
        foreach ($opportunities as $opp) {
            $stage = $stageById->get($opp->stage_id);
            $lane = self::lane($stage instanceof PipelineStage ? $stage->name : $opp->stage->name);
            if (! in_array($lane, ['Won', 'Lost'], true)) {
                $openDeals++;
                $openForecast += (float) $opp->forecast;
            }
            $enquiry = $opp->enquiry_id !== null ? $enquiryById->get($opp->enquiry_id) : null;
            $enquiry = $enquiry instanceof Enquiry ? $enquiry : null;
            $brief = $opp->brief ?? $enquiry->brief ?? [];
            $open = $opp->followUps->whereNull('completed_at')->sortBy('due_at')->first();

            $timeline = [];
            foreach ($activities as $a) {
                if ($a->opportunity_id === $opp->id || ($enquiry !== null && $a->enquiry_id === $enquiry->id)) {
                    $timeline[] = ['id' => 'a'.$a->id, 'author' => $a->author_name, 'at' => $a->created_at->toIso8601String(), 'body' => $a->body];
                }
            }
            foreach ($opp->stageHistory as $h) {
                $timeline[] = ['id' => 'h'.$h->id, 'author' => $name($h->changed_by), 'at' => $h->entered_at->toIso8601String(), 'body' => 'Moved to '.($stageNames[$h->stage_id] ?? 'a new stage').'.'];
            }
            foreach ($opp->followUps as $f) {
                if ($f->completed_at !== null) {
                    $timeline[] = ['id' => 'f'.$f->id, 'author' => $name($f->assigned_to), 'at' => $f->completed_at->toIso8601String(), 'body' => 'Follow-up done · '.$f->subject.($f->outcome ? "\n".$f->outcome : '')];
                }
            }
            if ($enquiry !== null) {
                $timeline[] = ['id' => 'r'.$enquiry->id, 'author' => $enquiry->sender, 'at' => $enquiry->received_at->toIso8601String(), 'body' => 'Registered an enquiry from '.$sourceOf($enquiry).'.'];
            }

            $contract = null;
            foreach ($opp->proposals as $p) {
                $quotes[] = $this->quote($p, 'o'.$opp->id, $opp->title) + ['entryStages' => $entry->forProposal($p, $brief['service'] ?? null), 'projectId' => isset($projectIds[$p->contract?->id]) ? (string) $projectIds[$p->contract->id] : null];
                if ($p->contract instanceof Contract) {
                    $contract = $p->contract;
                }
            }

            $contact = $opp->contact;
            $phone = $contact?->phone;
            $email = $contact->email ?? $enquiry?->email;
            $channel = $enquiry !== null ? $enquiry->channel : ($email === null && $phone !== null ? 'phone' : 'email');

            $leads[] = $this->lead(
                id: 'o'.$opp->id,
                kind: 'opportunity',
                recordId: $opp->id,
                enquiryId: $enquiry?->id,
                accountId: $opp->account_id,
                contactId: $opp->contact_id,
                name: $contact !== null ? $contact->name : ($enquiry !== null ? $enquiry->sender : $opp->account->name),
                organisation: $opp->account->name,
                channel: $channel,
                contact: $channel === 'email' ? (string) $email : (string) ($phone ?? $enquiry->phone ?? ''),
                objective: $opp->needs,
                source: is_string($brief['source'] ?? null) && $brief['source'] !== '' ? $brief['source'] : $sourceOf($enquiry),
                brief: $brief,
                owner: $opp->owner_id,
                created: ($enquiry !== null ? $enquiry->received_at : $opp->created_at)->toIso8601String(),
                followUp: $open instanceof FollowUp ? $open->due_at->toDateString() : '',
                nextAction: $open instanceof FollowUp ? $open->subject : '',
                stage: $lane,
                timeline: $timeline,
                offerById: $offerById,
                extra: [
                    'title' => $opp->title,
                    'forecast' => (string) $opp->forecast,
                    'currency' => $opp->currency,
                    'contractReference' => $contract?->reference,
                    'projectId' => isset($projectIds[$contract?->id]) ? (string) $projectIds[$contract->id] : null,
                    'contractStarts' => $contract?->starts->toDateString(),
                    'answers' => $enquiry !== null ? $this->answers($enquiry, $questionPrompts) : [],
                ],
            );
        }

        // Enquiries not yet converted: the New lane (or Lost when closed).
        foreach ($enquiries as $e) {
            if ($e->opportunity !== null || ! in_array($e->status, ['new', 'lost'], true)) {
                continue;
            }
            $timeline = [];
            foreach ($activities as $a) {
                if ($a->enquiry_id === $e->id) {
                    $timeline[] = ['id' => 'a'.$a->id, 'author' => $a->author_name, 'at' => $a->created_at->toIso8601String(), 'body' => $a->body];
                }
            }
            $timeline[] = ['id' => 'r'.$e->id, 'author' => $e->sender, 'at' => $e->received_at->toIso8601String(), 'body' => 'Registered an enquiry from '.$sourceOf($e).'.'];

            $leads[] = $this->lead(
                id: 'e'.$e->id,
                kind: 'enquiry',
                recordId: $e->id,
                enquiryId: $e->id,
                accountId: $e->contact?->account_id,
                contactId: $e->contact_id,
                name: $e->sender,
                organisation: (string) ($e->organisation ?? $e->contact?->account->name ?? ''),
                channel: $e->channel,
                contact: $e->channel === 'email' ? (string) $e->email : (string) $e->phone,
                objective: $e->needs,
                source: $sourceOf($e),
                brief: $e->brief ?? [],
                owner: $e->owner_id,
                created: $e->received_at->toIso8601String(),
                followUp: $e->follow_up_on?->toDateString() ?? '',
                nextAction: (string) ($e->next_action ?? ''),
                stage: $e->status === 'lost' ? 'Lost' : 'New',
                timeline: $timeline,
                offerById: $offerById,
                extra: [
                    'title' => '',
                    'forecast' => '0',
                    'currency' => $organization->currency,
                    'contractReference' => null,
                    'contractStarts' => null,
                    'answers' => $this->answers($e, $questionPrompts),
                ],
            );
        }

        usort($leads, static fn (array $a, array $b): int => strcmp((string) $b['created'], (string) $a['created']));

        $permissions = $this->access->effectivePermissionCodes($membership);
        $canManage = in_array('sales.manage', $permissions, true) || in_array('access.manage', $permissions, true);
        $public = $this->contactDetails->published($orgId);

        // Only the selected lead needs the immutable commercial request; never send
        // large frozen scope/terms for every row or query once per lead.
        foreach ($leads as $index => $lead) {
            if ($lead['id'] !== $selectedLead || ! is_int($lead['enquiryId'])) {
                continue;
            }
            $fixed = DB::table('enquiry_fixed_requests')->where('organization_id', $orgId)
                ->where('enquiry_id', $lead['enquiryId'])->value('snapshot');
            if (is_string($fixed)) {
                $snapshot = json_decode($fixed, true, flags: JSON_THROW_ON_ERROR);
                if (is_array($snapshot)) {
                    $leads[$index]['fixedRequest'] = array_intersect_key($snapshot, array_flip([
                        'offer_code', 'title_en', 'title_fr', 'scope_en', 'scope_fr', 'terms_en', 'terms_fr',
                        'terms_version', 'currency', 'minor_units', 'net', 'tax', 'total',
                    ]));
                }
            }
            break;
        }

        return [
            'organization' => [
                'id' => $organization->id,
                'name' => $organization->name,
                'slug' => $organization->slug,
                'currency' => $organization->currency,
            ],
            'pipeline' => [
                'id' => $pipeline->id,
                'name' => $pipeline->name,
                'stages' => $stages->map(static fn (PipelineStage $s): array => [
                    'id' => $s->id,
                    'name' => $s->name,
                    'position' => $s->position,
                    'probability' => (string) $s->probability,
                ])->values()->all(),
            ],

            'contactPage' => $contactPage,
            'leads' => $leads,
            'quotes' => $quotes,
            'accounts' => $accounts->map(static fn (Account $a): array => [
                'id' => $a->id,
                'name' => $a->name,
                'kind' => $a->kind,
                'status' => $a->status,
                'website' => $a->website,
                'country' => $a->country,
                'owner_name' => $a->owner_id !== null ? ($memberNames[$a->owner_id] ?? 'Unassigned') : 'Unassigned',
                'contacts_count' => (int) $a->contacts_count,
                'opportunities_count' => (int) $a->opportunities_count,
                'contracts_count' => (int) $a->contracts_count,
            ])->values()->all(),
            'contacts' => $contacts->map(static fn (Contact $c): array => [
                'id' => $c->id,
                'account_id' => $c->account_id,
                'account_name' => $c->account->name,
                'name' => $c->name,
                'email' => $c->email,
                'phone' => $c->phone,
                'job_title' => $c->job_title,
                'consent_at' => $c->consent_at?->toIso8601String(),
            ])->values()->all(),
            'contracts' => $contracts->map(static fn (Contract $c): array => [
                'id' => $c->id,
                'account_name' => $c->account->name,
                'proposal_reference' => $c->proposal instanceof Proposal ? $c->proposal->reference.' r'.$c->proposal->revision : null,
                'reference' => $c->reference,
                'starts' => $c->starts->toDateString(),
                'ends' => $c->ends?->toDateString(),
                'signed_at' => $c->signed_at?->toIso8601String(),
            ])->values()->all(),
            'offers' => array_map(static fn (CatalogueOffer $o): array => [
                'id' => $o->id,
                'code' => $o->code,
                'name' => $o->name,
                'price_amount' => $o->priceAmount,
                'price_currency' => $o->priceCurrency,
            ], $offers),
            'campaigns' => array_map(static fn (CampaignSummary $c): array => ['id' => $c->id, 'name' => $c->name, 'channel' => $c->channel], $campaigns),
            'sites' => array_map(static fn (SiteSummary $s): array => ['id' => $s->id, 'name' => $s->name], $sites),
            'questions' => array_map(static fn (BriefQuestion $q): array => ['id' => $q->id, 'prompt' => $q->prompt, 'kind' => $q->kind], $questions),
            'members' => $members,
            'documentContact' => [
                'organisation' => $public !== null && $public->organisation !== '' ? $public->organisation : $organization->name,
                'address' => $public !== null ? $public->address : '',
                'phone' => $public !== null ? $public->phone : '',
                'email' => $public !== null ? $public->email : '',
            ],
            'stats' => $directory ? static function () use ($orgId): array {
                $stats = Opportunity::query()->where('organization_id', $orgId)
                    ->whereHas('stage', fn ($stage) => $stage->whereRaw("lower(trim(name)) not in ('won', 'lost')"))
                    ->toBase()
                    ->selectRaw('sum(forecast) as open_forecast, count(*) as open_opportunities')
                    ->selectSub(
                        Enquiry::query()->where('organization_id', $orgId)->where('status', 'new')->selectRaw('count(*)'),
                        'new_enquiries',
                    )
                    ->selectSub(
                        Contract::query()->where('organization_id', $orgId)->selectRaw('count(*)'),
                        'signed_contracts',
                    )
                    ->first();

                return [
                    'open_forecast' => number_format((float) ($stats->open_forecast ?? 0), 2, '.', ''),
                    'open_opportunities' => (int) ($stats->open_opportunities ?? 0),
                    'new_enquiries' => (int) ($stats->new_enquiries ?? 0),
                    'signed_contracts' => (int) ($stats->signed_contracts ?? 0),
                ];
            } : [
                'open_forecast' => number_format($openForecast, 2, '.', ''),
                'open_opportunities' => $openDeals,
                'new_enquiries' => $enquiries->where('status', 'new')->count(),
                'signed_contracts' => $contracts->count(),
            ],
            'canManage' => $canManage,
            'currentMemberId' => $membership->id,
        ];
    }

    /**
     * @param  array<string, mixed>  $brief
     * @param  list<array{id: string, author: string, at: string, body: string}>  $timeline
     * @param  array<int, CatalogueOffer>  $offerById
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function lead(
        string $id,
        string $kind,
        int $recordId,
        ?int $enquiryId,
        ?int $accountId,
        ?int $contactId,
        string $name,
        string $organisation,
        string $channel,
        string $contact,
        string $objective,
        string $source,
        array $brief,
        ?int $owner,
        string $created,
        string $followUp,
        string $nextAction,
        string $stage,
        array $timeline,
        array $offerById,
        array $extra,
    ): array {
        usort($timeline, static fn (array $a, array $b): int => strcmp($b['at'], $a['at']));

        $requested = [];
        foreach (is_array($brief['offers'] ?? null) ? $brief['offers'] : [] as $offerId) {
            if (is_numeric($offerId) && isset($offerById[(int) $offerId])) {
                $o = $offerById[(int) $offerId];
                $requested[] = ['id' => 'offer-'.$o->id, 'label' => $o->name, 'price' => (float) $o->priceAmount];
            }
        }
        foreach (is_array($brief['deliverables'] ?? null) ? $brief['deliverables'] : [] as $i => $label) {
            if (is_string($label) && trim($label) !== '') {
                $requested[] = ['id' => 'custom-'.$i, 'label' => trim($label), 'price' => 0];
            }
        }
        $text = static fn (string $key, string $default): string => is_string($brief[$key] ?? null) && $brief[$key] !== '' ? $brief[$key] : $default;

        return [
            'id' => $id,
            'kind' => $kind,
            'recordId' => $recordId,
            'enquiryId' => $enquiryId,
            'accountId' => $accountId,
            'contactId' => $contactId,
            'name' => $name,
            'organisation' => $organisation,
            'preferred' => in_array($channel, ['email', 'phone', 'whatsapp'], true) ? $channel : 'email',
            'contact' => $contact,
            'objective' => $objective,
            'source' => $source,
            'service' => $text('service', 'unsure'),
            'goal' => $text('goal', 'unsure'),
            'budget' => $text('budget', ''),
            'timeframe' => $text('timeframe', 'flexible'),
            'owner' => $owner,
            'created' => $created,
            'followUp' => $followUp,
            'nextAction' => $nextAction,
            'stage' => $stage,
            'activities' => $timeline,
            'requestedOffers' => $requested,
            ...$extra,
        ];
    }

    /**
     * @param  array<int, string>  $prompts
     * @return list<array{question: string, response: mixed}>
     */
    private function answers(Enquiry $e, array $prompts): array
    {
        return array_values($e->answers->map(static fn (Answer $a): array => [
            'question' => $prompts[$a->question_id] ?? 'Question #'.$a->question_id,
            'response' => $a->response,
        ])->all());
    }

    /** @return array<string, mixed> */
    private function quote(Proposal $p, string $leadId, string $fallbackTitle): array
    {
        $subtotal = 0.0;
        $tax = 0.0;
        /** @var Collection<int, ProposalLine> $lines */
        $lines = $p->lines->sortBy('position');
        $items = [];
        foreach ($lines as $l) {
            $net = (float) $l->quantity * (float) $l->unit_price;
            $subtotal += $net;
            $tax += $net * ((float) $l->tax_rate / 100.0);
            $items[] = [
                'offerId' => $l->offer_id,
                'label' => $l->description,
                'qty' => (float) $l->quantity,
                'price' => (float) $l->unit_price,
                'taxRate' => (float) $l->tax_rate,
            ];
        }

        $status = match ($p->status) {
            'draft' => 'Draft',
            'sent', 'shared' => 'Shared',
            'accepted' => 'Accepted',
            'superseded' => 'Superseded',
            default => 'Declined',
        };

        return [
            'id' => 'p'.$p->id,
            'recordId' => $p->id,
            'leadId' => $leadId,
            'title' => $p->title ?? $fallbackTitle,
            'reference' => $p->reference,
            'revision' => $p->revision,
            'created' => $p->created_at->toIso8601String(),
            'validUntil' => $p->expires_on->toDateString(),
            'status' => $status,
            'rawStatus' => $p->status,
            'notes' => $p->terms,
            'currency' => $p->currency,
            'items' => $items,
            'subtotal' => round($subtotal, 2),
            'tax' => round($tax, 2),
            'total' => round($subtotal + $tax, 2),
            'contractReference' => $p->contract?->reference,
        ];
    }
}
