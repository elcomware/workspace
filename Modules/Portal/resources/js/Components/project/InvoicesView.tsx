import { useFormat } from '@/lib/format';
import { Link } from '@inertiajs/react';
import { ArrowRight, Eye } from 'lucide-react';
import { DataTable } from '@/components/v11/DataTable';
import { date } from '../ClientShell';
import { money } from '../billingDocument';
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
            <h2>Issued invoices · {invoices.length}</h2>
            {invoices.length ? (
                <>
                    <div className="cp-actions">
                        {Array.from(
                            new Set(invoices.map((i) => i.currency)),
                        ).map((c) => (
                            <strong key={c}>
                                {money(
                                    formatter,
                                    invoices
                                        .filter((i) => i.currency === c)
                                        .reduce((sum, i) => sum + i.balance, 0),
                                    c,
                                )}{' '}
                                outstanding
                            </strong>
                        ))}
                    </div>
                    <DataTable
                        id="client-invoices"
                        title="Invoices"
                        rows={invoices}
                        columns={[
                            {
                                key: 'reference',
                                label: 'Invoice',
                                value: (i) => i.reference,
                                render: (i) => (
                                    <Link
                                        className="cp-text"
                                        href={
                                            url + '?view=invoices&open=' + i.id
                                        }
                                        aria-label={'Preview ' + i.reference}
                                    >
                                        <Eye size={16} />
                                        {i.reference}
                                    </Link>
                                ),
                            },
                            {
                                key: 'issued',
                                label: 'Issued',
                                value: (i) => i.issued,
                                render: (i) => date(formatter, i.issued),
                            },
                            {
                                key: 'due',
                                label: 'Due',
                                value: (i) => i.due,
                                render: (i) => date(formatter, i.due),
                            },
                            {
                                key: 'status',
                                label: 'Status',
                                value: (i) => i.status,
                                filter: true,
                            },
                            {
                                key: 'currency',
                                label: 'Currency',
                                value: (i) => i.currency,
                                filter: true,
                                hidden: true,
                            },
                            {
                                key: 'amount',
                                label: 'Total',
                                value: (i) => i.amount,
                                align: 'right',
                                render: (i) =>
                                    money(formatter, i.amount, i.currency),
                            },
                            {
                                key: 'balance',
                                label: 'Balance',
                                value: (i) => i.balance,
                                align: 'right',
                                render: (i) =>
                                    money(formatter, i.balance, i.currency),
                            },
                        ]}
                    />
                </>
            ) : (
                <p>No invoices issued for this project.</p>
            )}
            <Link className="cp-text" href={url + '?view=messages'}>
                Ask a billing question <ArrowRight />
            </Link>
        </section>
    );
}
