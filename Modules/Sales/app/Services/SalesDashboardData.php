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
        private readonly FixedRequestOrderSource $fixedOrders,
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

    /**
     * @param  list<string>|null  $permissions
     * @return array<string, mixed>
     */
    public function forOrganization(Organization $organization, Membership $membership, ?array $permissions = null): array
    {
        $orgId = $organization->id;
        $permissions ??= $this->access->effectivePermissionCodes($membership);
        $canPipeline = $this->access->allowsPermissionCodes($permissions, 'sales.pipeline.view');
        $canContacts = $this->access->allowsPermissionCodes($permissions, 'sales.contacts.view');
        $canAccounts = $this->access->allowsPermissionCodes($permissions, 'sales.accounts.view');
        $canProposals = $this->access->allowsPermissionCodes($permissions, 'sales.proposals.view');
        $pipeline = ($canPipeline || $canProposals) ? $this->ensurePipeline->handle($organization) : null;
        $stages = $pipeline === null ? (new PipelineStage)->newCollection() : PipelineStage::query()
            ->where('organization_id', $orgId)
            ->where('pipeline_id', $pipeline->id)
            ->orderBy('position')
            ->get();
        $stageById = $stages->keyBy('id');

        $memberNames = ($canPipeline || $canProposals || $canAccounts) ? $this->memberDirectory->displayNames($orgId) : [];
        $members = [];
        foreach ($memberNames as $id => $name) {
            $members[] = ['id' => $id, 'name' => $name];
        }

        $entry = new ProjectEntryStages($this->portfolio, $orgId);
        $offers = ($canPipeline || $canProposals) ? $this->catalogue->activeOffers($orgId) : [];
        $offerById = [];
        foreach ($offers as $offer) {
            $offerById[$offer->id] = $offer;
        }
        $campaigns = $canPipeline ? $this->campaignDirectory->forOrganization($orgId) : [];
        $campaignNames = [];
        foreach ($campaigns as $c) {
            $campaignNames[$c->id] = $c->name;
        }
        $sites = $canPipeline ? $this->siteContent->sites($orgId) : [];
        $siteNames = [];
        foreach ($sites as $s) {
            $siteNames[$s->id] = $s->name;
        }
        $questions = $canPipeline ? $this->siteContent->questions($orgId) : [];
        $questionPrompts = [];
        foreach ($questions as $q) {
            $questionPrompts[$q->id] = $q->prompt;
        }

        $selectedLead = request()->string('open')->toString();
        $directory = request()->query('view') === 'contacts' && preg_match('/^[eo][0-9]+$/D', $selectedLead) !== 1;
        $contactPage = request()->query('view') === 'contacts' && $canContacts ? ContactDirectory::page($orgId, $memberNames, $campaignNames, $canPipeline) : null;
        $ids = ['c' => [], 'e' => [], 'o' => []];
        foreach ($contactPage['ids'] ?? [] as $id) {
            $ids[$id[0]][] = (int) substr($id, 1);
        }

        $accounts = $directory || ! $canAccounts ? (new Account)->newCollection() : Account::query()
            ->where('organization_id', $orgId)
            ->withCount(array_values(array_filter([$canContacts ? 'contacts' : null, $canPipeline ? 'opportunities' : null, $canProposals ? 'contracts' : null])))
            ->orderBy('name')
            ->get();

        $contacts = ! $canContacts || ($directory && $ids['c'] === []) ? (new Contact)->newCollection() : Contact::query()
            ->where('organization_id', $orgId)
            ->when($directory, fn ($query) => $query->whereKey($ids['c']))
            ->with('account')
            ->orderBy('name')
            ->get();

        $opportunities = (! $canPipeline && ! $canProposals) || ($directory && $ids['o'] === []) ? (new Opportunity)->newCollection() : Opportunity::query()
            ->where('organization_id', $orgId)
            ->when($directory, fn ($query) => $query->whereKey($ids['o']))
            ->when(! $canPipeline, fn ($query) => $query->whereHas('proposals'))
            ->with(['account', 'contact', 'stage', ...($canPipeline ? ['stageHistory', 'followUps'] : []), ...($canProposals ? ['proposals.lines', 'proposals.contract'] : [])])
            ->orderByDesc('id')
            ->get();

        $enquiryIds = ($directory || ! $canPipeline) ? [...($canPipeline ? $ids['e'] : []), ...$opportunities->pluck('enquiry_id')->filter()->all()] : [];
        $enquiries = ($directory || ! $canPipeline) && $enquiryIds === [] ? (new Enquiry)->newCollection() : Enquiry::query()
            ->where('organization_id', $orgId)
            ->when($directory || ! $canPipeline, fn ($query) => $query->whereKey($enquiryIds))
            ->with(['contact.account', 'answers', 'opportunity'])
            ->orderByDesc('received_at')
            ->orderByDesc('id')
            ->get();
        $enquiryById = $enquiries->keyBy('id');

        $activities = $directory || ! $canPipeline ? (new Activity)->newCollection() : Activity::query()
            ->where('organization_id', $orgId)
            ->orderByDesc('created_at')
            ->get();

        $contracts = $directory || ! $canProposals ? (new Contract)->newCollection() : Contract::query()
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

        $projectIds = ($canPipeline || $canProposals) && $this->access->allowsPermissionCodes($permissions, 'delivery.manage') ? $this->intake->byContract($orgId) : [];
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
            $sourceBrief = $opp->brief ?? $enquiry->brief ?? [];
            $brief = $canPipeline ? $sourceBrief : [];
            $open = $canPipeline ? $opp->followUps->whereNull('completed_at')->sortBy('due_at')->first() : null;

            $timeline = [];
            foreach ($activities as $a) {
                if ($a->opportunity_id === $opp->id || ($enquiry !== null && $a->enquiry_id === $enquiry->id)) {
                    $timeline[] = ['id' => 'a'.$a->id, 'author' => $a->author_name, 'at' => $a->created_at->toIso8601String(), 'body' => $a->body];
                }
            }
            foreach ($canPipeline ? $opp->stageHistory : [] as $h) {
                $timeline[] = ['id' => 'h'.$h->id, 'author' => $name($h->changed_by), 'at' => $h->entered_at->toIso8601String(), 'body' => 'Moved to '.($stageNames[$h->stage_id] ?? 'a new stage').'.'];
            }
            foreach ($canPipeline ? $opp->followUps : [] as $f) {
                if ($f->completed_at !== null) {
                    $timeline[] = ['id' => 'f'.$f->id, 'author' => $name($f->assigned_to), 'at' => $f->completed_at->toIso8601String(), 'body' => 'Follow-up done · '.$f->subject.($f->outcome ? "\n".$f->outcome : '')];
                }
            }
            if ($canPipeline && $enquiry !== null) {
                $timeline[] = ['id' => 'r'.$enquiry->id, 'author' => $enquiry->sender, 'at' => $enquiry->received_at->toIso8601String(), 'body' => 'Registered an enquiry from '.$sourceOf($enquiry).'.'];
            }

            $contract = null;
            foreach ($canProposals ? $opp->proposals : [] as $p) {
                $quotes[] = $this->quote($p, 'o'.$opp->id, $opp->title) + ['entryStages' => $entry->forProposal($p, $sourceBrief['service'] ?? null), 'projectId' => isset($projectIds[$p->contract?->id]) ? (string) $projectIds[$p->contract->id] : null];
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
                contact: $canPipeline ? ($channel === 'email' ? (string) $email : (string) ($phone ?? $enquiry->phone ?? '')) : '',
                objective: $canPipeline ? $opp->needs : '',
                source: $canPipeline ? (is_string($brief['source'] ?? null) && $brief['source'] !== '' ? $brief['source'] : $sourceOf($enquiry)) : '',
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
                    'forecast' => $canPipeline ? (string) $opp->forecast : '0',
                    'currency' => $opp->currency,
                    'contractReference' => $contract?->reference,
                    'projectId' => isset($projectIds[$contract?->id]) ? (string) $projectIds[$contract->id] : null,
                    'contractStarts' => $contract?->starts->toDateString(),
                    'answers' => $canPipeline && $enquiry !== null ? $this->answers($enquiry, $questionPrompts) : [],
                ],
            );
        }

        // Enquiries not yet converted: the New lane (or Lost when closed).
        foreach ($canPipeline ? $enquiries : [] as $e) {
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

        $public = $this->contactDetails->published($orgId);

        // Only the selected lead needs the immutable commercial request; never send
        // large frozen scope/terms for every row or query once per lead.
        foreach ($leads as $index => $lead) {
            if (! $canPipeline || $lead['id'] !== $selectedLead || ! is_int($lead['enquiryId'])) {
                continue;
            }
            $fixed = $this->fixedOrders->selected($organization, $lead['enquiryId'], $this->access->allowsPermissionCodes($permissions, 'sales.orders.view'), $canAccounts && $this->access->allowsPermissionCodes($permissions, 'sales.orders.create'), $lead['stage']);
            if ($fixed !== null) {
                $leads[$index]['fixedRequest'] = $fixed['snapshot'];
                if ($fixed['order'] !== null) {
                    $leads[$index]['fixedRequestOrder'] = $fixed['order'];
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
                'id' => $pipeline?->id,
                'name' => $pipeline?->name,
                'stages' => $stages->map(static fn (PipelineStage $s): array => [
                    'id' => $s->id,
                    'name' => $s->name,
                    'position' => $s->position,
                    'probability' => (string) $s->probability,
                ])->values()->all(),
            ],

            'salesAccess' => ['pipeline' => $canPipeline, 'contacts' => $canContacts, 'accounts' => $canAccounts, 'proposals' => $canProposals,
                'pipelineCreate' => $canPipeline && $this->access->allowsPermissionCodes($permissions, 'sales.pipeline.create'),
                'pipelineUpdate' => $canPipeline && $this->access->allowsPermissionCodes($permissions, 'sales.pipeline.update'),
                'pipelineUpdateLinked' => $canPipeline && $canContacts && $canAccounts && $this->access->allowsPermissionCodes($permissions, 'sales.pipeline.update') && $this->access->allowsPermissionCodes($permissions, 'sales.contacts.update') && $this->access->allowsPermissionCodes($permissions, 'sales.accounts.update'),
                'pipelineMove' => $canPipeline && $this->access->allowsPermissionCodes($permissions, 'sales.pipeline.move'),
                'pipelineClose' => $canPipeline && $this->access->allowsPermissionCodes($permissions, 'sales.pipeline.close'),
                'pipelineImport' => $canPipeline && $this->access->allowsPermissionCodes($permissions, 'sales.pipeline.create') && $this->access->allowsPermissionCodes($permissions, 'sales.pipeline.import'),
                'pipelineFollowUp' => $canPipeline && $this->access->allowsPermissionCodes($permissions, 'sales.pipeline.follow_up'),
                'pipelineLog' => $canPipeline && $this->access->allowsPermissionCodes($permissions, 'sales.pipeline.log'),
                'pipelineExport' => $canPipeline && $this->access->allowsPermissionCodes($permissions, 'sales.pipeline.export'),
                'accountsCreate' => $canAccounts && $this->access->allowsPermissionCodes($permissions, 'sales.accounts.create'),
                'contactsCreate' => $canContacts && $canAccounts && $this->access->allowsPermissionCodes($permissions, 'sales.contacts.create'),
                'contactsExport' => $canContacts && $this->access->allowsPermissionCodes($permissions, 'sales.contacts.export'),
                'proposalsCreate' => $canProposals && $canPipeline && $this->access->allowsPermissionCodes($permissions, 'sales.proposals.create'),
                'proposalsUpdate' => $canProposals && $this->access->allowsPermissionCodes($permissions, 'sales.proposals.update'),
                'proposalsShare' => $canProposals && $this->access->allowsPermissionCodes($permissions, 'sales.proposals.share'),
                'proposalsDecline' => $canProposals && $this->access->allowsPermissionCodes($permissions, 'sales.proposals.decline'),
                'proposalsAccept' => $canProposals && $this->access->allowsPermissionCodes($permissions, 'sales.proposals.accept'),
                'proposalsDraft' => $canProposals && $this->access->allowsPermissionCodes($permissions, 'sales.proposals.draft') && $this->access->allowsPermissionCodes($permissions, 'documents.entries.view') && $this->access->allowsPermissionCodes($permissions, 'documents.entries.create'),
                'pipelineDraft' => $canPipeline && $this->access->allowsPermissionCodes($permissions, 'sales.pipeline.draft') && $this->access->allowsPermissionCodes($permissions, 'documents.entries.view') && $this->access->allowsPermissionCodes($permissions, 'documents.entries.create'),
                'proposalsExport' => $canProposals && $this->access->allowsPermissionCodes($permissions, 'sales.proposals.export')],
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
            'stats' => ! $canPipeline ? ['open_forecast' => null, 'open_opportunities' => null, 'new_enquiries' => null, 'signed_contracts' => null] : ($directory ? static function () use ($orgId, $canProposals): array {
                $stats = Opportunity::query()->where('organization_id', $orgId)
                    ->whereHas('stage', fn ($stage) => $stage->whereRaw("lower(trim(name)) not in ('won', 'lost')"))
                    ->toBase()
                    ->selectRaw('sum(forecast) as open_forecast, count(*) as open_opportunities')
                    ->selectSub(
                        Enquiry::query()->where('organization_id', $orgId)->where('status', 'new')->selectRaw('count(*)'),
                        'new_enquiries',
                    )
                    ->when($canProposals, fn ($query) => $query->selectSub(
                        Contract::query()->where('organization_id', $orgId)->selectRaw('count(*)'),
                        'signed_contracts',
                    ))
                    ->first();

                return [
                    'open_forecast' => number_format((float) ($stats->open_forecast ?? 0), 2, '.', ''),
                    'open_opportunities' => (int) ($stats->open_opportunities ?? 0),
                    'new_enquiries' => (int) ($stats->new_enquiries ?? 0),
                    'signed_contracts' => $canProposals ? (int) ($stats->signed_contracts ?? 0) : null,
                ];
            } : [
                'open_forecast' => number_format($openForecast, 2, '.', ''),
                'open_opportunities' => $openDeals,
                'new_enquiries' => $enquiries->where('status', 'new')->count(),
                'signed_contracts' => $canProposals ? $contracts->count() : null,
            ]),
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
