<?php

namespace Modules\Sales\Services\Contracts;

use App\Contracts\Sales\QuotedLine;
use App\Contracts\Sales\QuotedWork;
use Illuminate\Support\Facades\DB;

final class ProposalQuotedWork implements QuotedWork
{
    public function linesForYear(int $organizationId, int $year): array
    {
        return array_values(DB::table('proposal_lines')
            ->join('proposals', 'proposals.id', '=', 'proposal_lines.proposal_id')
            ->where('proposal_lines.organization_id', $organizationId)
            ->where('proposals.status', '!=', 'draft')
            ->whereBetween('proposals.created_at', [$year.'-01-01 00:00:00', $year.'-12-31 23:59:59'])
            ->get(['proposal_lines.offer_id', 'proposal_lines.quantity', 'proposal_lines.unit_price', 'proposals.status', 'proposals.currency'])
            ->map(static fn (object $line): QuotedLine => new QuotedLine(
                $year,
                $line->offer_id === null ? null : (int) $line->offer_id,
                (float) $line->quantity * (float) $line->unit_price,
                (float) $line->quantity,
                (string) $line->status,
                (string) $line->currency,
            ))
            ->all());
    }
}
