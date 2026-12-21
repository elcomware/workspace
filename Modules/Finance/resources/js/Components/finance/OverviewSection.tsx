import { Link } from '@inertiajs/react';
import { Landmark, Scale, TrendingUp, Wallet } from 'lucide-react';
import { Panel } from '@/components/v11/Panel';
import { useFormat } from '@/lib/format';
import { financeUrl, useMoney } from './books';
import { journalName } from './types';
import type { FinanceShared } from './types';

type Props = {
    shared: FinanceShared;
    base: string;
    data: {
        headline: {
            cash: string;
            clients: string;
            suppliers: string;
            result: string;
        };
        yearStart: string;
        cashByMonth: { month: string; in: string; out: string }[];
        attention: {
            kind: string;
            title: string;
            detail: string;
            count: number;
            amount: string | null;
            section: string;
        }[];
        recent: {
            id: number;
            reference: string;
            date: string;
            description: string;
            journal: string;
            amount: string;
        }[];
    };
};

export function OverviewSection({ shared, base, data }: Props) {
    const f = useFormat();
    const money = useMoney(shared.entity.currency);
    const tiles = [
        {
            label: 'Cash and bank',
            value: data.headline.cash,
            icon: Wallet,
            note: 'Bank, mobile money and cash today',
        },
        {
            label: 'Owed by clients',
            value: data.headline.clients,
            icon: Landmark,
            note: 'Invoices not yet paid',
        },
        {
            label: 'Owed to suppliers',
            value: data.headline.suppliers,
            icon: Scale,
            note: 'Bills not yet paid',
        },
        {
            label: 'Result this year',
            value: data.headline.result,
            icon: TrendingUp,
            note: 'Since ' + f.date(data.yearStart),
        },
    ];
    const top = Math.max(
        1,
        ...data.cashByMonth.flatMap((m) => [Number(m.in), Number(m.out)]),
    );
    const link = (section: string, extra = {}) =>
        financeUrl(base, shared.entity.id, section, extra);

    return (
        <div className="fw-page">
            <div className="fw-tiles">
                {tiles.map(({ label, value, icon: Icon, note }) => (
                    <div className="fw-tile" key={label}>
                        <span>
                            <Icon size={15} aria-hidden="true" />
                            {label}
                        </span>
                        <strong
                            className={Number(value) < 0 ? 'fw-negative' : ''}
                        >
                            {money(value)}
                        </strong>
                        <small>{note}</small>
                    </div>
                ))}
            </div>
            <div className="fw-grid">
                <Panel
                    title="Cash by month"
                    description="Money in and money out of bank, mobile money and cash accounts."
                >
                    <div
                        className="fw-bars"
                        role="img"
                        aria-label="Cash in and out for the last six months"
                    >
                        {data.cashByMonth.map((m) => (
                            <div
                                key={m.month}
                                title={`${f.monthYear(m.month + '-01')} · in ${money(m.in)} · out ${money(m.out)}`}
                            >
                                <div className="fw-pair">
                                    <i
                                        data-kind="in"
                                        style={{
                                            height:
                                                (Number(m.in) / top) * 100 +
                                                '%',
                                        }}
                                    />
                                    <i
                                        data-kind="out"
                                        style={{
                                            height:
                                                (Number(m.out) / top) * 100 +
                                                '%',
                                        }}
                                    />
                                </div>
                                <span>{f.monthYear(m.month + '-01')}</span>
                            </div>
                        ))}
                    </div>
                    <div className="fw-legend">
                        <span>Green: money in</span>
                        <span>Red: money out</span>
                    </div>
                </Panel>
                <Panel title="Needs your attention">
                    {data.attention.length === 0 ? (
                        <p className="fw-empty">
                            Nothing needs attention. Invoices are on time,
                            drafts are balanced and finished months are closed.
                        </p>
                    ) : (
                        <ul className="fw-list">
                            {data.attention.map((a) => (
                                <li key={a.kind}>
                                    <div>
                                        <strong>{a.title}</strong>
                                        <small>{a.detail}</small>
                                    </div>
                                    <Link href={link(a.section)}>Open</Link>
                                </li>
                            ))}
                        </ul>
                    )}
                </Panel>
            </div>
            <Panel
                title="Recent activity"
                description="The latest entries posted to the books."
                actions={<Link href={link('journals')}>All entries</Link>}
            >
                {data.recent.length === 0 ? (
                    <p className="fw-empty">
                        No entries yet. Post the first one from Journals.
                    </p>
                ) : (
                    <ul className="fw-list">
                        {data.recent.map((r) => (
                            <li key={r.id}>
                                <div>
                                    <Link
                                        href={link('journals', { open: r.id })}
                                    >
                                        {r.description}
                                    </Link>
                                    <small>
                                        {f.date(r.date)} ·{' '}
                                        {journalName(r.journal)} · {r.reference}
                                    </small>
                                </div>
                                <span className="fw-num">
                                    {money(r.amount)}
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
            </Panel>
        </div>
    );
}
