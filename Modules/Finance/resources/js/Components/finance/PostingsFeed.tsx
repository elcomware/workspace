import type { FinanceSummary, Posting } from '../../lib/finance-summary';
import type { Ctx } from './types';
import { DataTable } from '@/components/design-system/DataTable';
import { actionIcons } from '@/components/design-system/actionIcons';
import { shortMoney } from './report-lines';
import { useFormat } from '@/lib/format';
import { useState } from 'react';

export function PostingsFeed({ s, ctx }: { s: FinanceSummary; ctx: Ctx }) {
    const formatter = useFormat();
    const [detail, show] = useState('');
    const names = ctx.billing.accounts;
    const record = s.ledger.find((r) => r.id === detail);
    const project = (r: Posting) =>
        ctx.billing.projects.find((q) => q.id === r.project)?.name ?? '—';
    const original = (id: number | null) =>
        ctx.billing.postings.find((p) => p.entryId === id);

    return (
        <>
            {record && (
                <section className="suite-card">
                    <div className="suite-head">
                        <h3>
                            {record.kind} · {record.reference}
                        </h3>
                        <button className="suite-btn" onClick={() => show('')}>
                            Close details
                        </button>
                    </div>
                    <p>{record.memo}</p>
                    <p>
                        {record.date}
                        {record.estimated
                            ? ' · Estimated posting date'
                            : ''} ·{' '}
                        {record.by} · {project(record)}
                    </p>
                    <p>
                        Debit {names[record.debit]} · Credit{' '}
                        {names[record.credit]} ·{' '}
                        {formatter.money(record.amount)}
                    </p>
                    {record.reverses && (
                        <p>
                            Reversal of {original(record.reverses)?.reference}
                        </p>
                    )}
                </section>
            )}
            <DataTable
                title="General journal"
                rows={s.ledger}
                columns={[
                    {
                        key: 'reference',
                        label: 'Reference',
                        value: (r) => r.reference,
                        render: (r) => (
                            <button
                                className="fin-link"
                                onClick={() => show(r.id)}
                            >
                                {r.reference.length > 18
                                    ? r.reference.slice(0, 12) + '…'
                                    : r.reference}
                            </button>
                        ),
                    },
                    {
                        key: 'date',
                        label: 'Date',
                        value: (r) => r.date,
                        render: (r) => (
                            <span>
                                {r.date}
                                {r.estimated ? ' *' : ''}
                            </span>
                        ),
                    },
                    {
                        key: 'kind',
                        label: 'Source',
                        value: (r) => r.kind,
                        filter: true,
                    },
                    {
                        key: 'debit',
                        label: 'Debit',
                        value: (r) => names[r.debit] ?? r.debit,
                        filter: true,
                    },
                    {
                        key: 'credit',
                        label: 'Credit',
                        value: (r) => names[r.credit] ?? r.credit,
                        filter: true,
                    },
                    {
                        key: 'amount',
                        label: 'FCFA',
                        value: (r) => r.amount,
                        align: 'right',
                        render: (r) => shortMoney(formatter, r.amount),
                    },
                    {
                        key: 'project',
                        label: 'Project',
                        value: project,
                        filter: true,
                    },
                    { key: 'memo', label: 'Description', value: (r) => r.memo },
                    {
                        key: 'by',
                        label: 'Entered by',
                        value: (r) => r.by,
                        filter: true,
                    },
                ]}
                actions={(r) => [
                    {
                        icon: actionIcons.open,
                        label: 'View posting',
                        run: () => show(r.id),
                    },
                ]}
            />
        </>
    );
}
