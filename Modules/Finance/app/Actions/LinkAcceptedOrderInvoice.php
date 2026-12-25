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
use Modules\Finance\Models\OrderInvoiceBinding;
use Modules\Finance\Services\AutomaticCheckoutExecutionPermit;
use Modules\Finance\Services\OrderInvoiceEvidence;

/** Explicit Finance review of an already-issued order invoice. Does not issue or pay an invoice. */
final class LinkAcceptedOrderInvoice
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly AuditTrail $audit,
        private readonly LegalEntities $entities,
        private readonly AcceptedOrders $orders,
        private readonly OrderInvoiceEvidence $evidence,
    ) {}

    public function handle(Organization $org, Membership $actor, int $orderId, int $invoiceId): OrderInvoiceBinding
    {
        return $this->link($org, $actor, $orderId, $invoiceId, null);
    }

    public function handleAutomatic(Organization $org, AutomaticCheckoutExecutionPermit $execution, int $invoiceId): OrderInvoiceBinding
    {
        $execution->assertFor($org, $execution->order_id);

        return $this->link($org, null, $execution->order_id, $invoiceId, $execution);
    }

    private function link(Organization $org, ?Membership $actor, int $orderId, int $invoiceId, ?AutomaticCheckoutExecutionPermit $execution): OrderInvoiceBinding
    {
        return DB::transaction(function () use ($org, $actor, $orderId, $invoiceId, $execution): OrderInvoiceBinding {
            Organization::query()->whereKey($org->id)->lockForUpdate()->firstOrFail();
            if ($actor !== null) {
                $actor = $this->access->lockGlobalPermission($org, $actor, 'finance.manage');
            } elseif ($execution === null) {
                $this->invalid();
            }
            $order = $this->orders->find($org->id, $orderId);
            if ($order === null) {
                $this->invalid();
            }
            $seller = $this->entities->lock($org->id, $order->sellerId);
            if ($seller === null || $seller->status !== 'active' || $seller->currency !== $order->currency) {
                $this->invalid();
            }
            $existing = OrderInvoiceBinding::query()->where('organization_id', $org->id)->where('order_id', $orderId)->lockForUpdate()->first();
            $invoice = Invoice::query()->where('organization_id', $org->id)->whereKey($invoiceId)->lockForUpdate()->first();
            if ($invoice === null || $invoice->status !== 'issued' || $invoice->allocations()->exists()) {
                $this->invalid();
            }
            $source = DB::table('issued_invoice_tax_snapshots as f')->join('draft_invoice_tax_applications as a', fn ($j) => $j->on('a.organization_id', '=', 'f.organization_id')->on('a.invoice_id', '=', 'f.invoice_id')->on('a.id', '=', 'f.application_id'))
                ->where('f.organization_id', $org->id)->where('f.invoice_id', $invoiceId)->value('a.automatic_execution_id');
            if (($source === null ? null : (int) $source) !== $execution?->id) {
                $this->invalid();
            }
            $binding = $this->evidence->binding($order, $invoice);
            if ($binding === null) {
                $this->invalid();
            }
            if ($existing !== null) {
                if ($existing->automatic_execution_id !== $execution?->id || $existing->invoice_id !== $invoiceId || $existing->order_line_id !== $order->lineId || ! $this->evidence->matches($order, $invoice, $existing->binding)) {
                    $this->invalid();
                }

                return $existing;
            }
            if (OrderInvoiceBinding::query()->where('organization_id', $org->id)->where('invoice_id', $invoiceId)->exists()) {
                $this->invalid();
            }
            $record = OrderInvoiceBinding::create([
                'organization_id' => $org->id, 'order_id' => $orderId, 'order_line_id' => $order->lineId,
                'invoice_id' => $invoiceId, 'bound_by' => $actor?->id, 'automatic_execution_id' => $execution?->id, 'binding' => $binding, 'bound_at' => now(),
            ]);
            $this->audit->record($org, $actor, 'finance.order_invoice.bound', 'order_invoice_binding', $record->id, ['order_id' => $orderId, 'invoice_id' => $invoiceId]);

            return $record;
        });
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['invoice' => __('The issued invoice does not match the accepted order and reviewed billing policy.')]);
    }
}
