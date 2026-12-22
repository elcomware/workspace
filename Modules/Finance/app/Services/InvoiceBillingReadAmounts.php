<?php

namespace Modules\Finance\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\Payment;
use stdClass;

/**
 * Exact Finance display evidence only. It is not an issuing or settlement service.
 *
 * @phpstan-type ExactAmountRow array{source:'issued_frozen'|'legacy_calculated',currency:string,net:string,tax:string,gross:string,received:string,balance:string}
 * @phpstan-type UnavailableRow array{source:'unavailable',currency:string}
 */
final class InvoiceBillingReadAmounts
{
    private const array ISSUED = ['issued', 'partial', 'partially_paid', 'overdue', 'paid', 'void', 'cancelled', 'written_off'];

    private const array NOT_COLLECTIBLE = ['void', 'cancelled', 'written_off'];

    /** Identifies an invoice with reviewed evidence without loading any protected amounts. */
    public function markedInvoiceIds(int $organizationId): Builder
    {
        return DB::table('issued_invoice_tax_snapshots')->where('organization_id', $organizationId)->select('invoice_id');
    }

    /**
     * Reuse the full verified reader only if the authorized selection has a frozen marker.
     *
     * @param  list<int>  $ids
     * @return array<int,ExactAmountRow|UnavailableRow>
     */
    public function forReviewedSelection(int $organizationId, array $ids): array
    {
        if ($ids === [] || ! $this->markedInvoiceIds($organizationId)->whereIntegerInRaw('invoice_id', $ids)->exists()) {
            return [];
        }
        $invoices = Invoice::query()->where('organization_id', $organizationId)->whereIntegerInRaw('id', $ids)->with(['lines', 'allocations'])->get();
        $paymentIds = $invoices->flatMap(fn (Invoice $i) => $i->allocations->pluck('payment_id'))->unique()->values()->all();
        $payments = Payment::query()->where('organization_id', $organizationId)->whereIn('id', $paymentIds)->get()->keyBy('id');

        return $this->forBillingList($organizationId, $invoices, $payments);
    }

    /**
     * @param  list<int>  $ids
     * @param  array<int,ExactAmountRow|UnavailableRow>  $evidence
     * @return array{state:'exact',amount:string,currency:string}|array{state:'unavailable'|'mixed_currency',amount:null,currency:null}
     */
    public function balanceOf(array $ids, array $evidence, ?string $currency = null): array
    {
        $sum = '0.0000';
        foreach ($ids as $id) {
            $row = $evidence[$id] ?? null;
            if ($row === null || $row['source'] === 'unavailable') {
                return ['state' => 'unavailable', 'amount' => null, 'currency' => null];
            }
            $currency ??= $row['currency'];
            if ($currency !== $row['currency']) {
                return ['state' => 'mixed_currency', 'amount' => null, 'currency' => null];
            }
            $sum = Money::add($sum, $row['balance']);
        }

        return $currency === null ? ['state' => 'unavailable', 'amount' => null, 'currency' => null]
            : ['state' => 'exact', 'amount' => $sum, 'currency' => $currency];
    }

    /**
     * @param  Collection<int,Invoice>  $invoices
     * @param  Collection<int,Payment>  $payments
     * @return array<int,ExactAmountRow|UnavailableRow>
     */
    public function forBillingList(int $organizationId, Collection $invoices, Collection $payments, bool $canReadFrozen = true): array
    {
        if ($invoices->isEmpty()) {
            return [];
        }

        // Look up markers by tenant and invoice before checking entity. Filtering
        // by entity here could disguise a mismatched marker as a legacy invoice.
        $invoiceIds = $invoices->pluck('id')->all();
        $markers = $canReadFrozen ? DB::table('issued_invoice_tax_snapshots as frozen')
            ->leftJoin('draft_invoice_tax_applications as app', function ($join): void {
                $join->on('app.organization_id', '=', 'frozen.organization_id')
                    ->on('app.legal_entity_id', '=', 'frozen.legal_entity_id')
                    ->on('app.invoice_id', '=', 'frozen.invoice_id')
                    ->on('app.id', '=', 'frozen.application_id');
            })
            ->where('frozen.organization_id', $organizationId)
            ->whereIntegerInRaw('frozen.invoice_id', $invoiceIds)
            ->get([
                'frozen.legal_entity_id', 'frozen.invoice_id', 'frozen.issued_reference', 'frozen.issue_date',
                'frozen.currency', 'frozen.net', 'frozen.tax', 'frozen.gross', 'app.currency as applied_currency',
                'app.issue_date as applied_date', 'app.net as applied_net', 'app.tax as applied_tax', 'app.gross as applied_gross',
            ])->keyBy('invoice_id')
            : $this->markedInvoiceIds($organizationId)->whereIntegerInRaw('invoice_id', $invoiceIds)->get()->keyBy('invoice_id');
        $exact = DB::getDriverName() === 'pgsql';
        $result = [];
        foreach ($invoices as $invoice) {
            $marker = $markers->get($invoice->id);
            if ($marker !== null) {
                $result[$invoice->id] = $exact && $canReadFrozen ? $this->issued($invoice, $marker, $payments) : self::unavailable($invoice);
            } elseif ($exact && ($legacy = $this->legacy($invoice, $payments)) !== null) {
                $result[$invoice->id] = $legacy;
            }
        }

        return $result;
    }

