<?php

namespace Modules\Sales\Services\Contracts;

use App\Contracts\Sales\ClientCorrespondence;
use App\Contracts\Sales\CorrespondentClient;
use App\Contracts\Sales\ProposalItem;
use App\Contracts\Sales\ProposalLetter;
use Modules\Sales\Models\Account;
use Modules\Sales\Models\Contact;
use Modules\Sales\Models\Opportunity;
use Modules\Sales\Models\Proposal;
use Modules\Sales\Models\ProposalLine;

final class SalesClientCorrespondence implements ClientCorrespondence
{
    public function clients(int $organizationId): array
    {
        $accounts = Account::query()
            ->where('organization_id', $organizationId)
            ->with([
                'contacts' => fn ($q) => $q->orderBy('id'),
                'opportunities' => fn ($q) => $q->orderByDesc('id'),
            ])
            ->orderBy('name')
            ->get();

        $rows = [];
        foreach ($accounts as $account) {
            /** @var Contact|null $contact */
            $contact = $account->contacts->first();
            /** @var Opportunity|null $latest */
            $latest = $account->opportunities->first();
            $rows[] = new CorrespondentClient(
                $account->id,
                $account->name,
                $contact !== null ? $contact->name : $account->name,
                $contact?->email,
                $latest !== null ? $latest->needs : '',
                $latest !== null ? $latest->outputs : '',
                array_values($account->opportunities->map(static fn (Opportunity $o): string => $o->title)->all()),
            );
        }

        return $rows;
    }

    public function proposals(int $organizationId): array
    {
        $proposals = Proposal::query()
            ->where('organization_id', $organizationId)
            ->with(['opportunity', 'lines' => fn ($q) => $q->orderBy('position')])
            ->orderByDesc('revision')
            ->orderByDesc('id')
            ->get()
            ->unique('reference')
            ->sortByDesc('id');

        $rows = [];
        foreach ($proposals as $proposal) {
            $items = [];
            foreach ($proposal->lines as $line) {
                /** @var ProposalLine $line */
                $items[] = new ProposalItem($line->description, (float) $line->quantity, (float) $line->unit_price);
            }
            $rows[] = new ProposalLetter(
                $proposal->id,
                $proposal->opportunity->account_id,
                $proposal->title ?? $proposal->opportunity->title,
                $proposal->reference,
                $proposal->status,
                $proposal->currency,
                $proposal->expires_on->toDateString(),
                $proposal->terms,
                $items,
            );
        }

        return $rows;
    }
}
