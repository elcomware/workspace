<?php

namespace Modules\Support\Services\Contracts;

use App\Contracts\Support\ProjectTickets;
use Modules\Support\Models\Ticket;

/** Support's implementation of open tickets per project. */
final class SupportProjectTickets implements ProjectTickets
{
    /** @param list<int>|null $grantIds */
    public function openByProject(int $organizationId, ?array $grantIds = null): array
    {
        $counts = [];
        $rows = Ticket::query()
            ->where('organization_id', $organizationId)
            ->when($grantIds !== null, fn ($q) => $q->whereIn('access_id', $grantIds))->whereNotIn('status', ['resolved', 'closed'])
            ->selectRaw('project_id, count(*) as open_count')
            ->groupBy('project_id')
            ->get();
        foreach ($rows as $row) {
            $counts[(int) $row->project_id] = (int) $row->getAttribute('open_count');
        }

        return $counts;
    }
}