    /**
     * @param  Collection<int,Payment>  $payments
     * @return ExactAmountRow|UnavailableRow
     */
    private function issued(Invoice $invoice, stdClass $marker, Collection $payments): array
    {
        if (! in_array($invoice->status, self::ISSUED, true) || (int) $marker->legal_entity_id !== $invoice->legal_entity_id
            || (string) $marker->currency !== $invoice->currency || (string) $marker->issued_reference !== $invoice->reference
            || (string) $marker->issue_date !== $invoice->issued_on->toDateString()
            || $marker->applied_currency !== $marker->currency || $marker->applied_date !== $marker->issue_date
            || $marker->applied_net !== $marker->net || $marker->applied_tax !== $marker->tax || $marker->applied_gross !== $marker->gross
            || ! self::storedDecimal($marker->net) || ! self::storedDecimal($marker->tax) || ! self::storedDecimal($marker->gross)
            || bccomp($marker->net, '0', 4) <= 0 || bccomp(bcadd($marker->net, $marker->tax, 4), $marker->gross, 4) !== 0) {
            return self::unavailable($invoice);
        }
        $received = '0.0000';
        foreach ($invoice->allocations as $allocation) {
            $payment = $payments->get($allocation->payment_id);
            if ($payment === null || $payment->organization_id !== $invoice->organization_id
                || $payment->account_id !== $invoice->account_id || $payment->currency !== $invoice->currency
                || ! self::storedDecimal($allocation->amount) || bccomp($allocation->amount, '0', 4) <= 0
                || ! self::storedDecimal($payment->amount) || bccomp($allocation->amount, $payment->amount, 4) > 0
                || $allocation->organization_id !== $invoice->organization_id || $allocation->invoice_id !== $invoice->id) {
                return self::unavailable($invoice);
            }
            $received = bcadd($received, $allocation->amount, 4);
        }
        $balance = bcsub($marker->gross, $received, 4);
        if (bccomp($balance, '0', 4) < 0 || ($invoice->status === 'paid' && bccomp($balance, '0', 4) !== 0)) {
            return self::unavailable($invoice);
        }

        return [
            'source' => 'issued_frozen', 'currency' => $invoice->currency, 'net' => $marker->net,
            'tax' => $marker->tax, 'gross' => $marker->gross, 'received' => $received,
            'balance' => in_array($invoice->status, self::NOT_COLLECTIBLE, true) ? '0.0000' : $balance,
        ];
    }

    /**
     * @param  Collection<int,Payment>  $payments
     * @return ExactAmountRow|null
     */
    private function legacy(Invoice $invoice, Collection $payments): ?array
    {
        $gross = '0';
        $tax = '0';
        $received = '0.0000';
        foreach ($invoice->lines as $line) {
            if (! is_numeric($line->quantity) || ! is_numeric($line->unit_price) || ! is_numeric($line->tax_rate)
                || bccomp($line->quantity, '0', 6) < 0 || bccomp($line->unit_price, '0', 4) < 0 || bccomp($line->tax_rate, '0', 4) < 0) {
                return null;
            }
            $base = bcmul($line->quantity, $line->unit_price, 10);
            $lineTax = bcdiv(bcmul($base, $line->tax_rate, 14), '100', 16);
            $gross = bcadd($gross, bcadd($base, $lineTax, 16), 16);
            $tax = bcadd($tax, $lineTax, 16);
        }

        // Legacy display convention: round total and tax independently to
        // cents, and round each visible receipt before summing its display value.
        foreach ($invoice->allocations as $allocation) {
            $payment = $payments->get($allocation->payment_id);
            if ($payment === null || $payment->organization_id !== $invoice->organization_id
                || $payment->account_id !== $invoice->account_id || $payment->currency !== $invoice->currency
                || $allocation->organization_id !== $invoice->organization_id || $allocation->invoice_id !== $invoice->id
                || ! self::storedDecimal($allocation->amount) || bccomp($allocation->amount, '0', 4) < 0
                || ! self::storedDecimal($payment->amount) || bccomp($allocation->amount, $payment->amount, 4) > 0) {
                // Omit the exact candidate so mixed reviewed totals fail closed without changing legacy-only display.
                return null;
            }
            $received = bcadd($received, bcadd($allocation->amount, '0.005', 2), 4);
        }
        $gross = bcadd(bcadd($gross, '0.005', 2), '0', 4);
        $tax = bcadd(bcadd($tax, '0.005', 2), '0', 4);
        if ($invoice->status === 'paid') {
            $received = $gross;
        }
        $remainder = bcsub($gross, $received, 4);

        return [
            'source' => 'legacy_calculated', 'currency' => $invoice->currency, 'net' => bcsub($gross, $tax, 4),
            'tax' => $tax, 'gross' => $gross, 'received' => $received,
            'balance' => bccomp($remainder, '0', 4) < 0 ? '0.0000' : $remainder,
        ];
    }

    /** @phpstan-assert-if-true numeric-string $amount */
    private static function storedDecimal(mixed $amount): bool
    {
        return is_string($amount) && preg_match('/^[0-9]{1,16}\.\d{4}$/D', $amount) === 1;
    }

    /** @return UnavailableRow */
    private static function unavailable(Invoice $invoice): array
    {
        return ['source' => 'unavailable', 'currency' => $invoice->currency];
    }
}
