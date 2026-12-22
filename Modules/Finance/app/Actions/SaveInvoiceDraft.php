<?php

namespace Modules\Finance\Actions;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Access\LegalEntities;
use App\Contracts\Delivery\ProjectPortfolio;
use App\Contracts\Finance\EntityMonetaryEvidence;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\InvoiceLine;

/** Creates or edits a draft invoice billing one project for one piece of work. */
final class SaveInvoiceDraft
{
    /** A draft has no invoice number yet: it gets one when it is issued. This placeholder only keeps the row unique. */
    public const string DRAFT_PREFIX = 'DRAFT-';

    public function __construct(
        private readonly ProjectPortfolio $projects,
        private readonly AuditTrail $audit,
        private readonly LegalEntities $entities,
        private readonly EntityMonetaryEvidence $evidence,
    ) {}

    /** @param  array{project_id: int, title: string, amount: float|int|string, due: string}  $data */
    public function handle(Organization $organization, Membership $actor, array $data, ?Invoice $invoice = null, ?int $entityId = null): Invoice
    {
        $project = null;
        foreach ($this->projects->projects($organization->id) as $candidate) {
            if ($candidate->id === $data['project_id']) {
                $project = $candidate;
            }
        }
        if ($project === null) {
            throw ValidationException::withMessages(['projectId' => 'This project is unavailable. Choose a different project.']);
        }
        if ($invoice !== null && ($invoice->organization_id !== $organization->id || $invoice->status !== 'draft'
            || ($entityId !== null && $entityId !== $invoice->legal_entity_id))) {
            throw ValidationException::withMessages(['title' => 'This invoice changed. Reopen the draft before editing.']);
        }

        return DB::transaction(function () use ($organization, $actor, $data, $invoice, $project, $entityId): Invoice {
            $entity = $this->entities->lock($organization->id, $invoice !== null ? $invoice->legal_entity_id : $entityId);
            if ($entity === null) {
                throw ValidationException::withMessages(['entity' => __('Choose the legal entity this invoice belongs to.')]);
            }
            if ($invoice !== null) {
                $invoice = Invoice::query()->ofEntity($organization->id, $entity->id)->whereKey($invoice->id)->lockForUpdate()->first();
                if ($invoice === null || $invoice->status !== 'draft') {
                    throw ValidationException::withMessages(['title' => 'This invoice changed. Reopen the draft before editing.']);
                }
                if ($invoice->currency !== $entity->currency) {
                    throw ValidationException::withMessages(['currency' => __('This invoice draft uses a different currency from its legal entity.')]);
                }
            }
            if ($this->evidence->hasCurrencyMismatch($organization->id, $entity->id, $entity->currency)) {
                throw ValidationException::withMessages(['currency' => __('Existing financial records use another currency. Review this entity’s books before recording new amounts.')]);
            }
            $today = now()->toDateString();
            $due = $data['due'];
            $invoice ??= new Invoice([
                'organization_id' => $organization->id,
                'reference' => self::DRAFT_PREFIX.Str::upper(Str::random(10)),
                'status' => 'draft',
                'entry_id' => null,
                'legal_entity_id' => $entity->id,
            ]);
            $invoice->fill([
                'account_id' => $project->accountId,
                'project_id' => $project->id,
                'issued_on' => min($today, $due),
                'due_on' => $due,
                'currency' => $entity->currency,
            ])->save();

            InvoiceLine::query()->where('organization_id', $organization->id)->where('invoice_id', $invoice->id)->delete();
            InvoiceLine::create([
                'organization_id' => $organization->id,
                'invoice_id' => $invoice->id,
                'description' => trim($data['title']),
                'offer_id' => null,
                'quantity' => '1',
                'unit_price' => number_format((float) $data['amount'], 4, '.', ''),
                'tax_rate' => '0',
            ]);

            $this->audit->record($organization, $actor, 'finance.invoice.drafted', 'invoice', $invoice->id, ['reference' => $invoice->reference]);

            return $invoice;
        });
    }
}
