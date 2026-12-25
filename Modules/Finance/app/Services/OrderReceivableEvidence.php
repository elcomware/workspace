<?php

namespace Modules\Finance\Services;

use App\Contracts\Access\Approvals;
use App\Contracts\Sales\AcceptedOrderSnapshot;
use Illuminate\Support\Facades\DB;
use Modules\Finance\Models\AutomaticCheckoutPolicy;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\JournalEntry;
use Modules\Finance\Models\OrderInvoiceBinding;
use Modules\Finance\Models\OrderReceivablePolicy;

/** Verifies the recorded receivable journal, not merely invoice entry_id or payment status. */
final class OrderReceivableEvidence
{
    public function __construct(private readonly OrderInvoiceEvidence $invoices, private readonly Approvals $approvals, private readonly AutomaticCheckoutExecutionEvidence $automatic) {}

    public static function binding(OrderInvoiceBinding $link, OrderReceivablePolicy $policy, int $entryId, string $net, string $tax, string $gross): string
    {
        $facts = [$link->organization_id, $link->order_id, $link->order_line_id, $link->invoice_id, $link->binding, $policy->id, $policy->binding, $policy->activation_id, $policy->currency, $policy->receivable_account_id, $policy->revenue_account_id, $policy->tax_account_id, $policy->author_id, $policy->reviewer_id, $entryId, $net, $tax, $gross];

        if ($link->automatic_execution_id !== null) {
            return hash('sha256', json_encode(['automatic_order_receivable_v1', $link->automatic_execution_id, ...$facts, OrderIncomeScope::evidence($policy)], JSON_THROW_ON_ERROR));
        }

        return hash('sha256', json_encode($policy->scope_key === OrderIncomeScope::LEGACY ? ['order_receivable_posting_v1', ...$facts] : ['order_receivable_posting_v2', ...$facts, OrderIncomeScope::evidence($policy)], JSON_THROW_ON_ERROR));
    }

    /** Caller holds organization, seller, binding and invoice locks during any settlement write. */
    public function verified(AcceptedOrderSnapshot $order, Invoice $invoice, OrderInvoiceBinding $link): ?JournalEntry
    {
        if (DB::getDriverName() !== 'pgsql' || $invoice->entry_id === null || $link->organization_id !== $order->organizationId || $link->order_id !== $order->orderId || $link->order_line_id !== $order->lineId || $link->invoice_id !== $invoice->id || ! $this->invoices->matches($order, $invoice, $link->binding)) {
            return null;
        }
        $row = DB::table('order_receivable_postings')->where('organization_id', $order->organizationId)->where('order_id', $order->orderId)->where('invoice_id', $invoice->id)->first();
        if ($row === null || ($row->automatic_execution_id === null ? null : (int) $row->automatic_execution_id) !== $link->automatic_execution_id || (int) $row->journal_entry_id !== $invoice->entry_id || $row->currency !== $order->currency || $row->net !== $order->net || $row->tax !== $order->tax || $row->gross !== $order->total) {
            return null;
        }
        $policy = OrderReceivablePolicy::query()->where('organization_id', $order->organizationId)->where('legal_entity_id', $order->sellerId)->whereKey($row->policy_id)->first();
        if ($policy === null || ! OrderIncomeScope::matches($policy, $order) || ! in_array($policy->status, ['approved', 'revoked'], true) || $policy->currency !== $order->currency || $policy->approval_id === null || $policy->binding === null || $policy->decided_at === null || $policy->decided_at->isAfter($row->posted_at)
            || ! hash_equals((string) $row->binding, self::binding($link, $policy, $invoice->entry_id, $order->net, $order->tax, $order->total))) {
            return null;
        }
        $approval = $this->approvals->configurationState($order->organizationId, $policy->approval_id, $policy->binding);
        if ($approval === null || $approval['status'] !== 'approved' || $approval['requesterId'] !== $policy->author_id || $approval['reviewerId'] !== $policy->reviewer_id || $approval['decidedAt'] === null) {
            return null;
        }
        $execution = $link->automatic_execution_id === null ? null : $this->automatic->find($order, $link->automatic_execution_id);
        $automaticPolicy = $execution === null ? null : AutomaticCheckoutPolicy::query()->where('organization_id', $order->organizationId)->whereKey($execution->policy_id)->first();
        if (($link->automatic_execution_id === null && ($row->posted_by === null || $link->bound_by === null))
            || ($link->automatic_execution_id !== null && ($execution === null || $automaticPolicy === null || $automaticPolicy->income_policy_id !== $policy->id || $row->posted_by !== null || $link->bound_by !== null))) {
            return null;
        }
        $entry = JournalEntry::query()->ofEntity($order->organizationId, $order->sellerId)->whereKey($invoice->entry_id)->first();
        if ($entry === null || $entry->status !== 'posted' || $entry->currency !== $order->currency || $entry->journal_code !== 'VT' || $entry->reversal_of_id !== null || $entry->automatic_execution_id !== $link->automatic_execution_id || $entry->posted_by !== ($row->posted_by === null ? null : (int) $row->posted_by) || $entry->transaction_date->toDateString() !== $invoice->issued_on->toDateString()
            || JournalEntry::query()->ofEntity($order->organizationId, $order->sellerId)->where('reversal_of_id', $entry->id)->exists()) {
            return null;
        }
        $expected = [$policy->receivable_account_id => [$order->total, '0.0000'], $policy->revenue_account_id => ['0.0000', $order->net]];
        if ($order->tax !== '0.0000') {
            if ($policy->tax_account_id === null) {
                return null;
            }
            $expected[$policy->tax_account_id] = ['0.0000', $order->tax];
        }
        $actual = $entry->lines()->where('organization_id', $order->organizationId)->get();
        if ($actual->count() !== count($expected)) {
            return null;
        }
        foreach ($actual as $line) {
            if (($expected[$line->ledger_account_id] ?? null) !== [$line->debit, $line->credit] || $line->project_id !== null || $line->unit_id !== null) {
                return null;
            }
            unset($expected[$line->ledger_account_id]);
        }

        return $entry;
    }
}
