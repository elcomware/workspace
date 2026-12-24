import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import {
    ArrowUpRight,
    ChartNoAxesCombined,
    ListChecks,
    Printer,
    ReceiptText,
} from 'lucide-react';
import { useState, type ReactNode, type CSSProperties } from 'react';
import { Button } from '@/components/design-system/Button';
import { Combobox } from '@/components/design-system/Controls';
import { HelpTip } from '@/components/design-system/HelpTip';
import { Panel } from '@/components/design-system/Panel';
import type { Overview } from './types';

const stages = ['New', 'Discovery', 'Proposal', 'Won', 'Lost'];
const statuses = ['Backlog', 'To do', 'In progress', 'Review', 'Done'];
const stageColours = [
    'var(--ws)',
    'var(--chart-3)',
    'var(--chart-4)',
    'var(--success)',
    'var(--danger)',
];
const taskColours = [
    'var(--quiet)',
    'var(--chart-3)',
    'var(--ws)',
    'var(--chart-4)',
    'var(--success)',
];

function Distribution({
    title,
    labels,
    counts,
    colours,
    open,
    link,
    ring = false,
}: {
    title: string;
    labels: string[];
    counts: Record<string, number>;
    colours: string[];
    open: () => void;
    link: string;
    ring?: boolean;
}) {
    const { t } = useT();
    const formatter = useFormat();
    const Icon = ring ? ListChecks : ChartNoAxesCombined;
    const total = labels.reduce((acc, name) => acc + (counts[name] ?? 0), 0);
    let end = 0;
    const groups = labels.map((name, i) => {
        const count = counts[name] ?? 0;
        const start = end;
        end += total ? (count / total) * 100 : 0;
        return { name, count, start, end, colour: colours[i] };
    });
    const largest = Math.max(1, ...groups.map((g) => g.count));
    const step = Math.max(1, Math.ceil(largest / 4));
    const ticks = Array.from(
        { length: Math.ceil(largest / step) + 1 },
        (_, i) => i * step,
    );
    const ceiling = ticks[ticks.length - 1];

    return (
        <Panel
            className={ring ? 'rep-delivery' : 'rep-sales'}
            title={
                <span className="rep-panel-title">
                    <span className="v-icon-tile is-sm">
                        <Icon size={16} aria-hidden="true" />
                    </span>
                    {title}
                </span>
            }
            actions={
                <div className="rep-distribution-actions">
                    {!ring && (
                        <strong className="rep-total">
                            {formatter.number(total)} {t('Enquiries')}
                        </strong>
                    )}
                    <Button variant="ghost" size="sm" onClick={open}>
                        {link}
                        <ArrowUpRight size={15} aria-hidden="true" />
                    </Button>
                </div>
            }
        >
            <div className={ring ? 'rep-mix' : 'rep-stages'}>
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
                            {t('Tasks')}
                        </span>
                    </div>
                )}
                <ul>
                    {groups.map((g) => (
                        <li key={g.name}>
                            {ring && (
                                <i
                                    aria-hidden="true"
                                    style={{ background: g.colour }}
                                />
                            )}
                            <span>
                                {t(g.name === 'Review' ? 'In review' : g.name)}
                            </span>
                            {!ring && (
                                <div
                                    className="rep-track"
                                    style={
                                        {
                                            '--rep-grid-step':
                                                100 / (ticks.length - 1) + '%',
                                        } as CSSProperties
                                    }
                                >
                                    <div
                                        style={{
                                            background: g.colour,
                                            width:
                                                (g.count / ceiling) * 100 + '%',
                                        }}
                                    />
                                    <b
                                        style={{
                                            left:
                                                (g.count / ceiling) * 100 + '%',
                                        }}
                                    >
                                        {formatter.number(g.count)}
                                    </b>
                                </div>
                            )}
                            {ring && (
                                <>
                                    <b>{formatter.number(g.count)}</b>
                                    <small>
                                        {total
                                            ? formatter.percent(g.count / total)
                                            : '—'}
                                    </small>
                                </>
                            )}
                        </li>
                    ))}
                </ul>
                {!ring && (
                    <div className="rep-axis" aria-hidden="true">
                        {ticks.map((tick) => (
                            <span
                                key={tick}
                                style={{ left: (tick / ceiling) * 100 + '%' }}
                            >
                                {formatter.number(tick)}
                            </span>
                        ))}
                    </div>
                )}
            </div>
        </Panel>
    );
}

