<?php

namespace Modules\Finance\Actions;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Access\LegalEntities;
use App\Contracts\Finance\EntityMonetaryEvidence;
use App\Contracts\Numbering\ReferenceNumbers;
use App\Contracts\Sales\AcceptedOrders;
use App\Contracts\Sales\AcceptedOrderSnapshot;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\InvoiceLine;
use Modules\Finance\Services\AutomaticCheckoutExecutionPermit;
use Modules\Finance\Services\ReviewedInvoiceApplicationPolicy;
use Modules\Finance\Services\ReviewedInvoiceDraftTax;
use stdClass;

/** Issues draft invoices: they lock, count as revenue and become due. */
final class IssueInvoices
{
    public function __construct(
        private readonly AuditTrail $audit,
        private readonly ReferenceNumbers $numbers,
        private readonly LegalEntities $entities,
        private readonly EntityMonetaryEvidence $evidence,
        private readonly AccessControl $access,
        private readonly AcceptedOrders $orders,
        private readonly ReviewedInvoiceApplicationPolicy $policies,
        private readonly LinkAcceptedOrderInvoice $link,
    ) {}

    /** @param  list<int>  $ids */
    public function handle(Organization $organization, Membership $actor, array $ids): int
    {
        return $this->issue($organization, $actor, $ids, null, null, null);
    }

    /** Exact order-only freeze and binding. Generic issuance never bypasses this path. */
    public function handleReviewedOrder(Organization $org, Membership $actor, int $orderId, int $invoiceId, int $applicationId): Invoice
    {
        return DB::transaction(function () use ($org, $actor, $orderId, $invoiceId, $applicationId): Invoice {
            Organization::query()->whereKey($org->id)->lockForUpdate()->firstOrFail();
            $order = $this->orders->find($org->id, $orderId);
            if ($order !== null) {
                $this->entities->lock($org->id, $order->sellerId);
            }
            $actor = $this->access->lockGlobalPermission($org, $actor, 'finance.manage');
            if ($order === null || DB::getDriverName() !== 'pgsql' || config('finance-estimates.reviewed_order_invoice_issuance') !== true) {
                $this->reviewedRequired();
            }
            $this->issue($org, $actor, [$invoiceId], $order, $applicationId, null);
            $this->link->handle($org, $actor, $orderId, $invoiceId);

            return Invoice::query()->where('organization_id', $org->id)->whereKey($invoiceId)->firstOrFail();
        });
    }

    public function handleAutomaticOrder(Organization $org, AutomaticCheckoutExecutionPermit $execution, int $invoiceId, int $applicationId): Invoice
    {
        $execution->assertFor($org, $execution->order_id);
        $order = $this->orders->find($org->id, $execution->order_id);
        if ($order === null) {
            $this->reviewedRequired();
        }
        $this->issue($org, null, [$invoiceId], $order, $applicationId, $execution);
        $this->link->handleAutomatic($org, $execution, $invoiceId);

        return Invoice::query()->where('organization_id', $org->id)->whereKey($invoiceId)->firstOrFail();
    }

