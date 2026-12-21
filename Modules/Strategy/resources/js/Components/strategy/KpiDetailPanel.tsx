import { useFormat } from '@/lib/format';
import { router } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { Button } from '@/components/v11/Button';
import { DateField } from '@/components/v11/DateField';
import { HelpTip } from '@/components/v11/HelpTip';
import { Panel } from '@/components/v11/Panel';
import { PersonChip } from '@/components/v11/PersonChip';
import { Chart } from '@/components/v11/charts';
import { StatusPill } from './StatusPill';
import { fmtDate, fmtNum, type DirectionData, type KpiItem } from './types';

function directionLabel(dir: string): string {
    if (dir === 'decrease') return 'Lower is better';
    if (dir === 'maintain') return 'Stay on target';
    return 'Higher is better';
}

export function KpiDetailPanel({
    kpi,
    data,
    base,
}: {
    kpi: KpiItem;
    data: DirectionData;
    base: string;
}) {
    const formatter = useFormat();
    const [date, setDate] = useState(data.today);
    const [value, setValue] = useState('');
    const [note, setNote] = useState('');

    const series = kpi.measurements.slice(-12);
    const categories = series.map((m) => m.date.slice(0, 7));
    const values = series.map((m) => m.value);
    const targets = series.map(() => kpi.target);

    const canRecord = data.canManage || kpi.ownerId === data.me;

    const submit = (e: FormEvent) => {
        e.preventDefault();
        router.post(
            `${base}/kpis/${kpi.id}/readings`,
            { date, value: Number(value), note },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setValue('');
                    setNote('');
                },
            },
        );
    };

    return (
        <Panel
            className="dir-side"
            aria-label="Indicator details"
            title={kpi.name}
            description={`Measured ${kpi.cadence} · ${directionLabel(kpi.direction)} · Linked to ${kpi.objectiveTitle}`}
            actions={<StatusPill status={kpi.status} />}
        >
            <div className="dir-row-actions">
                <PersonChip
                    id={kpi.ownerId ?? undefined}
                    name={kpi.ownerName}
                    full
                    size={22}
                />
                <span className="dir-badge">{kpi.unitName}</span>
            </div>

            <div className="dir-threshold-strip">
                <div className="dir-well dir-stat-mini">
                    <small>Actual</small>
                    <strong className="dir-num">
                        {fmtNum(formatter, kpi.actual, kpi.unit)}
                    </strong>
                </div>
                <div className="dir-well dir-stat-mini">
                    <small>Target</small>
                    <strong className="dir-num">
                        {fmtNum(formatter, kpi.target, kpi.unit)}
                    </strong>
                </div>
                <div className="dir-well dir-stat-mini">
                    <small>On track</small>
                    <strong className="dir-num is-ok">
                        {fmtNum(formatter, kpi.thresholdGreen, kpi.unit)}
                    </strong>
                </div>
                <div className="dir-well dir-stat-mini">
                    <small>At risk</small>
                    <strong className="dir-num is-warn">
                        {fmtNum(formatter, kpi.thresholdAmber, kpi.unit)}
                    </strong>
                </div>
                <div className="dir-well dir-stat-mini">
                    <small>Off track</small>
                    <strong className="dir-num is-bad">
                        {fmtNum(formatter, kpi.thresholdRed, kpi.unit)}
                    </strong>
                </div>
            </div>

            {kpi.definition && <p className="dir-muted">{kpi.definition}</p>}
            {kpi.formula && (
                <div className="dir-well dir-formula">
                    <span className="dir-eyebrow">
                        How it is calculated
                        <HelpTip label="Indicator formula">
                            Keep calculations consistent so month-to-month
                            readings stay comparable.
                        </HelpTip>
                    </span>
                    <code>{kpi.formula}</code>
                </div>
            )}

            {series.length > 0 ? (
                <Chart
                    kind="area"
                    label={`${kpi.name} trend compared with target`}
                    categories={categories}
                    ticks={categories}
                    series={[
                        { name: 'Actual', values, tone: 1 },
                        { name: 'Target', values: targets, tone: 3 },
                    ]}
                    unit={kpi.unit}
                    height={190}
                />
            ) : (
                <p className="dir-muted">
                    Record a reading below to draw the trend chart.
                </p>
            )}

            {canRecord && (
                <form className="dir-well dir-form" onSubmit={submit}>
                    <span className="dir-eyebrow">Record new reading</span>
                    <div className="dir-form-row">
                        <label className="dir-field">
                            Period end
                            <DateField
                                value={date}
                                onChange={setDate}
                                required
                            />
                        </label>
                        <label className="dir-field">
                            Value ({kpi.unit})
                            <input
                                className="dir-input"
                                type="number"
                                step="any"
                                required
                                value={value}
                                onChange={(e) => setValue(e.target.value)}
                            />
                        </label>
                    </div>
                    <input
                        className="dir-input"
                        required
                        placeholder="Source or verification note…"
                        value={note}
                        onChange={(e) => setNote(e.target.value)}
                    />
                    <Button type="submit" variant="primary" size="sm">
                        Save reading
                    </Button>
                </form>
            )}

            {series.length > 0 && (
                <div className="dir-spark-wrap">
                    <span className="dir-eyebrow">Latest readings</span>
                    {series
                        .slice(-4)
                        .reverse()
                        .map((m) => (
                            <div key={m.id} className="dir-spark-meta">
                                <span className="dir-num">
                                    <b>
                                        {fmtNum(formatter, m.value, kpi.unit)}
                                    </b>
                                </span>
                                <span>
                                    {fmtDate(formatter, m.date)} · {m.by}
                                </span>
                            </div>
                        ))}
                </div>
            )}
        </Panel>
    );
}