function BillingChart({
    overview,
    today,
}: {
    overview: Overview;
    today: string;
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
        if (project && row.project !== project) continue;
        const bucket = months.find((m) => m.id === row.date.slice(0, 7));
        if (!bucket) continue;
        if (row.kind === 'invoice') bucket.issued += row.amount;
        else if (row.kind === 'receipt') bucket.collected += row.amount;
    }

    const points = ['issued', 'collected'] as const;
    const values = months.flatMap((m) => [m.issued, m.collected]);
    const maximum = Math.max(0, ...values);
    const minimum = Math.min(0, ...values);
    const step = Math.max(1, Math.ceil((maximum - minimum) / 4));
    const floor = Math.floor(minimum / step) * step;
    const ceiling = Math.max(floor + step, Math.ceil(maximum / step) * step);
    const axisTicks = Array.from(
        { length: Math.round((ceiling - floor) / step) + 1 },
        (_, i) => floor + i * step,
    );
    const y = (value: number) =>
        100 - ((value - floor) / (ceiling - floor)) * 100;
    const selected = months.find((m) => m.id === month);
    const total = (field: (typeof points)[number]) =>
        selected
            ? selected[field]
            : months.reduce((acc, m) => acc + m[field], 0);

    return (
        <Panel
            className="rep-graph"
            aria-label={t('Invoices and receipts')}
            title={
                <span className="rep-panel-title">
                    <span className="v-icon-tile is-sm">
                        <ReceiptText size={16} aria-hidden="true" />
                    </span>
                    {t('Invoices and receipts')}
                </span>
            }
            actions={
                <HelpTip label={t('Invoices and receipts')}>
                    {t(
                        'Totals cover the portfolio. Filters apply only to invoices and receipts.',
                    )}
                </HelpTip>
            }
        >
            <div className="rep-filters">
                <div className="rep-filter">
                    <span>{t('Billing project')}</span>
                    <Combobox
                        label={t('Billing project')}
                        value={project}
                        options={[
                            { value: '', label: t('All projects') },
                            ...overview.projects.map((p) => ({
                                value: p.id,
                                label: p.name,
                            })),
                        ]}
                        onChange={setProject}
                    />
                </div>
                <div className="rep-filter">
                    <span>{t('Billing period')}</span>
                    <Combobox
                        label={t('Billing period')}
                        value={span}
                        options={[3, 6, 12].map((i) => ({
                            value: i,
                            label: t(':count months', {
                                count: formatter.number(i),
                            }),
                        }))}
                        onChange={(value) => {
                            setSpan(Number(value));
                            setMonth('');
                        }}
                    />
                </div>
                <Button size="sm" onClick={() => window.print()}>
                    <Printer size={15} aria-hidden="true" />
                    {t('Print charts')}
                </Button>
                <p className="rep-scope">
                    {t(
                        'Totals cover the portfolio. Filters apply only to invoices and receipts.',
                    )}
                </p>
            </div>
            <div className="rep-plot">
                {axisTicks.map((tick) => (
                    <div
                        className="rep-tick"
                        aria-hidden="true"
                        key={tick}
                        style={{ top: y(tick) + '%' }}
                    >
                        <span>{formatter.number(tick)}</span>
                    </div>
                ))}
                <div className="rep-bars" data-many={span > 6 || undefined}>
                    {months.map((m) => (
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
                            onClick={() => setMonth(month === m.id ? '' : m.id)}
                        >
                            {points.map((key) => (
                                <i
                                    aria-hidden="true"
                                    key={key}
                                    style={{
                                        top: Math.min(y(m[key]), y(0)) + '%',
                                        height:
                                            Math.abs(y(m[key]) - y(0)) + '%',
                                    }}
                                />
                            ))}
                            <span>{m.label}</span>
                        </button>
                    ))}
                </div>
            </div>
            <p className="rep-legend" aria-live="polite">
                <strong>
                    {selected
                        ? selected.label
                        : months[0].label + ' – ' + months[span - 1].label}
                </strong>
                <span>
                    <i aria-hidden="true" />
                    {t('Invoiced')} <b>{formatter.money(total('issued'))}</b>
                </span>
                <span>
                    <i aria-hidden="true" />
                    {t('Received')} <b>{formatter.money(total('collected'))}</b>
                </span>
                {selected && (
                    <Button
                        size="sm"
                        variant="ghost"
                        onClick={() => setMonth('')}
                    >
                        {t('Show period')}
                    </Button>
                )}
            </p>
            <small>
                {maximum || minimum
                    ? t('Select a month for exact amounts.')
                    : t('No invoice or receipt activity in this period.')}
            </small>
        </Panel>
    );
}

export function ReportCharts({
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
    const { t } = useT();

    return (
        <div className="rep-grid">
            <div className="rep-summary">
                {metrics}
                <Distribution
                    title={t('Sales pipeline')}
                    labels={stages}
                    counts={overview.stages}
                    colours={stageColours}
                    link={t('CRM')}
                    open={() => go('sales')}
                />
            </div>
            <div className="rep-details" data-single={!hasFinance || undefined}>
                {hasFinance && (
                    <BillingChart overview={overview} today={today} />
                )}
                <Distribution
                    title={t('Delivery by task')}
                    labels={statuses}
                    counts={overview.tasks}
                    colours={taskColours}
                    ring
                    link={hasBoard ? t('Sprint board') : t('Project progress')}
                    open={() =>
                        go(hasBoard ? 'delivery?view=board' : 'delivery')
                    }
                />
            </div>
        </div>
    );
}
