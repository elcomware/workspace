import { useMemo, useState } from 'react';
import { CalendarDays, FileText } from 'lucide-react';
import { Link, router } from '@inertiajs/react';
import { Button } from '@/components/v11/Button';
import { Combobox } from '@/components/v11/Controls';
import { DateField } from '@/components/v11/DateField';
import { DataTable } from '@/components/v11/DataTable';
import { Segmented } from '@/components/v11/charts';
import { actionIcons } from '@/components/v11/actionIcons';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { financeSummary } from '../../lib/finance-summary';
import { Health } from './FinancialHealth';
import { IncomeStatementSection } from './IncomeStatementSection';
import { ManagementBalanceSheetSection } from './ManagementBalanceSheetSection';
import { PostingsFeed } from './PostingsFeed';
import { CashScenarioSection } from './CashScenarioSection';
import { PostedCashBridgeSection } from './PostedCashBridgeSection';
import { PostedCashMovementsSection } from './PostedCashMovementsSection';
import { classes, lineMoney, lines, percent } from './report-lines';
import type { Line } from './report-lines';
import { prepareDocument } from './invoice-utils';
import type { Ctx } from './types';

const VIEWS = [
    ['income', 'Income statement'],
    ['health', 'Financial health'],
    ['balance', 'Balance sheet'],
    ['cash-flow', 'Posted cash movements'],
    ['cash-bridge', 'Cash balance bridge'],
    ['cash-scenario', 'Cash scenario'],
    ['projects', 'Project returns'],
    ['ratios', 'Ratios'],
    ['postings', 'Postings'],
] as const;
const VIEW_IDS = VIEWS.map(([id]) => id);
const PERIODS = [
    'All activity',
    'This month',
    'This quarter',
    'This year',
    'Custom range',
];

export function ReportsSection({
    ctx,
    entity,
    base,
    today,
    reportView,
}: {
    ctx: Ctx | null;
    entity: { id: number; name: string; currency: string };
    base: string;
    today: string;
    reportView: unknown;
}) {
    const { t } = useT();
    const view = VIEW_IDS.find((id) => id === reportView) ?? 'income';
    const setView = (next: (typeof VIEW_IDS)[number]) => {
        const target = new URL(window.location.href);
        // Remove malformed/duplicate view parameters so the next visit is canonical.
        for (const key of Array.from(target.searchParams.keys())) {
            if (key === 'view' || key.startsWith('view['))
                target.searchParams.delete(key);
        }
        if (next !== 'income') target.searchParams.set('view', next);
        // Fetch the authoritative view's props; never merge old legacy billing.
        router.get(
            target.pathname + target.search + target.hash,
            {},
            { preserveScroll: true },
        );
    };
    const switcher = (
        <div className="fw-bar income-report-picker">
            <Segmented
                label={t('Report')}
                value={view}
                items={VIEWS.map(([id, label]) => ({ id, label: t(label) }))}
                onChange={(id) => {
                    const next = VIEW_IDS.find((candidate) => candidate === id);
                    if (next) setView(next);
                }}
            />
            <div className="income-report-phone-picker">
                <Combobox
                    label={t('Report')}
                    value={view}
                    options={VIEWS.map(([id, label]) => ({
                        value: id,
                        label: t(label),
                    }))}
                    onChange={(id) => {
                        const next = VIEW_IDS.find(
                            (candidate) => candidate === id,
                        );
                        if (next) setView(next);
                    }}
                />
            </div>
            <Link
                href={`${base}/settings/reporting-rates`}
                className="fw-overview-link"
            >
                {t('Reporting rates')}
            </Link>
        </div>
    );
    return (
        <div className="suite fin-desk fw-reports">
            {switcher}
            {view === 'income' ? (
                <IncomeStatementSection
                    key={entity.id}
                    entityId={entity.id}
                    base={base}
                    today={today}
                />
            ) : view === 'balance' ? (
                <ManagementBalanceSheetSection
                    key={entity.id}
                    base={base}
                    entity={entity}
                    today={today}
                />
            ) : view === 'cash-flow' ? (
                <PostedCashMovementsSection
                    key={entity.id}
                    base={base}
                    entity={entity}
                    today={today}
                />
            ) : view === 'cash-bridge' ? (
                <PostedCashBridgeSection
                    key={entity.id}
                    base={base}
                    entity={entity}
                    today={today}
                />
            ) : view === 'cash-scenario' ? (
                <CashScenarioSection
                    key={entity.id + ':' + entity.currency + ':' + today}
                    base={base}
                    entity={entity}
                    today={today}
                />
            ) : ctx ? (
                <LegacyReports
                    ctx={ctx}
                    view={view}
                    jump={(destination) => {
                        const next = VIEWS.find(
                            ([, label]) => label === destination,
                        );
                        if (next) setView(next[0]);
                        else if (destination === 'Journal') setView('postings');
                    }}
                />
            ) : null}
        </div>
    );
}

