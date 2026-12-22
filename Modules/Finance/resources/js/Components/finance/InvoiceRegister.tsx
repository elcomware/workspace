import { Calculator } from 'lucide-react';
import { useT } from '@/lib/i18n';
import type { Invoice } from './types';
import type { BillingState } from './invoice-utils';
import { DataTable } from '@/components/v11/DataTable';
import { Tag } from '@/components/v11/OperationsKit';
import { actionIcons } from '@/components/v11/actionIcons';
import { invoiceNumber, balance, daysOverdue, ageing } from './invoice-utils';

export function InvoiceRegister({
    b,
    openTax,
}: {
    b: BillingState;
    openTax: (invoice: Invoice) => void;
}) {
    const { t } = useT();
    const {
        ctx,
        formatter,
        today,
        billing,
        scoped,
        rows,
        bucket,
        setBucket,
        setIssuing,
        issueNote,
        setIssueNote,
        setPayment,
        setPrinted,
        outstanding,
        client,
        goProject,
        open,
        remind,
    } = b;

    return (
        <>
            <div className="op-aging" aria-label="Receivables by days overdue">
                {['Current', '1–30 days', '31–60 days', '61+ days'].map((k) => {
                    const listed = scoped.filter((i) => ageing(i, today) === k);
                    const amount = outstanding(listed);

                    return (
                        <button
                            key={k}
                            aria-pressed={bucket === k}
                            onClick={() => setBucket(bucket === k ? '' : k)}
                        >
                            <small>
                                {k === 'Current'
                                    ? 'Not yet overdue'
                                    : k + ' overdue'}{' '}
                                · {listed.length}
                            </small>
                            <strong>{formatter.money(amount)}</strong>
                            <span>
                                <i
                                    style={{
                                        width:
                                            (outstanding(scoped)
                                                ? (amount * 100) /
                                                  outstanding(scoped)
                                                : 0) + '%',
                                    }}
                                />
                            </span>
                        </button>
                    );
                })}
            </div>
            {issueNote && (
                <p role="status">
                    {issueNote}{' '}
                    <button
                        type="button"
                        className="op-link"
                        onClick={() => setIssueNote('')}
                    >
                        Dismiss
                    </button>
                </p>
            )}
            <DataTable
                title="Invoices"
                heading={<h2>Invoice register</h2>}
                tools={
                    bucket && (
                        <button type="button" onClick={() => setBucket('')}>
                            Show all invoices
                        </button>
                    )
                }
                rows={rows}
                empty="No invoices in this view."
                columns={[
                    {
                        key: 'title',
                        label: 'Work billed',
                        value: (i) => i.title,
                        render: (i) => (
                            <div>
                                {i.status === 'Draft' && ctx.canManage ? (
                                    <button
                                        className="op-link"
                                        onClick={() => open(i)}
                                    >
                                        {i.title}
                                    </button>
                                ) : (
                                    <strong>{i.title}</strong>
                                )}
                                <small>{invoiceNumber(i.reference)}</small>
                            </div>
                        ),
                    },
                    {
                        key: 'client',
                        label: 'Client',
                        value: (i) => i.client || 'Unlinked',
                        filter: true,
                    },
                    {
                        key: 'amount',
                        label: 'Invoice',
                        value: (i) => i.amount,
                        render: (i) => formatter.money(i.amount),
                        align: 'right',
                    },
                    {
                        key: 'outstanding',
                        label: 'Balance',
                        value: (i) => (i.status === 'Draft' ? '' : balance(i)),
                        render: (i) =>
                            i.status === 'Draft'
                                ? '—'
                                : formatter.money(balance(i)),
                        align: 'right',
                    },
                    {
                        key: 'due',
                        label: 'Due',
                        value: (i) => i.due,
                        render: (i) => (
                            <div>
                                {formatter.date(i.due)}
                                {daysOverdue(i, today) > 0 && (
                                    <small className="op-error">
                                        {daysOverdue(i, today)} days overdue
                                    </small>
                                )}
                            </div>
                        ),
                    },
                    {
                        key: 'status',
                        label: 'Status',
                        filter: true,
                        value: (i) => i.status,
                        render: (i) => <Tag>{i.status}</Tag>,
                    },
                ]}
                actions={(i) => [
                    ...(i.status === 'Draft' && ctx.canManage
                        ? [
                              {
                                  icon: actionIcons.edit,
                                  label: 'Edit draft',
                                  run: () => open(i),
                              },
                              {
                                  icon: Calculator,
                                  label: t('Estimate tax'),
                                  run: () => openTax(i),
                              },
                              {
                                  icon: actionIcons.send,
                                  label: 'Issue invoice',
                                  run: () => setIssuing([i]),
                              },
                          ]
                        : []),
                    ...(i.status !== 'Draft' && ctx.canManage
                        ? [
                              {
                                  icon: Calculator,
                                  label: t('Estimate history'),
                                  run: () => openTax(i),
                              },
                          ]
                        : []),
                    ...(i.status === 'Issued' && ctx.canManage
                        ? [
                              {
                                  icon: actionIcons.payment,
                                  label: 'Record payment',
                                  run: () => setPayment(i),
                              },
                              {
                                  icon: actionIcons.remind,
                                  label: 'Draft reminder',
                                  run: () => remind(i),
                              },
                          ]
                        : []),
                    {
                        icon: actionIcons.print,
                        label: 'Print / save PDF',
                        run: () => setPrinted(i),
                    },
                    ...(client(i) && billing.canProjects
                        ? [
                              {
                                  icon: actionIcons.project,
                                  label: 'View project',
                                  run: () => goProject(i.projectId),
                              },
                          ]
                        : []),
                ]}
                bulk={
                    ctx.canManage
                        ? [
                              {
                                  icon: actionIcons.review,
                                  label: 'Review selected drafts',
                                  run: (list) => {
                                      const drafts = list.filter(
                                          (i) => i.status === 'Draft',
                                      );
                                      setIssueNote(
                                          drafts.length
                                              ? ''
                                              : 'Select at least one draft to review.',
                                      );
                                      setIssuing(drafts);
                                  },
                              },
                          ]
                        : undefined
                }
            />
        </>
    );
}
