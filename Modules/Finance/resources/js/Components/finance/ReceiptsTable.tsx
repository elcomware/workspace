import type { BillingState } from './invoice-utils';
import { DataTable } from '@/components/v11/DataTable';
import { actionIcons } from '@/components/v11/actionIcons';
import { invoiceNumber } from './invoice-utils';
import { useT } from '@/lib/i18n';

export function ReceiptsTable({ b }: { b: BillingState }) {
    const { formatter, payments, setPrinted } = b;
    const { t } = useT();
    const hasReviewed = payments.some(
        (receipt) => receipt.readAmount !== undefined,
    );

    return (
        <DataTable
            rows={payments}
            title="Payment ledger"
            empty="No payments recorded in this view."
            columns={[
                {
                    key: 'ref',
                    label: 'Reference',
                    value: (r) => r.reference,
                },
                {
                    key: 'date',
                    label: 'Received',
                    value: (r) => r.date,
                    render: (r) =>
                        r.date ? formatter.date(r.date) : 'Before tracking',
                },
                {
                    key: 'client',
                    label: 'Client',
                    value: (r) => r.invoice.client || 'Unlinked',
                    filter: true,
                },
                {
                    key: 'invoice',
                    label: 'Invoice',
                    value: (r) => invoiceNumber(r.invoice.reference),
                },
                {
                    key: 'author',
                    label: 'Recorded by',
                    value: (r) => r.author,
                    filter: true,
                },
                {
                    key: 'amount',
                    phone: hasReviewed ? ('meta' as const) : undefined,
                    label: 'Receipt',
                    value: (r) =>
                        r.readAmount
                            ? r.readAmount.state === 'exact'
                                ? r.readAmount.amount
                                : ''
                            : r.amount,
                    sortable: !hasReviewed,
                    render: (r) =>
                        r.readAmount
                            ? r.readAmount.state === 'exact'
                                ? formatter.decimal(r.readAmount.amount) +
                                  ' ' +
                                  r.readAmount.currency
                                : t('Amount unavailable')
                            : formatter.money(r.amount),
                    align: 'right',
                },
            ]}
            actions={(r) => [
                {
                    icon: actionIcons.print,
                    label: 'Print invoice and balance',
                    run: () => setPrinted(r.invoice),
                },
            ]}
        />
    );
}
