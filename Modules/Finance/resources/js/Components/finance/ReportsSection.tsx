import { useMemo, useState } from 'react';
import { CalendarDays, ChevronRight, FileText } from 'lucide-react';
import { router } from '@inertiajs/react';
import { BadgeCheck } from 'lucide-react';
import { Button } from '@/components/v11/Button';
import { Combobox } from '@/components/v11/Controls';
import { DateField } from '@/components/v11/DateField';
import { DataTable } from '@/components/v11/DataTable';
import { Segmented } from '@/components/v11/charts';
import { actionIcons } from '@/components/v11/actionIcons';
import { useFormat } from '@/lib/format';
import { financeSummary } from '../../lib/finance-summary';
import { Health } from './FinancialHealth';
import { History } from './CashHistory';
import { PostingsFeed } from './PostingsFeed';
import { classes, lineMoney, lines, percent, Statement } from './report-lines';
import type { Line } from './report-lines';
import { prepareDocument } from './invoice-utils';
import type { Ctx } from './types';

const VIEWS = [
    'Financial health',
    'Income statement',
    'Balance sheet',
    'Cash flow',
    'Project returns',
    'Ratios',
    'Postings',
];
const PERIODS = [
    'All activity',
    'This month',
    'This quarter',
    'This year',
    'Custom range',
];

/** Management reports built from the postings feed: statements, project returns, ratios. */
export function ReportsSection({ ctx }: { ctx: Ctx }) {
    const formatter = useFormat();
    const [view, setView] = useState('Financial health');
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
    const jump = (destination: string) =>
        setView(destination === 'Journal' ? 'Postings' : destination);

    const print = () =>
        prepareDocument(ctx.work, {
            kind: 'Report',
            title: 'Financial review · ' + to,
            recipient: ctx.organization.name + ' · Executive office',
            body: [
                'Period · ' + (from || 'Opening') + ' to ' + to + ' · FCFA',
                ...(
                    [
                        ['Income statement', reports.revenue],
                        ['Assets', reports.balance],
                        ['Liabilities and equity', reports.funds],
                        ['Cash flow', reports.activities],
                        ['Cash reconciliation', reports.cash],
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
                '## Financial ratios',
                ...s.ratios.map(
                    (r) => r.id + ' · ' + percent(formatter, r.value, r.unit),
                ),
                'Management illustration. Returns reflect the selected period and recorded expenses. A dash means no positive denominator.',
            ].join('\n'),
        });

    return (
        <div className="suite fin-desk fw-reports">
            <div className="fw-bar">
                <Segmented
                    label="Report"
                    value={view}
                    items={VIEWS.map((v) => ({ id: v, label: v }))}
                    onChange={setView}
                />
            </div>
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
                    Draft report
                </Button>
            </div>
            {invalid ? (
                <p role="alert" className="fin-negative">
                    Choose a complete range with the start on or before the end
                    and no future dates.
                </p>
            ) : (
                <>
                    {view === 'Financial health' && (
                        <Health s={s} jump={jump} />
                    )}
                    {view === 'Income statement' && (
                        <div className="suite-grid">
                            <Statement
                                title="Income statement"
                                items={reports.revenue}
                            />
                            <section className="suite-card">
                                <h3>Performance notes</h3>
                                <p>
                                    Invoiced services count as earned on issue.
                                    Receipts reduce amounts due. Drafts and
                                    unbilled proposals are excluded.
                                </p>
                                <p>
                                    Approved vouchers recognise staff costs
                                    once. Payment clears net salaries payable.
                                    Employer benefits, contributions and
                                    deductions remain in provisions until
                                    recorded as settled.
                                </p>
                                <p>
                                    Gross profit reflects costs assigned to
                                    projects. Tax is included only when entered
                                    in the journal.
                                </p>
                                <button
                                    className="suite-btn"
                                    onClick={() => jump('Postings')}
                                >
                                    Trace entries <ChevronRight size={15} />
                                </button>
                            </section>
                        </div>
                    )}
                    {view === 'Balance sheet' && (
                        <>
                            <div className="suite-head">
                                <small>
                                    Balances at {to}, including all earlier
                                    periods
                                </small>
                                <span className="suite-pill">
                                    <BadgeCheck size={15} />
                                    {Math.round(s.assets) ===
                                    Math.round(s.liabilities + s.equity)
                                        ? 'Assets equal liabilities and equity'
                                        : 'Review the balance difference'}
                                </span>
                            </div>
                            <div className="suite-grid">
                                <Statement
                                    title="Assets"
                                    items={reports.balance}
                                />
                                <Statement
                                    title="Liabilities and equity"
                                    items={reports.funds}
                                />
                            </div>
                        </>
                    )}
                    {view === 'Cash flow' && (
                        <>
                            <div className="suite-grid">
                                <Statement
                                    title="Cash reconciliation"
                                    items={reports.cash}
                                />
                                <Statement
                                    title="Net cash by activity"
                                    items={reports.activities}
                                />
                            </div>
                            <History s={s} />
                        </>
                    )}
                    {view === 'Project returns' && (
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
                    {view === 'Ratios' && (
                        <DataTable
                            title="Financial ratios"
                            help="Ratios use activity in the selected period and balances at its close. Results are not annualised. A dash means the denominator is zero or negative."
                            rows={s.ratios}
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
                    {view === 'Postings' && <PostingsFeed s={s} ctx={ctx} />}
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
        </div>
    );
}
