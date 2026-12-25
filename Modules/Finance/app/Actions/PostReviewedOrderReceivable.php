<?php

namespace Modules\Finance\Actions;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Access\LegalEntities;
use App\Contracts\Sales\AcceptedOrders;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\JournalEntry;
use Modules\Finance\Models\OrderInvoiceBinding;
use Modules\Finance\Services\AutomaticCheckoutExecutionPermit;
use Modules\Finance\Services\OrderInvoiceEvidence;
use Modules\Finance\Services\OrderReceivableEvidence;
use Modules\Finance\Services\OrderReceivablePolicies;

/** Actual approved receivable journal, separate from issue/document and later settlement. */
final class PostReviewedOrderReceivable
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly LegalEntities $entities,
        private readonly AcceptedOrders $orders,
        private readonly OrderInvoiceEvidence $invoices,
        private readonly OrderReceivablePolicies $policies,
        private readonly OrderReceivableEvidence $evidence,
        private readonly PostJournalEntry $journal,
        private readonly AuditTrail $audit,
    ) {}

    public function handle(Organization $org, Membership $actor, int $orderId, int $policyId): JournalEntry
    {
        return $this->post($org, $actor, $orderId, $policyId, null);
    }

    public function handleAutomatic(Organization $org, AutomaticCheckoutExecutionPermit $execution): JournalEntry
    {
        $execution->assertFor($org, $execution->order_id);

        return $this->post($org, null, $execution->order_id, $execution->incomePolicyId, $execution);
    }

    private function post(Organization $org, ?Membership $actor, int $orderId, int $policyId, ?AutomaticCheckoutExecutionPermit $execution): JournalEntry
    {
        return DB::transaction(function () use ($org, $actor, $orderId, $policyId, $execution): JournalEntry {
            Organization::query()->whereKey($org->id)->lockForUpdate()->firstOrFail();
            $order = $this->orders->find($org->id, $orderId);
            $seller = $order === null ? null : $this->entities->lock($org->id, $order->sellerId);
            if ($actor !== null) {
                $actor = $this->access->lockGlobalPermission($org, $actor, 'finance.manage');
            } elseif ($execution === null) {
                $this->invalid();
            }
            if (DB::getDriverName() !== 'pgsql' || config('finance-receivable.enabled') !== true || $order === null || $seller === null || $seller->status !== 'active' || $seller->currency !== $order->currency) {
                $this->invalid();
            }
            $link = OrderInvoiceBinding::query()->where('organization_id', $org->id)->where('order_id', $orderId)->lockForUpdate()->first();
            if ($link === null || $link->order_line_id !== $order->lineId || $link->automatic_execution_id !== $execution?->id) {
                $this->invalid();
            }
            $invoice = Invoice::query()->ofEntity($org->id, $seller->id)->whereKey($link->invoice_id)->lockForUpdate()->firstOrFail();
            if (! $this->invoices->matches($order, $invoice, $link->binding) || ! is_numeric($order->net) || bccomp($order->net, '0', 4) <= 0) {
                $this->invalid();
            }
            if ($invoice->entry_id !== null) {
                $entry = $this->evidence->verified($order, $invoice, $link);
                if ($entry === null || ! DB::table('order_receivable_postings')->where('organization_id', $org->id)->where('invoice_id', $invoice->id)->where('policy_id', $policyId)->where('automatic_execution_id', $execution?->id)->exists()) {
                    $this->invalid();
                }

                return $entry;
            }
            // Existing received/allocated invoices need independent reconciliation, not a new posting.
            if ($invoice->status !== 'issued' || $invoice->allocations()->exists()) {
                $this->invalid();
            }
            $activation = DB::table('issued_invoice_tax_snapshots as f')->join('draft_invoice_tax_applications as a', fn ($j) => $j->on('a.organization_id', '=', 'f.organization_id')->on('a.legal_entity_id', '=', 'f.legal_entity_id')->on('a.invoice_id', '=', 'f.invoice_id')->on('a.id', '=', 'f.application_id'))
                ->where('f.organization_id', $org->id)->where('f.invoice_id', $invoice->id)->value('a.activation_id');
            if ($activation === null || $invoice->issued_on->isAfter(now())) {
                $this->invalid();
            }
            $policy = $this->policies->lock($org, $seller, $policyId, (int) $activation, $invoice->issued_on->toDateString(), $order);
            $lines = [
                ['ledger_account_id' => $policy->receivable_account_id, 'debit' => $order->total, 'credit' => '0'],
                ['ledger_account_id' => $policy->revenue_account_id, 'debit' => '0', 'credit' => $order->net],
            ];
            if ($order->tax !== '0.0000') {
                if ($policy->tax_account_id === null) {
                    $this->invalid();
                }
                $lines[] = ['ledger_account_id' => $policy->tax_account_id, 'debit' => '0', 'credit' => $order->tax];
            }
            if ($execution !== null) {
                $entry = $this->journal->handleAutomaticReceivable($org, $execution, $invoice->id);
            } else {
                $entry = $this->journal->handle($org, $actor, ['legal_entity_id' => $seller->id, 'journal' => 'VT', 'transaction_date' => $invoice->issued_on->toDateString(), 'currency' => $invoice->currency, 'description' => $invoice->reference, 'lines' => $lines]);
            }
            DB::table('order_receivable_postings')->insert(['organization_id' => $org->id, 'order_id' => $orderId, 'invoice_id' => $invoice->id, 'policy_id' => $policy->id,
                'journal_entry_id' => $entry->id, 'posted_by' => $actor?->id, 'automatic_execution_id' => $execution?->id, 'binding' => OrderReceivableEvidence::binding($link, $policy, $entry->id, $order->net, $order->tax, $order->total), 'currency' => $order->currency,
                'net' => $order->net, 'tax' => $order->tax, 'gross' => $order->total, 'posted_at' => now()]);
            $invoice->forceFill(['entry_id' => $entry->id])->save();
            $this->audit->record($org, $actor, 'finance.order_receivable.posted', 'invoice', $invoice->id, ['order_id' => $orderId, 'entry_id' => $entry->id, 'policy_id' => $policy->id]);
            if ($this->evidence->verified($order, $invoice, $link) === null) {
                $this->invalid();
            }

            return $entry;
        });
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['invoice' => __('The reviewed order receivable is not available for posting.')]);
    }
}
