<?php

namespace Modules\Finance\Actions;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Numbering\ReferenceNumbers;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Models\Invoice;

/** Issues draft invoices: they lock, count as revenue and become due. */
final class IssueInvoices
{
    public function __construct(
        private readonly AuditTrail $audit,
        private readonly ReferenceNumbers $numbers,
    ) {}

    /** @param  list<int>  $ids */
    public function handle(Organization $organization, Membership $actor, array $ids): int
    {
        return DB::transaction(function () use ($organization, $actor, $ids): int {
            $drafts = Invoice::query()->where('organization_id', $organization->id)->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            if ($drafts->count() !== count(array_unique($ids)) || $drafts->contains(fn (Invoice $i): bool => $i->status !== 'draft')) {
                throw ValidationException::withMessages(['ids' => 'An invoice has changed. Review the latest values.']);
            }
            $today = now()->toDateString();
            foreach ($drafts as $invoice) {
                $issuedOn = min($today, $invoice->due_on->toDateString());
                $invoice->forceFill(['status' => 'issued', 'issued_on' => $issuedOn]);
                // The invoice number is taken only now, in this transaction, so a failed issue leaves no gap.
                if (str_starts_with($invoice->reference, SaveInvoiceDraft::DRAFT_PREFIX)) {
                    $invoice->reference = $this->numbers->next($organization->id, 'invoice', $issuedOn);
                }
                $invoice->save();
                $this->audit->record($organization, $actor, 'finance.invoice.issued', 'invoice', $invoice->id, ['reference' => $invoice->reference]);
            }

            return $drafts->count();
        });
    }
}
