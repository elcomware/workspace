<?php

namespace Modules\Finance\Actions;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\LegalEntities;
use App\Contracts\Finance\EntityMonetaryEvidence;
use App\Contracts\Sales\AcceptedOrders;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\OrderInvoiceBinding;
use Modules\Finance\Services\AutomaticCheckoutExecutionPermit;
use Modules\Finance\Services\OrderInvoiceEvidence;
use Modules\Finance\Services\ReviewedInvoiceDraftTax;

/** Creates exactly one projectless, reviewed invoice for a canonical accepted order. */
final class CreateReviewedOrderInvoice
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly LegalEntities $entities,
        private readonly EntityMonetaryEvidence $monetaryEvidence,
        private readonly AcceptedOrders $orders,
        private readonly OrderInvoiceEvidence $evidence,
        private readonly ReviewedInvoiceDraftTax $tax,
        private readonly IssueInvoices $issue,
    ) {}

    public function handle(Organization $org, Membership $actor, int $orderId, int $activationId, string $dueOn, string $locale = 'en'): Invoice
    {
        return $this->create($org, $actor, $orderId, $activationId, $dueOn, $locale, null);
    }

    public function handleAutomatic(Organization $org, AutomaticCheckoutExecutionPermit $execution): Invoice
    {
        $execution->assertFor($org, $execution->order_id);

        return $this->create($org, null, $execution->order_id, $execution->activationId, $execution->dueOn, $execution->locale, $execution);
    }

    private function create(Organization $org, ?Membership $actor, int $orderId, int $activationId, string $dueOn, string $locale, ?AutomaticCheckoutExecutionPermit $execution): Invoice
    {
        return DB::transaction(function () use ($org, $actor, $orderId, $activationId, $dueOn, $locale, $execution): Invoice {
            Organization::query()->whereKey($org->id)->lockForUpdate()->firstOrFail();
            $order = $this->orders->find($org->id, $orderId);
            $seller = $order === null ? null : $this->entities->lock($org->id, $order->sellerId);
            if ($actor !== null) {
                $actor = $this->access->lockGlobalPermission($org, $actor, 'finance.manage');
            } elseif ($execution === null) {
                $this->invalid();
            }
            if (DB::getDriverName() !== 'pgsql' || config('finance-estimates.reviewed_order_invoice_issuance') !== true) {
                throw ValidationException::withMessages(['invoice' => __('Reviewed order invoice issuance is not available.')]);
            }
            $today = now()->toDateString();
            if ($order === null || ! is_numeric($order->net) || bccomp($order->net, '0', 4) <= 0
                || ! preg_match('/^\d{4}-\d{2}-\d{2}$/D', $dueOn)
                || ! checkdate((int) substr($dueOn, 5, 2), (int) substr($dueOn, 8, 2), (int) substr($dueOn, 0, 4))
                || ! in_array($locale, ['en', 'fr'], true) || $activationId < 1) {
                $this->invalid();
            }
            if ($seller === null || $seller->status !== 'active' || $seller->currency !== $order->currency) {
                $this->invalid();
            }
            $existing = OrderInvoiceBinding::query()->where('organization_id', $org->id)->where('order_id', $orderId)->lockForUpdate()->first();
            if ($existing !== null) {
                $invoice = Invoice::query()->where('organization_id', $org->id)->whereKey($existing->invoice_id)->lockForUpdate()->firstOrFail();
                $applied = DB::table('issued_invoice_tax_snapshots as i')
                    ->join('draft_invoice_tax_applications as a', fn ($j) => $j->on('a.organization_id', '=', 'i.organization_id')->on('a.legal_entity_id', '=', 'i.legal_entity_id')->on('a.invoice_id', '=', 'i.invoice_id')->on('a.id', '=', 'i.application_id'))
                    ->where('i.organization_id', $org->id)->where('i.invoice_id', $invoice->id)->value('a.activation_id');
                if ($existing->automatic_execution_id !== $execution?->id || ! $this->evidence->matches($order, $invoice, $existing->binding) || (int) $applied !== $activationId || $invoice->due_on->toDateString() !== $dueOn) {
                    $this->invalid();
                }

                return $invoice;
            }
            if ($dueOn < $today || $order->buyerAcceptedOn > $today || $this->monetaryEvidence->hasCurrencyMismatch($org->id, $seller->id, $order->currency)) {
                $this->invalid();
            }
            // A same commercial line already in an unbound draft or issued invoice may
            // be the order's existing document. Require explicit Finance review/linkage.
            $candidate = Invoice::query()->ofEntity($org->id, $seller->id)->where('account_id', $order->accountId)->where('currency', $order->currency)
                ->whereNotIn('status', ['void', 'cancelled', 'written_off'])
                ->whereHas('lines', fn ($q) => $q->where('organization_id', $org->id)->where('offer_id', $order->offerId)->where('quantity', '1')->where('unit_price', $order->net))
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('order_invoice_bindings as b')->whereColumn('b.organization_id', 'invoices.organization_id')->whereColumn('b.invoice_id', 'invoices.id'))->exists();
            if ($candidate) {
                throw ValidationException::withMessages(['invoice' => __('Review the existing invoice for this buyer and offer before creating another.')]);
            }
            $treatment = DB::table('reviewed_invoice_tax_activations as a')
                ->join('invoice_tax_policy_versions as v', fn ($j) => $j->on('v.organization_id', '=', 'a.organization_id')->on('v.legal_entity_id', '=', 'a.legal_entity_id')->on('v.id', '=', 'a.version_id'))
                ->where('a.organization_id', $org->id)->where('a.legal_entity_id', $seller->id)->where('a.id', $activationId)->value('v.treatment');
            if (! is_string($treatment)) {
                $this->invalid();
            }
            $invoice = Invoice::query()->create([
                'organization_id' => $org->id, 'legal_entity_id' => $seller->id, 'account_id' => $order->accountId,
                'project_id' => null, 'reference' => SaveInvoiceDraft::DRAFT_PREFIX.Str::upper((string) Str::ulid()),
                'issued_on' => $today, 'due_on' => $dueOn, 'currency' => $order->currency, 'status' => 'draft',
            ]);
            $invoice->lines()->create(['organization_id' => $org->id, 'description' => $locale === 'fr' ? $order->titleFr : $order->titleEn,
                'offer_id' => $order->offerId, 'quantity' => '1.000000', 'unit_price' => $order->net, 'tax_rate' => '0.0000']);
            if ($execution !== null) {
                $applied = $this->tax->applyAutomaticOrder($org, $execution, $order, $invoice->id, $treatment);
                $applicationId = $applied['application']['id'] ?? null;
                if (! is_int($applicationId)) {
                    $this->invalid();
                }

                return $this->issue->handleAutomaticOrder($org, $execution, $invoice->id, $applicationId);
            }
            $revision = $this->tax->state($org, $actor, $seller->id, $invoice->id)['draftRevision'];
            if (! is_string($revision)) {
                $this->invalid();
            }
            $applied = $this->tax->applyOrder($org, $actor, $order, $invoice->id, $activationId, $treatment, $today, $revision);
            $applicationId = $applied['application']['id'] ?? null;
            if (! is_int($applicationId)) {
                $this->invalid();
            }

            return $this->issue->handleReviewedOrder($org, $actor, $orderId, $invoice->id, $applicationId);
        });
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['invoice' => __('The accepted order does not match the reviewed invoice tax policy.')]);
    }
}
