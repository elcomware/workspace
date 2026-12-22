import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { Head, router } from '@inertiajs/react';
import {
    ArrowUpRight,
    Download,
    HandCoins,
    Printer,
    ReceiptText,
    Users,
} from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { DataTable } from '@/components/v11/DataTable';
import { Action, Strip } from '@/components/v11/OperationsKit';
import { actionIcons } from '@/components/v11/actionIcons';

type Movement = {
    date: string;
    kind: string;
    project: string;
    amount: number;
};

type ProjectResult = {
    id: string;
    name: string;
    client: string;
    stage: string;
    due: string | null;
    all: number;
    done: number;
    tickets: number;
    paid: number | null;
};

type Overview = {
    won: number;
    leads: number;
    accepted: number;
    received: number | null;
    movements: Movement[];
    stages: Record<string, number>;
    tasks: Record<string, number>;
    projects: ProjectResult[];
};

type Props = {
    organization: { id: number; name: string; slug: string };
    canManage: boolean;
    sources: Record<string, string>;
    chartTypes: string[];
    reports: Array<{
        id: number;
        name: string;
        source: string;
        chart_type: string;
        scope: string;
    }>;
    runs: Array<{
        id: number;
        report_name: string;
        source: string;
        status: string;
        generated_at: string;
    }>;
    overview: Overview;
    links: {
        board: boolean;
        finance: boolean;
        documents: boolean;
    };
    today: string;
    stats: {
        reports: number;
        runs: number;
        sources: number;
    };
};

const colours = ['#8099ad', '#437e81', '#c59442', '#589069', '#a86d61'];
const stages = ['New', 'Discovery', 'Proposal', 'Won', 'Lost'];
const statuses = ['Backlog', 'To do', 'In progress', 'Review', 'Done'];

function csvCell(value: unknown): string {
    const raw =
        value === null || value === undefined
            ? ''
            : String(value as string | number | boolean);
    // Spreadsheet formula guard: leading control characters count too.
    // eslint-disable-next-line no-control-regex
    const safe = /^[\s\u0000-\u001f]*[=+@-]/.test(raw) ? "'" + raw : raw;

    return '"' + safe.replaceAll('"', '""') + '"';
}

function exportCSV(rows: (string | number | null | undefined)[][]) {
    const csv = rows.map((row) => row.map(csvCell).join(',')).join('\r\n');
    const a = document.createElement('a');
    a.href = URL.createObjectURL(
        new Blob(['\ufeff' + csv], { type: 'text/csv;charset=utf-8' }),
    );
    a.download = 'project-results.csv';
    a.click();
    window.setTimeout(() => URL.revokeObjectURL(a.href), 8000);
}

function Distribution({
    title,
    labels,
    counts,
    open,
    link,
    ring = false,
}: {
    title: string;
    labels: string[];
    counts: Record<string, number>;
    open: () => void;
    link: string;
    ring?: boolean;
}) {
    const { t } = useT();
    const formatter = useFormat();
    const total = labels.reduce((acc, name) => acc + (counts[name] ?? 0), 0);
    let end = 0;
    const groups = labels.map((name, i) => {
        const count = counts[name] ?? 0;
        const start = end;
        end += total ? (count / total) * 100 : 0;

        return { name, count, start, end, colour: colours[i] };
    });

    return (
        <section>
            <header>
                <h3>{title}</h3>
                <button type="button" className="op-link" onClick={open}>
                    {link}
                    <ArrowUpRight size={15} aria-hidden="true" />
                </button>
            </header>
            <div className={ring ? 'rep-mix' : 'rep-task'}>
                {ring && (
                    <div
                        aria-hidden="true"
                        className="rep-ring"
                        style={{
                            background: total
                                ? 'conic-gradient(' +
                                  groups
                                      .map(
                                          (g) =>
                                              g.colour +
                                              ' ' +
                                              g.start +
                                              '% ' +
                                              g.end +
                                              '%',
                                      )
                                      .join(',') +
                                  ')'
                                : 'var(--rule)',
                        }}
                    >
                        <span>
                            <strong>{formatter.number(total)}</strong>
                            {t('Enquiries')}
                        </span>
                    </div>
                )}
                <ul>
                    {groups.map((g) => (
                        <li key={g.name}>
                            {ring && <i style={{ background: g.colour }} />}
                            <span>
                                {t(g.name === 'Review' ? 'In review' : g.name)}
                            </span>
                            {!ring && (
                                <div className="rep-track">
                                    <div
                                        style={{
                                            background: g.colour,
                                            width: g.end - g.start + '%',
                                        }}
                                    />
                                </div>
                            )}
                            <b>{formatter.number(g.count)}</b>
                            <small>
                                {total
                                    ? Math.round((g.count / total) * 100) + '%'
                                    : '—'}
                            </small>
                        </li>
                    ))}
                </ul>
            </div>
        </section>
    );
}

