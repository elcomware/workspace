<?php

namespace Modules\Finance\Services\Contracts;

use App\Contracts\Finance\ClientInvoice;
use App\Contracts\Finance\ClientInvoices;
use Illuminate\Support\Facades\DB;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Services\InvoiceBillingReadAmounts;

final class IssuedClientInvoices implements ClientInvoices
{
    // Keep floats in the legacy transport, but only after exact cent checks.
    // This cap also keeps SQLite's nonnegative integer ten-thousandths < 2^53.
    private const string MAX_LEGACY = '100000000000';

    public function __construct(private readonly InvoiceBillingReadAmounts $readAmounts) {}

    /** @return list<ClientInvoice> */
    public function issued(int $organizationId, int $accountId, int $projectId): array
    {
        $result = [];
        $invoices = Invoice::query()->where('organization_id', $organizationId)
            ->where('account_id', $accountId)->where('project_id', $projectId)->whereIn('status', ['issued', 'paid', 'partial', 'partially_paid', 'overdue'])
            ->orderByDesc('issued_on')->orderByDesc('id')->get();
        if ($invoices->isEmpty()) {
            return [];
        }
        // Review markers prevent a legacy guess. This reader does not have
        // authority to publish frozen amounts or their evidence to clients.
        $marked = $this->readAmounts->markedInvoiceIds($organizationId)
            ->whereIntegerInRaw('invoice_id', $invoices->modelKeys())->pluck('invoice_id')->flip();
        $legacy = $invoices->reject(static fn (Invoice $invoice): bool => $marked->has($invoice->id))->load(['lines', 'allocations.payment']);
        $paymentIds = [];
        foreach ($legacy as $invoice) {
            foreach ($invoice->allocations as $allocation) {
                $payment = $allocation->payment;
                if ($payment !== null && $payment->organization_id === $organizationId && $payment->account_id === $accountId) {
                    $paymentIds[$payment->id] = true;
                }
            }
        }
        $totals = $this->paymentTotals($organizationId, array_keys($paymentIds));
        $sqlite = DB::getDriverName() === 'sqlite';
        foreach ($invoices as $invoice) {
            if ($marked->has($invoice->id)) {
                $result[] = $this->unavailable($invoice);

                continue;
            }
            $receipts = [];
            $received = '0.0000';
            foreach ($invoice->allocations as $allocation) {
                $payment = $allocation->payment;
                $allocated = self::rawDecimal($allocation->getRawOriginal('amount'), 4, $sqlite);
                $paid = self::rawDecimal($payment?->getRawOriginal('amount'), 4, $sqlite);
                if ($payment === null || $payment->organization_id !== $organizationId || $payment->account_id !== $accountId || $payment->currency !== $invoice->currency
                    || $allocation->organization_id !== $organizationId || $allocation->invoice_id !== $invoice->id
                    || $allocated === null || $paid === null
                    || bccomp($allocated, '0', 4) <= 0 || bccomp($paid, '0', 4) <= 0
                    || bccomp($paid, self::MAX_LEGACY, 4) >= 0
                    || ! isset($totals[$payment->id]) || bccomp($totals[$payment->id], $paid, 4) > 0
                    || bccomp($allocated, $paid, 4) > 0) {
                    $result[] = $this->unavailable($invoice);

                    continue 2;
                }
                $received = bcadd($received, $allocated, 4);
                // A payment can cover other projects. Only disclose this invoice's share.
                $receipts[] = ['reference' => $payment->reference, 'paid' => $payment->paid_on->toDateString(), 'method' => $payment->method, 'amount' => (float) $allocated];
            }
            $legacyAmounts = self::legacyAmounts($invoice, $sqlite);
            $total = $legacyAmounts['gross'] ?? null;
            // A valid historical sub-cent difference need not contradict the cent display.
            if ($total === null || bccomp(bcadd($received, '0.005', 2), $total, 2) > 0) {
                $result[] = $this->unavailable($invoice);

                continue;
            }
            $remaining = bcsub($total, $received, 4);
            $balance = $invoice->status === 'paid' || bccomp($remaining, '0', 4) <= 0 ? 0.0 : (float) bcadd($remaining, '0.005', 2);
            $result[] = new ClientInvoice((string) $invoice->id, $invoice->reference, $invoice->issued_on->toDateString(), $invoice->due_on->toDateString(), $invoice->currency, (float) $total, $balance, $balance <= 0 ? 'Paid' : ($invoice->due_on->lt(today()) ? 'Overdue' : ($balance < (float) $total ? 'Part paid' : 'Issued')), $legacyAmounts['lines'], $receipts);
        }

        return $result;
    }

