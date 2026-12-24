import { Link } from '@inertiajs/react';
import {
    ArrowRight,
    Bell,
    ChartColumn,
    Landmark,
    Scale,
    TrendingUp,
    Wallet,
} from 'lucide-react';
import { DataTable } from '@/components/design-system/DataTable';
import { Panel } from '@/components/design-system/Panel';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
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
            amountState?: 'exact' | 'unavailable' | 'mixed_currency';
            currency?: string | null;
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
    const { t, tc } = useT();
    const money = useMoney(shared.entity.currency);
    const tiles = [
        { label: t('Cash and bank'), value: data.headline.cash, icon: Wallet },
        {
            label: t('Owed by clients'),
            value: data.headline.clients,
            icon: Landmark,
        },
        {
            label: t('Owed to suppliers'),
            value: data.headline.suppliers,
            icon: Scale,
        },
        {
            label: t('Result this year'),
            value: data.headline.result,
            icon: TrendingUp,
            note: t('Since :date', { date: f.date(data.yearStart) }),
        },
    ];
    const maxAmount = Math.max(
        0,
        ...data.cashByMonth.flatMap((m) => [Number(m.in), Number(m.out)]),
    );
    const step = 10 ** Math.floor(Math.log10(maxAmount / 2 || 1));
    const tick = Math.ceil(maxAmount / 2 / step) * step || 1;
    const top = 2 * tick;
    const link = (section: string, extra = {}) =>
        financeUrl(base, shared.entity.id, section, extra);
    const sectionLabels: Record<string, string> = {
        invoices: t('Invoices'),
        journals: t('Journals'),
        periods: t('Periods'),
    };

    return (
        <div className="fw-page fw-overview">
            <div className="fw-overview-top">
                <div className="fw-tiles fw-overview-tiles">
                    {tiles.map(({ label, value, icon: Icon, note }) => (
                        <div className="fw-tile" key={label}>
                            <span
                                className={
                                    'v-icon-tile is-sm' +
                                    (Number(value) < 0 ? ' tone-danger' : '')
                                }
                            >
                                <Icon size={19} aria-hidden="true" />
                            </span>
                            <div className="fw-tile-copy">
                                <p>{label}</p>
                                <strong
                                    className={
                                        Number(value) < 0 ? 'fw-negative' : ''
                                    }
                                >
                                    {money(value)}
                                </strong>
                                {note && <small>{note}</small>}
                            </div>
                        </div>
                    ))}
                </div>
                <Panel
                    className="fw-overview-notices"
                    title={
                        <>
                            <span
                                className={
                                    'v-icon-tile is-sm' +
                                    (data.attention.length
                                        ? ' tone-warning'
                                        : ' tone-success')
                                }
                            >
                                <Bell size={16} aria-hidden="true" />
                            </span>
                            {t('Needs your attention')}
                        </>
                    }
                >
                    {data.attention.length === 0 ? (
                        <p className="fw-empty">
                            {t('Nothing needs attention.')}
                        </p>
                    ) : (
                        <ul className="fw-list">
                            {data.attention.map((a) => (
                                <li key={a.kind} data-kind={a.kind}>
                                    <div>
                                        <strong>
                                            {a.kind === 'overdue'
                                                ? tc(
                                                      ':count overdue invoice|:count overdue invoices',
                                                      a.count,
                                                  )
                                                : a.kind === 'drafts'
                                                  ? tc(
                                                        ':count unbalanced draft entry|:count unbalanced draft entries',
                                                        a.count,
                                                    )
                                                  : a.kind === 'periods'
                                                    ? tc(
                                                          ':count finished month still open|:count finished months still open',
                                                          a.count,
                                                      )
                                                    : a.title}
                                        </strong>
                                        <small>
                                            {a.amountState === 'mixed_currency'
                                                ? t('Currencies differ')
                                                : a.amountState ===
                                                    'unavailable'
                                                  ? t('Amount unavailable')
                                                  : a.amount !== null
                                                    ? t('Amount due: :amount', {
                                                          amount:
                                                              a.amountState ===
                                                                  'exact' &&
                                                              a.currency
                                                                  ? f.decimal(
                                                                        a.amount,
                                                                    ) +
                                                                    ' ' +
                                                                    a.currency
                                                                  : money(
                                                                        a.amount,
                                                                    ),
                                                      })
                                                    : a.kind === 'drafts'
                                                      ? t(
                                                            'Debits and credits must match before posting.',
                                                        )
                                                      : a.kind === 'periods'
                                                        ? t(
                                                              'Check the entries before closing the month.',
                                                          )
                                                        : a.detail}
                                        </small>
                                    </div>
                                    <Link
                                        href={link(a.section)}
                                        className="fw-overview-link"
                                    >
                                        {sectionLabels[a.section] ?? t('Open')}
                                        <ArrowRight
                                            size={14}
                                            aria-hidden="true"
                                        />
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                    <dl className="fw-owed">
                        <div>
                            <dt>{t('Owed by clients')}</dt>
                            <dd>{money(data.headline.clients)}</dd>
                        </div>
                        <div>
                            <dt>{t('Owed to suppliers')}</dt>
                            <dd>{money(data.headline.suppliers)}</dd>
                        </div>
                    </dl>
                </Panel>
            </div>
            <Panel
                className="fw-overview-cash"
                title={
                    <>
                        <span className="v-icon-tile is-sm">
                            <ChartColumn size={16} aria-hidden="true" />
                        </span>
                        {t('Cash by month')}
                    </>
                }
                description={t('Cash, bank and mobile money · :currency', {
                    currency: shared.entity.currency,
                })}
            >
                <div className="fw-cash-plot" aria-hidden="true">
                    <div className="fw-cash-scale">
                        {[top, tick, 0].map((value) => (
                            <span key={value}>{f.number(value, 2)}</span>
                        ))}
                    </div>
                    <div className="fw-bars">
                        {data.cashByMonth.map((m) => (
                            <div
                                key={m.month}
                                title={`${f.monthYear(m.month + '-01')} · ${t('Money in')}: ${money(m.in)} · ${t('Money out')}: ${money(m.out)}`}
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
                </div>
                <div className="fw-legend">
                    <span data-kind="in">{t('Money in')}</span>
                    <span data-kind="out">{t('Money out')}</span>
                </div>
                <details className="fw-cash-data">
                    <summary>{t('Monthly amounts')}</summary>
                    <table className="fw-overview-table">
                        <thead>
                            <tr>
                                <th scope="col">{t('Month')}</th>
                                <th scope="col">{t('Money in')}</th>
                                <th scope="col">{t('Money out')}</th>
                            </tr>
                        </thead>
                        <tbody>
                            {data.cashByMonth.map((m) => (
                                <tr key={m.month}>
                                    <th scope="row">
                                        {f.monthYear(m.month + '-01')}
                                    </th>
                                    <td>{money(m.in)}</td>
                                    <td>{money(m.out)}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </details>
            </Panel>
            <DataTable
                key={shared.entity.id}
                id="finance-recent-postings"
                title={t('Recently posted transactions')}
                rows={data.recent}
                empty={t('No posted entries yet.')}
                tools={
                    <Link href={link('journals')} className="fw-overview-link">
                        {t('All journal entries')}
                        <ArrowRight size={14} aria-hidden="true" />
                    </Link>
                }
                columns={[
                    {
                        key: 'date',
                        label: t('Date'),
                        value: (r) => r.date,
                        render: (r) => f.date(r.date),
                    },
                    {
                        key: 'description',
                        label: t('Description'),
                        value: (r) => r.description,
                        phone: 'title',
                        render: (r) => (
                            <Link
                                href={link('journals', { open: r.id })}
                                className="fw-posting-link"
                            >
                                <strong>{r.description}</strong>
                                <small>{r.reference}</small>
                            </Link>
                        ),
                    },
                    {
                        key: 'journal',
                        label: t('Journal'),
                        filter: true,
                        value: (r) => journalName(r.journal),
                    },
                    {
                        key: 'amount',
                        label: t('Amount'),
                        align: 'right',
                        value: (r) => Number(r.amount),
                        render: (r) => money(r.amount),
                    },
                ]}
            />
        </div>
    );
}
