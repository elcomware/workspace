import { useT } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import { Link } from '@inertiajs/react';
import { ArrowRight, Eye } from 'lucide-react';
import { DataTable } from '@/components/design-system/DataTable';
import { date } from '../ClientShell';
import {
    hasAvailableAmounts,
    money,
    outstandingBalance,
} from '../billingDocument';
import { InvoicePreview } from './InvoicePreview';
import type { Props } from './types';
export function InvoicesView({
    invoices,
    organization,
    project: p,
    url,
    current,
}: Pick<Props, 'invoices' | 'organization' | 'project'> & {
    url: string;
    current: string | null;
}) {
    const { t } = useT();
    const formatter = useFormat();
    const preview = invoices.find((i) => i.id === current);
    if (preview)
        return (
            <InvoicePreview
                key={preview.id}
                invoice={preview}
                issuer={organization.name}
                project={p}
                base={url}
            />
        );
    return (
        <section className="cp-stack">
            <h2>
                {t('Issued invoices')} · {formatter.number(invoices.length)}
            </h2>
            {invoices.length ? (
                <>
                    <div className="cp-actions">
                        {Array.from(
                            new Set(invoices.map((i) => i.currency)),
                        ).map((c) => {
                            const group = invoices.filter(
                                (i) => i.currency === c,
                            );
                            const balance = outstandingBalance(group);
                            return (
                                <strong key={c}>
                                    {balance !== null ? (
                                        <>
                                            {money(formatter, balance, c)}{' '}
                                            {t('Outstanding balance')}
                                        </>
                                    ) : (
                                        t(
                                            'Outstanding balance unavailable · :currency',
                                            { currency: c },
                                        )
                                    )}
                                </strong>
                            );
                        })}
                    </div>
                    <DataTable
                        id="client-invoices"
                        title={t('Invoices')}
                        rows={invoices}
                        columns={[
                            {
                                key: 'reference',
                                label: t('Invoice'),
                                value: (i) => i.reference,
                                render: (i) => (
                                    <Link
                                        className="cp-text"
                                        href={
                                            url + '?view=invoices&open=' + i.id
                                        }
                                        aria-label={t('Preview :reference', {
                                            reference: i.reference,
                                        })}
                                    >
                                        <Eye size={16} />
                                        {i.reference}
                                    </Link>
                                ),
                            },
                            {
                                key: 'issued',
                                label: t('Issued'),
                                value: (i) => i.issued,
                                render: (i) => date(formatter, i.issued),
                            },
                            {
                                key: 'due',
                                label: t('Due'),
                                value: (i) => i.due,
                                render: (i) => date(formatter, i.due),
                            },
                            {
                                key: 'status',
                                label: t('Status'),
                                value: (i) =>
                                    hasAvailableAmounts(i)
                                        ? i.status
                                        : 'Unavailable',
                                render: (i) =>
                                    t(
                                        hasAvailableAmounts(i)
                                            ? i.status
                                            : 'Unavailable',
                                    ),
                                facetLabel: (value) => t(value),
                                filter: true,
                            },
                            {
                                key: 'currency',
                                label: t('Currency'),
                                value: (i) => i.currency,
                                filter: true,
                                hidden: true,
                            },
                            {
                                key: 'amount',
                                label: t('Total'),
                                value: (i) =>
                                    hasAvailableAmounts(i) ? i.amount : null,
                                align: 'right',
                                render: (i) =>
                                    hasAvailableAmounts(i)
                                        ? money(formatter, i.amount, i.currency)
                                        : t('Amount unavailable'),
                            },
                            {
                                key: 'balance',
                                label: t('Balance'),
                                value: (i) =>
                                    hasAvailableAmounts(i) ? i.balance : null,
                                align: 'right',
                                render: (i) =>
                                    hasAvailableAmounts(i)
                                        ? money(
                                              formatter,
                                              i.balance,
                                              i.currency,
                                          )
                                        : t('Amount unavailable'),
                            },
                        ]}
                    />
                </>
            ) : (
                <p>{t('No invoices issued for this project.')}</p>
            )}
            <Link className="cp-text" href={url + '?view=messages'}>
                {t('Ask a billing question')} <ArrowRight />
            </Link>
        </section>
    );
}