function ReportCharts({
    overview,
    metrics,
    today,
    hasBoard,
    hasFinance,
    go,
}: {
    overview: Overview;
    metrics: ReactNode;
    today: string;
    hasBoard: boolean;
    hasFinance: boolean;
    go: (path: string) => void;
}) {
    const formatter = useFormat();
    const { t } = useT();
    const [span, setSpan] = useState(6);
    const [project, setProject] = useState('');
    const [month, setMonth] = useState('');

    const now = new Date(today + 'T12:00:00Z');
    const months = Array.from({ length: span }, (_, n) => {
        const when = new Date(
            Date.UTC(now.getUTCFullYear(), now.getUTCMonth() + 1 - span + n, 1),
        );

        return {
            id: when.toISOString().slice(0, 7),
            label: formatter.monthYear(when.toISOString().slice(0, 10)),
            issued: 0,
            collected: 0,
        };
    });

    for (const row of overview.movements) {
        if (project && row.project !== project) {
            continue;
        }
        const bucket = months.find((m) => m.id === row.date.slice(0, 7));
        if (!bucket) {
            continue;
        }
        if (row.kind === 'invoice') {
            bucket.issued += row.amount;
        } else if (row.kind === 'receipt') {
            bucket.collected += row.amount;
        }
    }

    const points = ['issued', 'collected'] as const;
    const maximum = Math.max(
        0,
        ...months.flatMap((m) => [m.issued, m.collected]),
    );
    const max = Math.max(4, Math.ceil(maximum / 4) * 4);
    const x = (i: number) => 2 + (96 * i) / Math.max(1, span - 1);
    const y = (n: number) => 97 - (94 * n) / max;
    const selected = months.find((m) => m.id === month);
    const total = (field: (typeof points)[number]) =>
        selected
            ? selected[field]
            : months.reduce((acc, m) => acc + m[field], 0);

    const pipeline = (
        <Distribution
            title={t('Sales pipeline')}
            labels={stages}
            counts={overview.stages}
            ring
            link="CRM"
            open={() => go('sales')}
        />
    );

    return (
        <div className="rep-grid">
            <div className="rep-summary">
                {metrics}
                {hasFinance ? (
                    <section
                        className="rep-graph"
                        aria-label={t('Invoices and receipts')}
                    >
                        <header>
                            <h3>{t('Invoices and receipts')}</h3>
                            <div>
                                <select
                                    aria-label={t('Billing project')}
                                    value={project}
                                    onChange={(e) => setProject(e.target.value)}
                                >
                                    <option value="">
                                        {t('All projects')}
                                    </option>
                                    {overview.projects.map((p) => (
                                        <option key={p.id} value={p.id}>
                                            {p.name}
                                        </option>
                                    ))}
                                </select>
                                <select
                                    aria-label={t('Billing period')}
                                    value={span}
                                    onChange={(e) => {
                                        setSpan(Number(e.target.value));
                                        setMonth('');
                                    }}
                                >
                                    {[3, 6, 12].map((i) => (
                                        <option key={i} value={i}>
                                            {t(':count months', {
                                                count: formatter.number(i),
                                            })}
                                        </option>
                                    ))}
                                </select>
                                <button
                                    type="button"
                                    className="op-btn"
                                    onClick={() => window.print()}
                                >
                                    <Printer size={15} aria-hidden="true" />
                                    {t('Print charts')}
                                </button>
                            </div>
                        </header>
                        <p className="rep-legend" aria-live="polite">
                            <strong>
                                {selected
                                    ? selected.label
                                    : months[0].label +
                                      ' – ' +
                                      months[span - 1].label}
                            </strong>
                            <span>
                                <i />
                                {t('Invoiced')}{' '}
                                <b>{formatter.money(total('issued'))}</b>
                            </span>
                            <span>
                                <i />
                                {t('Received')}{' '}
                                <b>{formatter.money(total('collected'))}</b>
                            </span>
                            {selected && (
                                <button
                                    type="button"
                                    className="op-link"
                                    onClick={() => setMonth('')}
                                >
                                    {t('Show period')}
                                </button>
                            )}
                        </p>
                        <div className="rep-plot">
                            {[0, 1, 2, 3, 4].map((m) => (
                                <div
                                    className="rep-tick"
                                    aria-hidden="true"
                                    key={m}
                                    style={{ top: y((max * m) / 4) + '%' }}
                                >
                                    <span>
                                        {formatter.number((max * m) / 4)}
                                    </span>
                                </div>
                            ))}
                            <svg
                                aria-hidden="true"
                                viewBox="0 0 100 100"
                                preserveAspectRatio="none"
                            >
                                {points.map((key, i) => {
                                    const line = months
                                        .map(
                                            (m, idx) =>
                                                x(idx) + ',' + y(m[key]),
                                        )
                                        .join(' ');
                                    const color = i
                                        ? 'var(--rep-teal)'
                                        : 'var(--ws-gold)';

                                    return (
                                        <g key={key}>
                                            <polygon
                                                points={
                                                    '2,97 ' + line + ' 98,97'
                                                }
                                                fill={color}
                                                opacity=".08"
                                            />
                                            <polyline
                                                points={line}
                                                fill="none"
                                                stroke={color}
                                                strokeWidth="2.5"
                                                strokeLinejoin="round"
                                                vectorEffect="non-scaling-stroke"
                                                strokeDasharray={
                                                    i ? '5 3' : undefined
                                                }
                                            />
                                        </g>
                                    );
                                })}
                            </svg>
                            {months.map((m, i) => (
                                <button
                                    key={m.id}
                                    type="button"
                                    aria-label={
                                        m.label +
                                        ' · ' +
                                        t('Invoiced') +
                                        ' ' +
                                        formatter.money(m.issued) +
                                        ' · ' +
                                        t('Received') +
                                        ' ' +
                                        formatter.money(m.collected)
                                    }
                                    aria-pressed={month === m.id}
                                    onClick={() =>
                                        setMonth(month === m.id ? '' : m.id)
                                    }
                                    style={{
                                        left: x(i) + '%',
                                        width: 'min(46px,' + 96 / span + '%)',
                                    }}
                                >
                                    {points.map((key) => (
                                        <i
                                            key={key}
                                            style={{ top: y(m[key]) + '%' }}
                                        />
                                    ))}
                                    <span>{m.label}</span>
                                </button>
                            ))}
                        </div>
                        <small>
                            {maximum
                                ? t('Select a month for exact amounts.')
                                : t(
                                      'No invoice or receipt activity in this period.',
                                  )}
                        </small>
                    </section>
                ) : (
                    pipeline
                )}
            </div>
            <div
                className="rep-distributions"
                data-single={!hasFinance || undefined}
            >
                {hasFinance && pipeline}
                <Distribution
                    title={t('Delivery by task')}
                    labels={statuses}
                    counts={overview.tasks}
                    link={hasBoard ? t('Sprint board') : t('Project progress')}
                    open={() =>
                        go(hasBoard ? 'delivery?view=board' : 'delivery')
                    }
                />
            </div>
        </div>
    );
}

