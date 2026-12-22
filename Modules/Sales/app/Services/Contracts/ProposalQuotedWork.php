<?php

namespace Modules\Sales\Services\Contracts;

use App\Contracts\Sales\QuotedLine;
use App\Contracts\Sales\QuotedWork;
use Carbon\CarbonImmutable;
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

    public function summaryForPeriod(int $organizationId, string $from, string $through): array
    {
        $exact = DB::connection()->getDriverName() === 'pgsql';
        $rows = DB::table('proposal_lines')
            ->join('proposals', function ($join): void {
                $join->on('proposals.id', '=', 'proposal_lines.proposal_id')
                    ->on('proposals.organization_id', '=', 'proposal_lines.organization_id');
            })
            ->where('proposal_lines.organization_id', $organizationId)
            ->where('proposals.status', '!=', 'draft')
            ->where('proposals.created_at', '>=', $from.' 00:00:00')
            ->where('proposals.created_at', '<', CarbonImmutable::parse($through)->addDay()->toDateString().' 00:00:00')
            ->selectRaw('proposals.currency, COUNT(DISTINCT proposals.id) AS proposals')
            ->when($exact, fn ($query) => $query->selectRaw('SUM(proposal_lines.quantity * proposal_lines.unit_price) AS quoted_value'))
            ->groupBy('proposals.currency')->orderBy('proposals.currency')->get();

        return array_values($rows->map(static function (object $row) use ($exact): array {
            $amount = $exact ? (string) $row->quoted_value : null;
            if ($amount !== null && str_contains($amount, '.')) {
                $amount = rtrim(rtrim($amount, '0'), '.');
            }

            return ['currency' => (string) $row->currency, 'proposals' => (int) $row->proposals, 'quotedValue' => $amount];
        })->all());
    }
}
