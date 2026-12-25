<?php

namespace Modules\Integrations\Services;

use App\Contracts\Access\MemberDirectory;
use App\Contracts\Delivery\PortfolioSnapshot;
use App\Contracts\Delivery\ProjectPortfolio;
use App\Contracts\Delivery\ProjectSummary;
use App\Contracts\Finance\BillingLedger;
use App\Contracts\Publishing\PublishedWebsite;
use App\Contracts\Publishing\SiteContent;
use App\Contracts\Sales\ClientCorrespondence;
use App\Contracts\Sales\DealJourneys;
use App\Contracts\Support\ProjectTickets;
use App\Models\Organization;

/**
 * Figures for the ecosystem map and the client-journey walkthrough. Every
 * value comes from another module through a core contract, so a disabled
 * module simply shows empty figures.
 */
final class EcosystemData
{
    public function __construct(
        private readonly SiteContent $content,
        private readonly PublishedWebsite $website,
        private readonly ProjectPortfolio $projects,
        private readonly PortfolioSnapshot $portfolio,
        private readonly DealJourneys $deals,
        private readonly ClientCorrespondence $proposals,
        private readonly BillingLedger $billing,
        private readonly ProjectTickets $tickets,
        private readonly MemberDirectory $members,
    ) {}

    /** @return array<string, mixed> */
    public function forOrganization(Organization $organization, bool $canReadFinance, bool $journey): array
    {
        $org = $organization->id;
        $projects = $this->projects->projects($org);
        if ($journey) {
            return [
                'canReadFinance' => $canReadFinance,
                'journeys' => $this->journeys($org, $projects, $canReadFinance),
            ];
        }

        $published = 0;
        foreach ($this->content->contentItems($org) as $item) {
            $published += $item->published ? 1 : 0;
        }

        $active = array_values(array_filter($projects, static fn (ProjectSummary $p): bool => ! in_array(strtolower(trim($p->status)), ['completed', 'closed', 'cancelled', 'archived'], true)));

        return [
            'published' => $published,
            'websiteLocales' => $this->website->homeLocales($org, $organization->slug),
            'activeProjects' => count($active),
            'canReadFinance' => $canReadFinance,
        ];
    }

    /**
     * @param  list<ProjectSummary>  $projects
     * @return list<array<string, mixed>>
     */
    private function journeys(int $org, array $projects, bool $canReadFinance): array
    {
        $names = $this->members->displayNames($org);
        $byAccount = [];
        foreach ($projects as $project) {
            $byAccount[$project->accountId] ??= $project;
        }

        $detail = [];
        foreach ($this->portfolio->portfolio($org)->projects as $p) {
            $detail[$p->id] = $p;
        }

        $proposals = [];
        foreach ($this->proposals->proposals($org) as $proposal) {
            $proposals[$proposal->id] = $proposal;
        }

        $billed = [];
        foreach ($canReadFinance ? $this->billing->movements($org) : [] as $m) {
            if ($m->projectId === null) {
                continue;
            }
            $billed[$m->projectId] ??= ['invoiced' => 0.0, 'received' => 0.0];
            $billed[$m->projectId][$m->kind === 'receipt' ? 'received' : 'invoiced'] += $m->amount;
        }

        $openTickets = $this->tickets->openByProject($org);

        $out = [];
        foreach ($this->deals->deals($org) as $deal) {
            $project = $byAccount[$deal->accountId] ?? null;
            $proposal = $deal->proposalId !== null ? ($proposals[$deal->proposalId] ?? null) : null;
            $more = $project !== null ? ($detail[$project->id] ?? null) : null;
            $money = $project !== null ? ($billed[$project->id] ?? null) : null;

            $out[] = [
                'id' => $deal->id,
                'name' => $deal->account,
                'title' => $deal->title,
                'contact' => $deal->contact,
                'source' => $deal->source,
                'stage' => $deal->stage,
                'needs' => $deal->needs,
                'owner' => $deal->ownerMemberId !== null ? ($names[$deal->ownerMemberId] ?? null) : null,
                'forecast' => $deal->forecast,
                'currency' => $deal->currency,
                'expectedClose' => $deal->expectedClose,
                'proposal' => $proposal === null ? null : [
                    'id' => $proposal->id,
                    'title' => $proposal->title,
                    'status' => $proposal->status,
                    'amount' => $proposal->total(),
                    'currency' => $proposal->currency,
                    'validUntil' => $proposal->validUntil,
                    'items' => array_map(static fn ($i): string => $i->label, $proposal->items),
                ],
                'project' => $project === null ? null : [
                    'id' => $project->id,
                    'name' => $project->name,
                    'status' => $project->status,
                    'phase' => $more?->phase,
                    'lead' => $more?->leadName,
                    'tasksDone' => $project->tasksDone,
                    'tasksTotal' => $project->tasksTotal,
                    'invoiced' => $canReadFinance ? ($money['invoiced'] ?? 0.0) : null,
                    'received' => $canReadFinance ? ($money['received'] ?? 0.0) : null,
                    'openTickets' => $openTickets[$project->id] ?? 0,
                ],
            ];
        }

        return $out;
    }
}