    /**
     * One aggregate, scoped to visible payments but not their project, to
     * prove the payment covers all allocations. Never project these totals.
     *
     * @param  list<int>  $ids
     * @return array<int, numeric-string>
     */
    private function paymentTotals(int $organizationId, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $driver = DB::getDriverName();
        if (! in_array($driver, ['pgsql', 'sqlite'], true)) {
            return [];
        }
        $raw = $driver === 'pgsql'
            ? 'sum(amount) as allocated_total'
            : 'total(round(amount * 10000)) as allocated_total';
        $query = DB::table('allocations')->where('organization_id', $organizationId)
            ->whereIntegerInRaw('payment_id', $ids)->groupBy('payment_id')
            ->select('payment_id')->selectRaw('min(amount) as least_amount')->selectRaw($raw);
        if ($driver === 'sqlite') {
            // Affinity alone allows corrupt text and excess decimal places.
            $query->selectRaw("sum(case when typeof(amount) not in ('integer','real') or amount != round(amount, 4) then 1 else 0 end) as malformed");
        }
        $rows = $query->get();
        $result = [];
        foreach ($rows as $row) {
            if (! is_numeric($row->least_amount) || (float) $row->least_amount <= 0) {
                continue;
            }
            if ($driver === 'sqlite') {
                // Each round operand derives from a positive value within
                // safe range if its nonnegative aggregate fits this bound.
                if ((int) $row->malformed !== 0 || ! is_numeric($row->allocated_total) || (float) $row->allocated_total <= 0
                    || (float) $row->allocated_total >= 1000000000000000.0) {
                    continue;
                }
                $result[(int) $row->payment_id] = bcdiv(sprintf('%.0F', (float) $row->allocated_total), '10000', 4);
            } elseif (is_string($row->allocated_total) && self::storedAmount($row->allocated_total)) {
                $result[(int) $row->payment_id] = $row->allocated_total;
            }
        }

        return $result;
    }

    /** @return array{gross:numeric-string,lines:list<array{description:string,quantity:string,price:string,taxRate:string}>}|null */
    private static function legacyAmounts(Invoice $invoice, bool $sqlite): ?array
    {
        $gross = '0';
        $lines = [];
        foreach ($invoice->lines as $line) {
            $quantity = self::rawDecimal($line->getRawOriginal('quantity'), 6, $sqlite);
            $price = self::rawDecimal($line->getRawOriginal('unit_price'), 4, $sqlite);
            $rate = self::rawDecimal($line->getRawOriginal('tax_rate'), 4, $sqlite);
            if ($quantity === null || $price === null || $rate === null || bccomp($price, self::MAX_LEGACY, 4) >= 0) {
                return null;
            }
            $base = bcmul($quantity, $price, 10);
            $tax = bcdiv(bcmul($base, $rate, 14), '100', 16);
            $gross = bcadd($gross, bcadd($base, $tax, 16), 16);
            $lines[] = ['description' => $line->description, 'quantity' => $quantity, 'price' => $price, 'taxRate' => $rate];
        }
        $rounded = bcadd($gross, '0.005', 2);

        return bccomp($rounded, self::MAX_LEGACY, 2) < 0 ? ['gross' => $rounded, 'lines' => $lines] : null;
    }

    /** @return numeric-string|null */
    private static function rawDecimal(mixed $raw, int $scale, bool $sqlite): ?string
    {
        if ($sqlite) {
            if ((! is_int($raw) && ! is_float($raw)) || ! is_finite((float) $raw)
                || $raw < 0 || $raw * (10 ** $scale) >= 1000000000000000.0
                || (float) $raw !== round((float) $raw, $scale)) {
                return null;
            }
            $raw = sprintf('%.*F', $scale, $raw);
        }

        // Bypass Eloquent decimal casts: PostgreSQL numeric NaN and malformed
        // SQLite storage must not throw or be interpreted as a zero amount.
        return is_string($raw) && is_numeric($raw) && preg_match('/^[0-9]{1,16}\.\d{'.$scale.'}$/D', $raw) === 1 ? $raw : null;
    }

    /** @phpstan-assert-if-true numeric-string $amount */
    private static function storedAmount(string $amount): bool
    {
        return preg_match('/^[0-9]{1,16}\.\d{4}$/D', $amount) === 1;
    }

    private function unavailable(Invoice $invoice): ClientInvoice
    {
        return new ClientInvoice((string) $invoice->id, $invoice->reference, $invoice->issued_on->toDateString(), $invoice->due_on->toDateString(), $invoice->currency, null, null, 'Unavailable', amountState: 'unavailable');
    }
}