export default function ReportingIndex({
    organization,
    overview,
    links,
    today,
}: Props) {
    const formatter = useFormat();
    const { t } = useT();
    const work = `/work/${organization.slug}`;
    const go = (sub: string) => router.visit(`${work}/${sub}`);

    const download = () =>
        exportCSV([
            [
                'Project',
                'Client',
                'Stage',
                'Due',
                'Tasks',
                'Completed',
                'Open tickets',
                ...(links.finance ? ['Received FCFA'] : []),
            ],
            ...overview.projects.map((p) => [
                p.name,
                p.client,
                p.stage,
                p.due ?? '',
                p.all,
                p.done,
                p.tickets,
                ...(links.finance ? [p.paid] : []),
            ]),
        ]);

    return (
        <>
            <Head title={`${t('Reporting')} — ${organization.name}`} />
            <div className="op">
                <Strip
                    title={t('Portfolio overview')}
                    caption={
                        links.finance
                            ? t(
                                  'Totals cover the portfolio. Filters apply only to invoices and receipts.',
                              )
                            : t('Export the project breakdown for review.')
                    }
                >
                    {links.documents && (
                        <button
                            type="button"
                            className="op-btn"
                            onClick={() => go('documents')}
                        >
                            {t('Create branded report')}
                        </button>
                    )}
                    <Action icon={Download} onClick={download}>
                        {t('Export projects CSV')}
                    </Action>
                </Strip>
                <ReportCharts
                    overview={overview}
                    metrics={
                        <section
                            className="rep-metrics"
                            aria-label={t('Portfolio metrics')}
                        >
                            <h3>{t('Portfolio metrics')}</h3>
                            <dl>
                                {[
                                    [
                                        t('Enquiries won'),
                                        formatter.number(overview.won) +
                                            ' / ' +
                                            formatter.number(overview.leads),
                                        Users,
                                    ] as const,
                                    [
                                        t('Accepted proposals'),
                                        formatter.money(overview.accepted),
                                        ReceiptText,
                                    ] as const,
                                    ...(overview.received === null
                                        ? []
                                        : [
                                              [
                                                  t('Payments recorded'),
                                                  formatter.money(
                                                      overview.received,
                                                  ),
                                                  HandCoins,
                                              ] as const,
                                          ]),
                                ].map(([label, value, Icon]) => (
                                    <div key={label}>
                                        <dt>
                                            <span className="v-icon-tile is-sm">
                                                <Icon
                                                    size={16}
                                                    aria-hidden="true"
                                                />
                                            </span>
                                            {label}
                                        </dt>
                                        <dd>{value}</dd>
                                    </div>
                                ))}
                            </dl>
                        </section>
                    }
                    today={today}
                    hasBoard={links.board}
                    hasFinance={links.finance}
                    go={go}
                />
                <h2>{t('Project performance')}</h2>
                <DataTable
                    title={t('Project results')}
                    rows={overview.projects}
                    empty={t('Start a project to view reports.')}
                    columns={[
                        {
                            key: 'name',
                            label: t('Project'),
                            value: (r) => r.name,
                            render: (r) => (
                                <button
                                    type="button"
                                    className="op-link"
                                    onClick={() => go(`delivery?open=${r.id}`)}
                                >
                                    {r.name}
                                </button>
                            ),
                        },
                        {
                            key: 'client',
                            label: t('Client'),
                            filter: true,
                            value: (r) => r.client,
                        },
                        {
                            key: 'stage',
                            label: t('Phase'),
                            filter: true,
                            value: (r) => r.stage,
                            render: (r) =>
                                t(
                                    r.stage === 'Active'
                                        ? 'Active project'
                                        : r.stage,
                                ),
                        },
                        {
                            key: 'tasks',
                            label: t('Completion'),
                            value: (r) =>
                                r.all ? Math.round((r.done * 100) / r.all) : 0,
                            render: (r) =>
                                t(':done / :all tasks', {
                                    done: formatter.number(r.done),
                                    all: formatter.number(r.all),
                                }),
                        },
                        {
                            key: 'support',
                            label: t('Open tickets'),
                            value: (r) => r.tickets,
                        },
                        ...(links.finance
                            ? [
                                  {
                                      key: 'received',
                                      label: t('Received'),
                                      value: (r: ProjectResult) => r.paid ?? '',
                                      render: (r: ProjectResult) =>
                                          r.paid === null
                                              ? '—'
                                              : formatter.money(r.paid),
                                  },
                              ]
                            : []),
                    ]}
                    actions={(r) => [
                        {
                            icon: actionIcons.project,
                            label: t('Open project'),
                            run: () => go(`delivery?open=${r.id}`),
                        },
                        ...(links.board
                            ? [
                                  {
                                      icon: actionIcons.board,
                                      label: t('Sprint board'),
                                      run: () =>
                                          go(
                                              `delivery?view=board&open=${r.id}`,
                                          ),
                                  },
                              ]
                            : []),
                        ...(links.finance
                            ? [
                                  {
                                      icon: actionIcons.invoice,
                                      label: t('View invoices'),
                                      run: () => go(`finance?open=${r.id}`),
                                  },
                              ]
                            : []),
                        ...(links.documents
                            ? [
                                  {
                                      icon: actionIcons.draft,
                                      label: t('Draft progress report'),
                                      run: () =>
                                          go(
                                              `documents?title=${encodeURIComponent(r.name + ' · Progress report')}&kind=report&body=${encodeURIComponent('Due · ' + formatter.date(r.due) + '\n\nCompleted tasks · ' + r.done + ' of ' + r.all + '\n\nOpen tickets · ' + r.tickets)}`,
                                          ),
                                  },
                              ]
                            : []),
                    ]}
                />
            </div>
        </>
    );
}
