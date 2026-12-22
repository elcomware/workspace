<?php

namespace Modules\Finance\Services\Contracts;

use App\Contracts\Finance\Receivables;
use App\Contracts\Workspace\PriorityContext;
use App\Contracts\Workspace\PriorityItem;
use App\Contracts\Workspace\Tally;
use Illuminate\Support\Facades\DB;
use Modules\Finance\Services\InvoiceBillingReadAmounts;

/** Finance's implementation of the core receivables read model. */
final class FinanceReceivables implements Receivables
{
    private const SETTLED = ['paid', 'void', 'cancelled', 'written_off'];

    public function __construct(private readonly InvoiceBillingReadAmounts $readAmounts) {}

    public function openInvoices(int $organizationId): Tally
    {
        $invoices = DB::table('invoices')->where('organization_id', $organizationId);

        return new Tally((clone $invoices)->whereNotIn('status', self::SETTLED)->count(), (clone $invoices)->count());
    }

    public function priorities(PriorityContext $context): array
    {
        if (! $context->can('finance.manage')) {
            return [];
        }
        $amounts = DB::table('invoice_lines')
            ->where('organization_id', $context->organizationId)
            ->selectRaw('invoice_id, sum(quantity * unit_price * (1 + coalesce(tax_rate, 0) / 100)) as amount')
            ->groupBy('invoice_id')
            ->pluck('amount', 'invoice_id');

        $invoices = DB::table('invoices')
            ->where('organization_id', $context->organizationId)
            ->whereNotIn('status', self::SETTLED)
            ->get(['id', 'reference', 'status', 'due_on', 'currency']);
        $ids = array_values($invoices->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all());
        $reviews = $this->readAmounts->forReviewedSelection($context->organizationId, $ids);

        return array_values($invoices->map(fn (object $i) => new PriorityItem(
            key: 'invoice-'.$i->id,
            group: 'Invoices',
            icon: 'ReceiptText',
            title: (string) $i->reference,
            detail: implode(' · ', [$i->reference, ucfirst((string) $i->status), match ($reviews[$i->id]['source'] ?? null) {
                'issued_frozen' => $reviews[$i->id]['gross'].' '.$reviews[$i->id]['currency'],
                'unavailable' => __('Amount unavailable'),
                default => number_format((float) ($amounts[$i->id] ?? 0), 0).' '.$i->currency,
            }]),
            href: $context->url('finance'),
            date: $i->due_on !== null ? substr((string) $i->due_on, 0, 10) : null,
            review: $i->status === 'draft',
        ))->all());
    }
}
