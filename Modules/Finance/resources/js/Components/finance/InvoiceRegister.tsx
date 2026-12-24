import { Calculator } from 'lucide-react';
import { useT, type Translate } from '@/lib/i18n';
import type { Invoice } from './types';
import type { BillingState } from './invoice-utils';
import {
    billingReadLabel,
    billingReadShare,
    hasReviewedBilling,
} from './billing-read-totals';
import { DataTable } from '@/components/design-system/DataTable';
import { actionIcons } from '@/components/design-system/actionIcons';
import {
    invoiceNumber,
    invoiceReadValue,
    invoiceReadLabel,
    daysOverdue,
    ageing,
} from './invoice-utils';

function invoiceStatus(value: string, t: Translate): string {
    switch (value) {
        case 'Paid':
            return t('Invoice status: Paid');
        case 'Void':
            return t('Invoice status: Void');
        case 'Draft':
        case 'Issued':
            return t(value);
        default:
            return value;
    }
}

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
        readOutstanding,
        client,
        goProject,
        open,
        remind,
    } = b;

    // The generic table compares mixed decimal strings/numbers as text. Do
    // not offer misleading money sorts once frozen/unavailable evidence appears.
    const hasFrozenRead = rows.some(
        (row) =>
            row.billingAmounts?.source === 'issued_frozen' ||
            row.billingAmounts?.source === 'unavailable',
    );

    const frozenAgeing = hasReviewedBilling(
        scoped.filter((i) => i.status === 'Issued'),
    );
    const totalOutstanding = readOutstanding(scoped, frozenAgeing);

    return (
        <>
            <div
                className="op-aging"
                aria-label={t('Receivables by days overdue')}
            >
                {['Current', '1–30 days', '31–60 days', '61+ days'].map((k) => {
                    const listed = scoped.filter((i) => ageing(i, today) === k);
                    const amount = readOutstanding(listed, frozenAgeing);

                    return (
                        <button
                            key={k}
                            aria-pressed={bucket === k}
                            onClick={() => setBucket(bucket === k ? '' : k)}
                        >
                            <small>
                                {t(
                                    k === 'Current'
                                        ? 'Not yet overdue'
                                        : k + ' overdue',
                                )}{' '}
                                · {listed.length}
                            </small>
                            <strong>
                                {billingReadLabel(formatter, amount, t)}
                            </strong>
                            <span>
                                <i
                                    style={{
                                        width:
                                            billingReadShare(
                                                amount,
                                                totalOutstanding,
                                            ) + '%',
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
                        {t('Dismiss')}
                    </button>
                </p>
            )}
            <DataTable
                title={t('Invoices')}
                heading={<h2>{t('Invoice register')}</h2>}
                tools={
                    bucket && (
                        <button type="button" onClick={() => setBucket('')}>
                            {t('Show all invoices')}
                        </button>
                    )
                }
                rows={rows}
                empty={t('No invoices in this view.')}
                columns={[
                    {
                        key: 'title',
                        label: t('Work billed'),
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
                        label: t('Client'),
                        value: (i) => i.client || 'Unlinked',
                        render: (i) => i.client || t('Unlinked'),
                        filter: true,
                    },
                    {
                        key: 'amount',
                        label: t('Invoice'),
                        value: (i) => invoiceReadValue(i, 'gross'),
                        render: (i) => invoiceReadLabel(formatter, i, 'gross'),
                        sortable: !hasFrozenRead,
                        align: 'right',
                    },
                    {
                        key: 'outstanding',
                        label: t('Balance'),
                        value: (i) =>
                            i.status === 'Draft'
                                ? ''
                                : invoiceReadValue(i, 'balance'),
                        sortable: !hasFrozenRead,
                        render: (i) =>
                            i.status === 'Draft'
                                ? '—'
                                : invoiceReadLabel(formatter, i, 'balance'),
                        align: 'right',
                    },
                    {
                        key: 'due',
                        label: t('Due'),
                        value: (i) => i.due,
                        render: (i) => (
                            <div>
                                {formatter.date(i.due)}
                                {daysOverdue(i, today) > 0 && (
                                    <small className="op-error">
                                        {t(':count days overdue', {
                                            count: formatter.number(
                                                daysOverdue(i, today),
                                            ),
                                        })}
                                    </small>
                                )}
                            </div>
                        ),
                    },
                    {
                        key: 'status',
                        label: t('Status'),
                        filter: true,
                        value: (i) => i.status,
                        facetLabel: (value) => invoiceStatus(value, t),
                        render: (i) => (
                            <span
                                className={`op-tag ${i.status === 'Paid' ? 'op-good' : i.status === 'Issued' ? 'op-warm' : ''}`}
                            >
                                {invoiceStatus(i.status, t)}
                            </span>
                        ),
                    },
                ]}
                actions={(i) => [
                    ...(i.status === 'Draft' && ctx.canManage
                        ? [
                              {
                                  icon: actionIcons.edit,
                                  label: t('Edit draft'),
                                  run: () => open(i),
                              },
                              {
                                  icon: Calculator,
                                  label: t('Estimate tax'),
                                  run: () => openTax(i),
                              },
                              {
                                  icon: actionIcons.send,
                                  label: t('Issue invoice'),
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
                    ...(i.status === 'Issued' &&
                    ctx.canManage &&
                    !hasReviewedBilling([i])
                        ? [
                              {
                                  icon: actionIcons.payment,
                                  label: t('Record payment'),
                                  run: () => setPayment(i),
                              },
                              {
                                  icon: actionIcons.remind,
                                  label: t('Draft reminder'),
                                  run: () => remind(i),
                              },
                          ]
                        : []),
                    {
                        icon: actionIcons.print,
                        label: t('Print / save PDF'),
                        run: () => setPrinted(i),
                    },
                    ...(client(i) && billing.canProjects
                        ? [
                              {
                                  icon: actionIcons.project,
                                  label: t('View project'),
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
                                  label: t('Review selected drafts'),
                                  run: (list) => {
                                      const drafts = list.filter(
                                          (i) => i.status === 'Draft',
                                      );
                                      setIssueNote(
                                          drafts.length
                                              ? ''
                                              : t(
                                                    'Select at least one draft to review.',
                                                ),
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
