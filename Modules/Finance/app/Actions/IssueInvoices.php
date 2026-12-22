<?php

namespace Modules\Finance\Actions;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Access\LegalEntities;
use App\Contracts\Finance\EntityMonetaryEvidence;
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
        private readonly LegalEntities $entities,
        private readonly EntityMonetaryEvidence $evidence,
    ) {}

    /** @param  list<int>  $ids */
    public function handle(Organization $organization, Membership $actor, array $ids): int
    {
        return DB::transaction(function () use ($organization, $actor, $ids): int {
            // Same entity-before-draft lock order as SaveInvoiceDraft. Lock
            // several entities in a consistent order for batch issuance.
            $entityIds = Invoice::query()->where('organization_id', $organization->id)->whereIn('id', $ids)
                ->select('legal_entity_id')->distinct()->orderBy('legal_entity_id')->pluck('legal_entity_id');
            $currencies = [];
            foreach ($entityIds as $entityId) {
                $entity = $this->entities->lock($organization->id, (int) $entityId);
                if ($entity === null) {
                    throw ValidationException::withMessages(['ids' => 'An invoice has changed. Review the latest values.']);
                }
                $currencies[$entity->id] = $entity->currency;
            }
            $drafts = Invoice::query()->where('organization_id', $organization->id)->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            if ($drafts->count() !== count(array_unique($ids)) || $drafts->contains(fn (Invoice $i): bool => $i->status !== 'draft')) {
                throw ValidationException::withMessages(['ids' => 'An invoice has changed. Review the latest values.']);
            }
            foreach ($drafts as $invoice) {
                if (($currencies[$invoice->legal_entity_id] ?? null) !== $invoice->currency) {
                    throw ValidationException::withMessages(['currency' => __('This invoice draft uses a different currency from its legal entity.')]);
                }
            }
            foreach ($currencies as $entityId => $currency) {
                if ($this->evidence->hasCurrencyMismatch($organization->id, $entityId, $currency)) {
                    throw ValidationException::withMessages(['currency' => __('Existing financial records use another currency. Review this entity’s books before recording new amounts.')]);
                }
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
