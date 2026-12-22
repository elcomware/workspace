<?php

namespace App\Contracts\Workspace;

use App\Contracts\Access\PendingApprovals;
use App\Contracts\Delivery\PortfolioSnapshot;
use App\Contracts\Finance\Receivables;
use App\Contracts\Marketing\CampaignCalendar;
use App\Contracts\People\PeopleQueues;
use App\Contracts\Sales\PipelineSummary;
use App\Contracts\Support\ServiceDesk;

/**
 * The member's ranked daily priorities, merged from every area that owns
 * actionable work.
 *
 * Core owns the list of contributing areas; each area is a contract with a
 * null default, so a disabled module simply contributes nothing. To add an
 * area, make its contract extend {@see PrioritySource} and list it here.
 */
final class PriorityFeed
{
    /** @var list<PrioritySource> */
    private array $sources;

    public function __construct(
        PeopleQueues $people,
        PipelineSummary $sales,
        PendingApprovals $approvals,
        ServiceDesk $support,
        Receivables $finance,
        CampaignCalendar $marketing,
    ) {
        $this->sources = [$people, $sales, $approvals, $support, $finance, $marketing];
    }

    /** @return list<PriorityItem> */
    public function for(PriorityContext $context, PortfolioSnapshot $delivery): array
    {
        // Reuse the same request-local delivery read model that provided the portfolio.
        $rows = [];
        foreach ([$delivery, ...$this->sources] as $source) {
            array_push($rows, ...$source->priorities($context));
        }

        $day = $context->today;
        $rank = fn (PriorityItem $r): int => match (true) {
            $r->blocker !== null && $r->blocker !== '' => 0,
            $r->date !== null && $r->date < $day => 1,
            $r->date === $day => 2,
            $r->urgent => 3,
            $r->review => 4,
            default => 5,
        };
        $order = ['High' => 0, 'Medium' => 1, 'Low' => 2];

        usort($rows, fn (PriorityItem $a, PriorityItem $b): int => $rank($a) <=> $rank($b)
            ?: strcmp($a->date ?? '9999', $b->date ?? '9999')
            ?: $order[$a->priority ?? 'Medium'] <=> $order[$b->priority ?? 'Medium']
            ?: (int) ($b->ownerMemberId === $context->memberId) <=> (int) ($a->ownerMemberId === $context->memberId)
            ?: strcmp($a->title, $b->title));

        return $rows;
    }
}
