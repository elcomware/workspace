<?php

namespace Modules\Reporting\Services;

use App\Contracts\Delivery\ProjectPortfolio;
use App\Contracts\Finance\BillingLedger;
use App\Contracts\Sales\SalesFigures;
use App\Contracts\Support\ProjectTickets;

/**
 * The portfolio report: enquiries won, accepted proposals, receipts, billing
 * movements, pipeline and delivery distributions and per-project results,
 * assembled from the Sales, Delivery, Finance and Support contracts.
 */
final class PortfolioOverview
{
    public function __construct(
        private readonly SalesFigures $sales,
        private readonly ProjectPortfolio $projects,
        private readonly BillingLedger $billing,
        private readonly ProjectTickets $tickets,
    ) {}

    /** @return array<string, mixed> */
    public function forOrganization(int $organizationId, bool $canReadFinance): array
    {
        $movements = $canReadFinance ? $this->billing->movements($organizationId) : [];
        $received = [];
        foreach ($movements as $m) {
            if ($m->kind === 'receipt' && $m->projectId !== null) {
                $received[$m->projectId] = ($received[$m->projectId] ?? 0) + $m->amount;
            }
        }
        $open = $this->tickets->openByProject($organizationId);
        $won = $this->sales->wonOpportunities($organizationId);

        $projects = [];
        foreach ($this->projects->projects($organizationId) as $p) {
            $projects[] = [
                'id' => (string) $p->id,
                'name' => $p->name,
                'client' => $p->client,
                'stage' => ucfirst(str_replace('_', ' ', $p->status)),
                'due' => $p->due,
                'all' => $p->tasksTotal,
                'done' => $p->tasksDone,
                'tickets' => $open[$p->id] ?? 0,
                'paid' => $canReadFinance ? round($received[$p->id] ?? 0, 2) : null,
            ];
        }

        return [
            'won' => $won->count,
            'leads' => $won->total,
            'accepted' => round(array_sum($this->sales->acceptedValueByAccount($organizationId)), 2),
            'received' => $canReadFinance ? round(array_sum(array_map(static fn ($m): float => $m->kind === 'receipt' ? $m->amount : 0.0, $movements)), 2) : null,
            'movements' => array_map(static fn ($m): array => [
                'date' => $m->date,
                'kind' => $m->kind,
                'project' => $m->projectId !== null ? (string) $m->projectId : '',
                'amount' => $m->amount,
            ], $movements),
            'stages' => $this->sales->stageCounts($organizationId),
            'tasks' => $this->projects->taskStatusCounts($organizationId),
            'projects' => $projects,
        ];
    }
}
