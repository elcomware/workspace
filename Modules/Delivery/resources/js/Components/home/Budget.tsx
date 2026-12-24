import { useFormat } from '@/lib/format';
import { SectionAction } from '@/components/design-system/WorkspaceNav';
import { Button } from '@/components/design-system/Button';
import { Panel } from '@/components/design-system/Panel';
import { Editor } from '@/components/design-system/OperationsKit';
import { toast } from 'sonner';
import {
    Combobox,
    InlineText,
    saveWithUndo,
} from '@/components/design-system/Controls';
import { useState } from 'react';
import { DataTable } from '@/components/design-system/DataTable';
import { cash, type Selected, type Performance } from './model';
import './budget.css';
function Spending({ m, end }: { m: Performance; end: string }) {
    const formatter = useFormat();
    const last = m.series[m.series.length - 1];
    const start = Date.parse(m.series[0].iso),
        today = Date.parse(last.iso);
    const finish = Math.max(today, Date.parse(end) || today);
    const x = (iso: string) =>
        20 + (760 * (Date.parse(iso) - start)) / Math.max(1, finish - start);
    const scale = Math.max(1, m.budget, m.eac || 0, m.ac);
    const y = (n: number) => 158 - (139 * n) / scale;
    const lines = [
        [
            'pv',
            'Planned spend',
            'The budget spread evenly from start to finish.',
        ],
        [
            'ev',
            'Value of work done',
            'The budgeted value of tasks marked complete.',
        ],
        ['ac', 'Actual spend', 'All recorded costs through this date.'],
    ] as const;
    return (
        <Panel
            title="Spending over time"
            description={'Budget ' + cash(formatter, m.budget, m.currency)}
        >
            <div className="v-line">
                {lines.map(([key, name, tip], i) => (
                    <span key={key} title={tip} className="money-key">
                        <i
                            style={{
                                background: 'var(--chart-' + (i + 1) + ')',
                            }}
                        />
                        {name}
                    </span>
                ))}
                {m.eac !== null && (
                    <span title="Projected total if spending continues at the current rate.">
                        ┄ Forecast
                    </span>
                )}
            </div>
            <svg
                role="img"
                aria-label="Project costs over time"
                viewBox="0 0 800 180"
                width="100%"
            >
                <path
                    stroke="var(--quiet)"
                    strokeDasharray="3 4"
                    d={'M20 ' + y(m.budget) + 'H780'}
                />
                <path stroke="var(--quiet)" d={'M' + x(last.iso) + ' 15V160'} />
                <text
                    x={x(last.iso)}
                    y={12}
                    textAnchor="middle"
                    fill="var(--ink)"
                >
                    Today
                </text>
                {lines.map(([key, name, tip], i) => (
                    <g key={name} stroke={'var(--chart-' + (i + 1) + ')'}>
                        <title>{tip}</title>
                        <polyline
                            strokeWidth="3"
                            fill="none"
                            points={
                                m.series
                                    .map((s) => x(s.iso) + ',' + y(s[key]))
                                    .join(' ') +
                                (key === 'pv' ? ' 780,' + y(m.budget) : '')
                            }
                        />
                        {m.series.map((s) => (
                            <circle
                                key={s.iso}
                                r="3"
                                cx={x(s.iso)}
                                cy={y(s[key])}
                                fill="var(--surface)"
                            >
                                <title>
                                    {formatter.date(s.iso)} · {name} ·{' '}
                                    {cash(formatter, s[key], m.currency)}
                                </title>
                            </circle>
                        ))}
                    </g>
                ))}
                {m.eac !== null && (
                    <path
                        d={
                            'M' +
                            x(last.iso) +
                            ' ' +
                            y(m.ac) +
                            ' L780 ' +
                            y(m.eac)
                        }
                        stroke="var(--chart-3)"
                        strokeWidth="3"
                        strokeDasharray="7 5"
                    />
                )}
            </svg>
            <div className="v-line">
                <small>{formatter.date(m.series[0].iso)}</small>
                <span className="dx-end" />
                <small>
                    {formatter.date(finish === today ? last.iso : end)}
                </small>
            </div>
        </Panel>
    );
}
export default function Budget({
    project,
    metrics: m,
    canManage,
    send,
    base,
}: Selected) {
    const formatter = useFormat();
    const [adding, add] = useState(false);
    const [source, pick] = useState('');
    const money = (n: number | null) =>
        n === null ? 'Not enough data' : cash(formatter, n, m.currency);
    const fraction = (a: number, b: number) =>
        b ? formatter.percent(a / b) : '—';
    const variance = m.ac - m.ev;
    const schedule =
        m.spi === null
            ? 'No plan yet'
            : Math.round(m.spi * 100) === 100
              ? 'On schedule'
              : formatter.percent(Math.abs(m.spi - 1)) +
                ' ' +
                (m.spi < 1 ? 'behind' : 'ahead of') +
                ' plan';
    const outlook =
        m.vac === null
            ? 'More work must be recorded before we can forecast the final cost.'
            : m.vac === 0
              ? 'On budget'
              : money(Math.abs(m.vac)) +
                (m.vac < 0 ? ' over budget' : ' under budget');
    const phases = m.phases.map((ph) => ({
        ...ph,
        amount: Object.values(ph.allocations ?? {}).reduce((a, b) => a + b, 0),
        spent: m.entries
            .filter((e) => e.phaseId === ph.id)
            .reduce((a, b) => a + b.amount, 0),
    }));
    const expert = [
        ['Planned value (PV)', 'Budget × planned progress', money(m.pv)],
        [
            'Earned value (EV)',
            'Budget × completed share of points',
            money(m.ev),
        ],
        [
            'Actual cost (AC)',
            'Team time + purchases + other costs',
            money(m.ac),
        ],
        [
            'Schedule performance (SPI)',
            'EV ÷ PV',
            m.spi === null ? undefined : formatter.number(m.spi, 2),
        ],
        [
            'Cost performance (CPI)',
            'EV ÷ AC',
            m.cpi === null ? undefined : formatter.number(m.cpi, 2),
        ],
        ['Estimate at completion (EAC)', 'Budget ÷ CPI', money(m.eac)],
        ['Cost to finish (ETC)', 'EAC − AC', money(m.etc)],
        ['Variance at completion (VAC)', 'Budget − EAC', money(m.vac)],
    ];
    return (
        <>
            {canManage && project.stage !== 'Complete' && (
                <SectionAction>
                    <Button variant="primary" onClick={() => add(true)}>
                        Add allocation
                    </Button>
                </SectionAction>
            )}
            <Panel title="How is spending tracking?">
                <p className="money-summary">
                    You have spent <strong>{money(m.ac)}</strong> of{' '}
                    {money(m.budget)} ({fraction(m.ac, m.budget)}).{' '}
                    {m.ev > 0 && (
                        <>
                            For the work finished so far, the plan allowed{' '}
                            {money(m.ev)}. Spending is{' '}
                            {variance === 0
                                ? 'on plan'
                                : fraction(Math.abs(variance), m.ev) +
                                  (variance > 0 ? ' higher' : ' lower') +
                                  ' than planned'}
                            .{' '}
                        </>
                    )}
                    {m.eac !== null
                        ? 'At this rate the project will finish at about ' +
                          money(m.eac) +
                          ', ' +
                          outlook +
                          '.'
                        : outlook}
                </p>
            </Panel>
            <div className="money-tiles">
                <Panel title="Spent so far">
                    <strong>{money(m.ac)}</strong>
                    <progress max={m.budget || 1} value={m.ac} />
                </Panel>
                <Panel title="Schedule">
                    <strong>{schedule}</strong>
                    <small>Based on completed work</small>
                </Panel>
                <Panel title="Forecast at finish">
                    <strong>{money(m.eac)}</strong>
                    <small>{outlook}</small>
                </Panel>
            </div>
            <Spending m={m} end={m.phases.at(-1)?.end || project.due} />
            <DataTable
                title="Budget by phase"
                rows={phases}
                columns={[
                    { key: 'phase', label: 'Phase', value: (r) => r.name },
                    {
                        key: 'amount',
                        label: 'Budget',
                        align: 'right',
                        value: (r) => r.amount,
                        render: (r) =>
                            canManage && project.stage !== 'Complete' ? (
                                <InlineText
                                    type="number"
                                    label={'Budget for ' + r.name}
                                    display={money(r.amount)}
                                    value={String(r.amount)}
                                    required
                                    onChange={(v) => {
                                        const save = (
                                            amount: string | number,
                                        ) =>
                                            send(
                                                '/projects/' +
                                                    project.id +
                                                    '/control/allocation',
                                                {
                                                    phase: r.id,
                                                    category: 'Total',
                                                    total: true,
                                                    amount,
                                                },
                                            );
                                        return saveWithUndo(
                                            'Phase budget',
                                            () => save(v),
                                            () => save(r.amount),
                                        );
                                    }}
                                />
                            ) : (
                                money(r.amount)
                            ),
                    },
                    {
                        key: 'spent',
                        label: 'Spent',
                        value: (r) => r.spent,
                        render: (r) => money(r.spent),
                    },
                    {
                        key: 'left',
                        label: 'Remaining',
                        value: (r) => r.amount - r.spent,
                        render: (r) => money(r.amount - r.spent),
                    },
                    {
                        key: 'used',
                        label: 'Used',
                        value: (r) => r.spent / (r.amount || 1),
                        render: (r) => (
                            <>
                                {fraction(r.spent, r.amount)}{' '}
                                <progress
                                    style={{ width: 55 }}
                                    value={r.spent}
                                    max={r.amount || 1}
                                />
                            </>
                        ),
                    },
                    {
                        key: 'forecast',
                        label: 'Forecast',
                        value: (r) => (m.cpi ? r.amount / m.cpi : 0),
                        render: (r) =>
                            money(
                                m.cpi
                                    ? Math.max(r.spent, r.amount / m.cpi)
                                    : null,
                            ),
                    },
                ]}
            />
            <small>
                Unallocated ·{' '}
                {money(m.budget - phases.reduce((n, r) => n + r.amount, 0))}.
                Editing a phase scales its categories together. Time follows the
                task’s phase. Other costs use the date recorded.
            </small>
            <Panel
                title="Where the money went"
                description="Choose a source to check its entries."
            >
                <div className="money-tiles">
                    {Object.entries({
                        time: 'Team time',
                        finance: 'Purchases from Finance',
                        logs: 'Other costs',
                    }).map(([key, label]) => (
                        <Button
                            key={key}
                            aria-pressed={source === key}
                            onClick={() => pick(source === key ? '' : key)}
                        >
                            {label} · {money(m.actual[key])}
                        </Button>
                    ))}
                </div>
                {source &&
                    (!m.entries.some((e) => e.source === source) ? (
                        <p>No costs recorded.</p>
                    ) : (
                        m.entries
                            .filter((e) => e.source === source)
                            .map((e, i) => (
                                <div className="v-line" key={i}>
                                    <small>{formatter.date(e.date)}</small>
                                    {e.taskId ? (
                                        <a
                                            href={
                                                base +
                                                '?project=' +
                                                project.id +
                                                '&tab=work&task=' +
                                                e.taskId
                                            }
                                        >
                                            {e.title}
                                        </a>
                                    ) : (
                                        e.title
                                    )}
                                    <span className="dx-end" />
                                    {money(e.amount)}
                                </div>
                            ))
                    ))}
            </Panel>
            <details className="v-panel">
                <summary>Earned value details</summary>
                {expert.map(([name, formula, value]) => (
                    <div className="v-line" key={name}>
                        <strong>{name}</strong>
                        <small>{formula}</small>
                        <span className="dx-end" />
                        {value ?? 'Not enough data'}
                    </div>
                ))}
            </details>
            {adding && (
                <Editor
                    title="Add allocation"
                    button="Add allocation"
                    close={() => add(false)}
                    save={async (f) => {
                        const category = f.get('category');
                        const phase = m.phases.find(
                            (ph) => String(ph.id) === f.get('phase'),
                        );
                        if (
                            phase &&
                            typeof category === 'string' &&
                            Object.hasOwn(phase.allocations, category.trim())
                        )
                            throw Error(
                                'This allocation already exists. Edit its value in the table.',
                            );
                        const result = await send(
                            '/projects/' + project.id + '/control/allocation',
                            Object.fromEntries(f),
                        );
                        if (typeof result === 'string') throw Error(result);
                        if (result) toast.success('Allocation added');
                        return result;
                    }}
                >
                    <div className="v11-fields">
                        <div className="v11-field">
                            Phase
                            <Combobox
                                name="phase"
                                label="Phase"
                                required
                                placeholder="Choose a phase"
                                options={m.phases.map((f) => ({
                                    value: f.id,
                                    label: f.name,
                                }))}
                            />
                        </div>
                        <label className="v11-field">
                            Category
                            <input name="category" required maxLength={60} />
                        </label>
                        <label className="v11-field">
                            Amount in {m.currency}
                            <input
                                name="amount"
                                type="number"
                                step="0.01"
                                min={0}
                                required
                            />
                        </label>
                    </div>
                </Editor>
            )}
        </>
    );
}
