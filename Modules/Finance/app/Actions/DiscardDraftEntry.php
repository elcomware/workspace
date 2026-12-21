<?php

namespace Modules\Finance\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Models\JournalEntry;

/** Throws away a draft entry that was never posted. It is marked as discarded and stays on record. */
final class DiscardDraftEntry
{
    public function __construct(private readonly AuditTrail $audit) {}

    public function handle(Organization $organization, Membership $actor, JournalEntry $entry): JournalEntry
    {
        return DB::transaction(function () use ($organization, $actor, $entry): JournalEntry {
            $locked = JournalEntry::query()->where('organization_id', $organization->id)->whereKey($entry->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'draft') {
                throw ValidationException::withMessages(['entry' => 'Only a draft entry can be discarded. A posted entry is corrected with a reversal.']);
            }
            $locked->forceFill(['status' => 'void'])->save();
            $this->audit->record($organization, $actor, 'finance.journal.discarded', 'journal_entry', $locked->id, ['reference' => $locked->reference]);

            return $locked;
        });
    }
}