    /** @param list<int> $ids */
    private function issue(Organization $organization, ?Membership $actor, array $ids, ?AcceptedOrderSnapshot $order, ?int $applicationId, ?AutomaticCheckoutExecutionPermit $execution): int
    {
        return DB::transaction(function () use ($organization, $actor, $ids, $order, $applicationId, $execution): int {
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
            $applications = DB::table('draft_invoice_tax_applications')->where('organization_id', $organization->id)
                ->whereIn('invoice_id', $ids);
            if ($order === null && $applications->exists()) {
                $this->reviewedRequired();
            }
            $reviewed = null;
            if ($order !== null) {
                $invoice = $drafts->sole();
                $reviewed = $applications->where('legal_entity_id', $order->sellerId)->where('invoice_id', $invoice->id)->latest('id')->first();
                if ($reviewed === null || ($reviewed->automatic_execution_id === null ? null : (int) $reviewed->automatic_execution_id) !== $execution?->id || (int) $reviewed->id !== $applicationId || ! $this->exactOrderApplication($organization, $order, $invoice, $reviewed, $today)) {
                    $this->reviewedRequired();
                }
            }
            foreach ($drafts as $invoice) {
                $issuedOn = min($today, $invoice->due_on->toDateString());
                $invoice->forceFill(['status' => 'issued', 'issued_on' => $issuedOn]);
                // The invoice number is taken only now, in this transaction, so a failed issue leaves no gap.
                if (str_starts_with($invoice->reference, SaveInvoiceDraft::DRAFT_PREFIX)) {
                    $invoice->reference = $this->numbers->next($organization->id, 'invoice', $issuedOn);
                }
                $invoice->save();
                if ($reviewed !== null) {
                    DB::table('issued_invoice_tax_snapshots')->insert([
                        'organization_id' => $organization->id, 'legal_entity_id' => $invoice->legal_entity_id, 'invoice_id' => $invoice->id,
                        'application_id' => $reviewed->id, 'issued_reference' => $invoice->reference, 'issue_date' => $issuedOn,
                        'currency' => $invoice->currency, 'net' => $reviewed->net, 'tax' => $reviewed->tax, 'gross' => $reviewed->gross, 'frozen_at' => now(),
                    ]);
                }
                $this->audit->record($organization, $actor, 'finance.invoice.issued', 'invoice', $invoice->id, ['reference' => $invoice->reference]);
            }

            return $drafts->count();
        });
    }

    private function exactOrderApplication(Organization $org, AcceptedOrderSnapshot $order, Invoice $invoice, stdClass $app, string $today): bool
    {
        $seller = $this->entities->find($org->id, $order->sellerId);
        $lines = $invoice->lines()->where('organization_id', $org->id)->limit(2)->get();
        $line = $lines->first();
        if ($seller === null || $seller->status !== 'active' || $invoice->legal_entity_id !== $order->sellerId
            || $invoice->account_id !== $order->accountId || $invoice->project_id !== null || $invoice->entry_id !== null
            || $invoice->currency !== $order->currency || $invoice->currency !== $seller->currency || $invoice->due_on->toDateString() < $today
            || $order->buyerAcceptedOn > $today || $invoice->allocations()->exists() || ! str_starts_with($invoice->reference, SaveInvoiceDraft::DRAFT_PREFIX)
            || $lines->count() !== 1 || ! $line instanceof InvoiceLine || $line->offer_id !== $order->offerId
            || $line->quantity !== '1.000000' || $line->unit_price !== $order->net || $line->tax_rate !== '0.0000'
            || ! in_array($line->description, [$order->titleEn, $order->titleFr], true)
            || (int) $app->line_id !== $line->id || $app->currency !== $order->currency || $app->issue_date !== $today
            || $app->net !== $order->net || $app->tax !== $order->tax || $app->gross !== $order->total || $app->rate !== $order->taxRate
            || $app->quantity !== $line->quantity || $app->unit_price !== $line->unit_price
            || ! hash_equals((string) $app->draft_fingerprint, ReviewedInvoiceDraftTax::fingerprint($invoice, $line))) {
            return false;
        }
        $policy = $this->policies->current($org, $seller, $today, (string) $app->treatment, (int) $app->activation_id);
        $frozen = json_decode((string) $app->policy_evidence, true);

        return $policy !== null && is_array($frozen) && $policy['sourceReference'] === $order->taxPolicy && $policy['rate'] === $order->taxRate
            && $policy['mode'] === 'half_up' && $policy['scale'] === $order->minorUnits
            && ($frozen['algorithm'] ?? null) === 'exclusive_net_line_v1' && ($frozen['version_id'] ?? null) === $policy['versionId']
            && ($frozen['approval_id'] ?? null) === $policy['approvalId'] && ($frozen['review_fingerprint'] ?? null) === $policy['reviewFingerprint']
            && ($frozen['source_reference'] ?? null) === $policy['sourceReference'] && ($frozen['source_revision'] ?? null) === $policy['sourceRevision']
            && ($frozen['rounding_mode'] ?? null) === $policy['mode'] && ($frozen['rounding_scale'] ?? -1) === $policy['scale'];
    }

    private function reviewedRequired(): never
    {
        throw ValidationException::withMessages(['invoice' => __('This reviewed draft requires exact order invoice issuance.')]);
    }
}