/** Existing activity summaries remain separate from the posted management statement. */
function LegacyReports({
    ctx,
    view,
    jump,
}: {
    ctx: Ctx;
    view: Exclude<
        (typeof VIEW_IDS)[number],
        'income' | 'balance' | 'cash-flow' | 'cash-bridge' | 'cash-scenario'
    >;
    jump: (destination: string) => void;
}) {
    const formatter = useFormat();
    const { t } = useT();
    const [period, setPeriod] = useState(PERIODS[0]);
    const cutoff = ctx.billing.today;
    const [start, setStart] = useState(cutoff.slice(0, 7) + '-01');
    const [end, setEnd] = useState(cutoff);
    const month = Number(cutoff.slice(5, 7));
    const from = [
        '',
        cutoff.slice(0, 7) + '-01',
        cutoff.slice(0, 5) +
            String(Math.floor((month - 1) / 3) * 3 + 1).padStart(2, '0') +
            '-01',
        cutoff.slice(0, 5) + '01-01',
        start,
    ][PERIODS.indexOf(period)];
    const to = period === 'Custom range' ? end : cutoff;
    const invalid =
        !to ||
        to > cutoff ||
        from > to ||
        (period === 'Custom range' && !start);
    const postings = ctx.billing.postings;
    const projects = ctx.billing.projects;
    const s = useMemo(
        () => financeSummary(postings, projects, from, to),
        [postings, projects, from, to],
    );
    const reports = lines(s);
    // These ratios are activity estimates. The old cash-flow proxies are not posted cash.
    const activityRatios = s.ratios.filter(
        (ratio) => !ratio.formula.startsWith('Operating cash flow'),
    );

    const print = () =>
        prepareDocument(ctx.work, {
            kind: 'Report',
            title: 'Activity summary · ' + to,
            recipient: ctx.organization.name + ' · Executive office',
            body: [
                'Period · ' + (from || 'Opening') + ' to ' + to + ' · FCFA',
                ...(
                    [
                        ['Revenue and cost activity', reports.revenue],
                        ['Assets', reports.balance],
                        ['Liabilities and equity', reports.funds],
                    ] as [string, Line[]][]
                ).flatMap(([head, items]) => [
                    '## ' + head,
                    ...items.map(
                        ([label, n]) => label + ' · ' + lineMoney(formatter, n),
                    ),
                ]),
                '## Project returns',
                ...s.projectRows.map(
                    (r) =>
                        r.name +
                        ' · Revenue ' +
                        lineMoney(formatter, r.revenue) +
                        ' · Direct cost ' +
                        lineMoney(formatter, r.cost) +
                        ' · ROI ' +
                        percent(formatter, r.roi),
                ),
                '## Activity ratios (estimates)',
                ...activityRatios.map(
                    (r) => r.id + ' · ' + percent(formatter, r.value, r.unit),
                ),
                'Activity summary, not the posted management income statement. Returns reflect the selected period and recorded expenses. A dash means no positive denominator.',
            ].join('\n'),
        });

    return (
        <>
            <p className="fw-notice">
                {t(
                    'Activity summary from invoices, payments and recorded operations. Separate from the posted books.',
                )}
            </p>
            <div className="fw-scope">
                <CalendarDays size={16} aria-hidden="true" />
                <Combobox
                    label="Reporting period"
                    options={PERIODS}
                    value={period}
                    onChange={setPeriod}
                />
                {period === 'Custom range' ? (
                    <>
                        <DateField
                            label="Period start"
                            value={start}
                            onChange={setStart}
                        />
                        <DateField
                            label="Period end"
                            value={end}
                            onChange={setEnd}
                        />
                    </>
                ) : (
                    <small>
                        {from
                            ? formatter.date(from) + ' to ' + formatter.date(to)
                            : 'Through ' + formatter.date(to)}
                    </small>
                )}
                <Button disabled={invalid} onClick={print}>
                    <FileText size={15} aria-hidden="true" />
                    {t('Draft activity summary')}
                </Button>
            </div>
            {invalid ? (
                <p role="alert" className="fin-negative">
                    Choose a complete range with the start on or before the end
                    and no future dates.
                </p>
            ) : (
                <>
                    {view === 'health' && <Health s={s} jump={jump} />}
                    {view === 'projects' && (
                        <>
                            <small className="suite-muted">
                                Direct project costs only. Shared overheads and
                                unallocated payroll are excluded.
                            </small>
                            <DataTable
                                title="Project returns"
                                help="Subtract direct costs from invoiced revenue. Divide that result by direct costs for ROI or by revenue for margin. To see ROI, record a project cost or supplier bill in the journal. Amounts due are closing balances."
                                rows={s.projectRows}
                                columns={[
                                    {
                                        key: 'name',
                                        label: 'Project',
                                        value: (r) => r.name,
                                    },
                                    {
                                        key: 'client',
                                        label: 'Client',
                                        value: (r) => r.client,
                                        filter: true,
                                    },
                                    {
                                        key: 'revenue',
                                        label: 'Invoiced',
                                        value: (r) => r.revenue,
                                        render: (r) =>
                                            lineMoney(formatter, r.revenue),
                                        align: 'right',
                                    },
                                    {
                                        key: 'cost',
                                        label: 'Direct cost',
                                        value: (r) => r.cost,
                                        render: (r) =>
                                            lineMoney(formatter, r.cost),
                                        align: 'right',
                                    },
                                    {
                                        key: 'profit',
                                        label: 'Contribution',
                                        value: (r) => r.profit,
                                        render: (r) => (
                                            <span className={classes(r.profit)}>
                                                {lineMoney(formatter, r.profit)}
                                            </span>
                                        ),
                                        align: 'right',
                                    },
                                    {
                                        key: 'roi',
                                        label: 'ROI',
                                        value: (r) => r.roi ?? '',
                                        render: (r) => (
                                            <strong>
                                                {percent(formatter, r.roi)}
                                            </strong>
                                        ),
                                        align: 'right',
                                    },
                                    {
                                        key: 'margin',
                                        label: 'Margin',
                                        value: (r) => r.margin ?? '',
                                        render: (r) =>
                                            percent(formatter, r.margin),
                                        align: 'right',
                                    },
                                    {
                                        key: 'collected',
                                        label: 'Received',
                                        value: (r) => r.collected,
                                        render: (r) =>
                                            lineMoney(formatter, r.collected),
                                        align: 'right',
                                    },
                                    {
                                        key: 'outstanding',
                                        label: 'Due',
                                        value: (r) => r.outstanding,
                                        render: (r) =>
                                            lineMoney(formatter, r.outstanding),
                                        align: 'right',
                                    },
                                ]}
                                actions={(r) => [
                                    {
                                        icon: actionIcons.project,
                                        label: 'View project',
                                        run: () =>
                                            router.visit(
                                                ctx.work +
                                                    '/delivery?open=' +
                                                    r.id,
                                            ),
                                    },
                                    {
                                        icon: actionIcons.invoice,
                                        label: 'Project invoices',
                                        run: () => {
                                            router.visit(
                                                ctx.base +
                                                    '?section=invoices&entity=' +
                                                    ctx.entityId +
                                                    '&project=' +
                                                    r.id,
                                            );
                                        },
                                    },
                                ]}
                            />
                        </>
                    )}
                    {view === 'ratios' && (
                        <DataTable
                            title={t('Activity ratios (estimates)')}
                            help={t(
                                'These ratios use activity estimates, not posted cash movements. A dash means the denominator is zero or negative.',
                            )}
                            rows={activityRatios}
                            columns={[
                                {
                                    key: 'id',
                                    label: 'Measure',
                                    value: (r) => r.id,
                                },
                                {
                                    key: 'group',
                                    label: 'Category',
                                    value: (r) => r.group,
                                    filter: true,
                                },
                                {
                                    key: 'value',
                                    label: 'Result',
                                    value: (r) =>
                                        r.value === null
                                            ? ''
                                            : percent(
                                                  formatter,
                                                  r.value,
                                                  r.unit,
                                              ),
                                    render: (r) => (
                                        <strong
                                            className={classes(r.value ?? 0)}
                                        >
                                            {percent(
                                                formatter,
                                                r.value,
                                                r.unit,
                                            )}
                                        </strong>
                                    ),
                                    align: 'right',
                                },
                                {
                                    key: 'formula',
                                    label: 'Calculation',
                                    value: (r) => r.formula,
                                },
                            ]}
                        />
                    )}
                    {view === 'postings' && <PostingsFeed s={s} ctx={ctx} />}
                    {s.estimates > 0 && (
                        <small className="fin-legacy">
                            * {s.estimates} estimated posting{' '}
                            {s.estimates === 1 ? 'date' : 'dates'} in closing
                            balances. Missing payroll approvals use the pay
                            month.
                        </small>
                    )}
                </>
            )}
        </>
    );
}
