<?php

namespace Modules\Finance\Actions;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Models\JournalEntry;

/**
 * Corrects a posted entry by posting a new one with opposite amounts, in the same journal and entity.
 * The original is never changed.
 */
final class ReverseJournalEntry
{
    public function __construct(private readonly PostJournalEntry $post) {}

    public function handle(Organization $organization, Membership $actor, JournalEntry $original, ?int $periodId, string $transactionDate): JournalEntry
    {
        if ($original->organization_id !== $organization->id) {
            abort(404);
        }

        return DB::transaction(function () use ($organization, $actor, $original, $periodId, $transactionDate): JournalEntry {
            $locked = JournalEntry::query()->where('organization_id', $organization->id)->whereKey($original->id)->lockForUpdate()->with('lines')->firstOrFail();
            $alreadyReversed = JournalEntry::query()->where('organization_id', $organization->id)->where('reversal_of_id', $locked->id)->exists();
            if ($locked->status !== 'posted' || $locked->reversal_of_id !== null || $alreadyReversed) {
                throw ValidationException::withMessages(['entry' => 'This entry cannot be reversed. Only a posted entry that is not itself a reversal and was not reversed before can be reversed.']);
            }
            if ($transactionDate < $locked->transaction_date->toDateString()) {
                throw ValidationException::withMessages(['date' => 'A reversal cannot be dated before the original entry.']);
            }

            $swapped = [];
            foreach ($locked->lines as $line) {
                $swapped[] = [
                    'ledger_account_id' => $line->ledger_account_id,
                    'debit' => $line->credit,
                    'credit' => $line->debit,
                    'memo' => 'Reversal of '.$locked->reference,
                    'project_id' => $line->project_id,
                ];
            }

            return $this->post->handle($organization, $actor, [
                'period_id' => $periodId,
                'legal_entity_id' => $locked->legal_entity_id,
                'journal' => $locked->journal_code,
                'transaction_date' => $transactionDate,
                'description' => 'Reversal: '.$locked->description,
                'currency' => $locked->currency,
                'reversal_of_id' => $locked->id,
                'kind' => $locked->kind,
                'lines' => $swapped,
            ]);
        });
    }
}
