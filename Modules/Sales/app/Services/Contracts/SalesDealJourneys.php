<?php

namespace Modules\Sales\Services\Contracts;

use App\Contracts\Sales\Deal;
use App\Contracts\Sales\DealJourneys;
use Illuminate\Support\Facades\DB;

/** Sales' implementation of the core deal-journey read model. */
final class SalesDealJourneys implements DealJourneys
{
    public function deals(int $organizationId): array
    {
        $rows = DB::table('opportunities')
            ->join('accounts', 'accounts.id', '=', 'opportunities.account_id')
            ->leftJoin('contacts', 'contacts.id', '=', 'opportunities.contact_id')
            ->leftJoin('pipeline_stages', 'pipeline_stages.id', '=', 'opportunities.stage_id')
            ->where('opportunities.organization_id', $organizationId)
            ->orderByDesc('opportunities.id')
            ->get([
                'opportunities.id', 'opportunities.account_id', 'accounts.name as account', 'opportunities.title',
                'contacts.name as contact', 'opportunities.enquiry_id', 'pipeline_stages.name as stage',
                'opportunities.needs', 'opportunities.owner_id', 'opportunities.forecast', 'opportunities.currency',
                'opportunities.expected_close', 'opportunities.created_at',
            ]);

        $latest = [];
        $proposals = DB::table('proposals')
            ->where('organization_id', $organizationId)
            ->orderBy('revision')->orderBy('id')
            ->get(['id', 'opportunity_id']);
        foreach ($proposals as $p) {
            /** @var object{id: int|string, opportunity_id: int|string} $p */
            $latest[(int) $p->opportunity_id] = (int) $p->id;
        }

        $out = [];
        foreach ($rows as $r) {
            /** @var object{id: int|string, account_id: int|string, account: string, title: string, contact: string|null, enquiry_id: int|string|null, stage: string|null, needs: string, owner_id: int|string|null, forecast: string|float, currency: string, expected_close: string|null, created_at: string} $r */
            $out[] = new Deal(
                id: (int) $r->id,
                accountId: (int) $r->account_id,
                account: (string) $r->account,
                title: (string) $r->title,
                contact: $r->contact !== null ? (string) $r->contact : null,
                source: $r->enquiry_id !== null ? 'Website enquiry' : 'Direct',
                stage: (string) ($r->stage ?? 'Open'),
                needs: (string) $r->needs,
                ownerMemberId: $r->owner_id !== null ? (int) $r->owner_id : null,
                forecast: (float) $r->forecast,
                currency: (string) $r->currency,
                expectedClose: $r->expected_close !== null ? substr((string) $r->expected_close, 0, 10) : null,
                created: substr((string) $r->created_at, 0, 10),
                proposalId: $latest[(int) $r->id] ?? null,
            );
        }

        return $out;
    }
}
