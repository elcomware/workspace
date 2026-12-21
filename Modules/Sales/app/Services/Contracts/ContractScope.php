<?php

namespace Modules\Sales\Services\Contracts;

use App\Contracts\Delivery\AcceptedScope;
use App\Contracts\Sales\ProposalItem;
use Modules\Sales\Models\Contract;
use Modules\Sales\Models\ProposalLine;

final class ContractScope implements AcceptedScope
{
    public function items(int $organizationId, int $contractId): array
    {
        $signed = Contract::query()->where('organization_id', $organizationId)
            ->whereKey($contractId)->whereNotNull('signed_at')->select('proposal_id');

        $rows = ProposalLine::query()->where('organization_id', $organizationId)
            ->whereIn('proposal_id', $signed)->orderBy('position')->get();
        $items = [];
        foreach ($rows as $row) {
            $items[] = new ProposalItem($row->description, (float) $row->quantity, (float) $row->unit_price);
        }

        return $items;
    }
}
