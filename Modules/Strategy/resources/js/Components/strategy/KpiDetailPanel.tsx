import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { router } from '@inertiajs/react';
import { ChartLine, ClipboardList, Settings2 } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { Button } from '@/components/design-system/Button';
import { DateField } from '@/components/design-system/DateField';
import { HelpTip } from '@/components/design-system/HelpTip';
import { Panel } from '@/components/design-system/Panel';
import { PersonChip } from '@/components/design-system/PersonChip';
import { Chart } from '@/components/design-system/charts';
import { StatusPill } from './StatusPill';
import { IndicatorSourceForm } from './IndicatorSourceForm';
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
    const { t } = useT();
    const [date, setDate] = useState(data.today);
    const [value, setValue] = useState('');
    const [note, setNote] = useState('');
    const [configure, setConfigure] = useState(false);

    const series = kpi.measurements.slice(-12);
    const categories = series.map((m) => fmtDate(formatter, m.date));
    const ticks = series.map((m, index) =>
        index % 2 === 0 || index === series.length - 1
            ? formatter.monthYear(m.date)
            : '',
    );
    const values = series.map((m) => m.value);
    const targets = series.map(() => kpi.target);

    const canRecord = data.canManage || kpi.ownerId === data.me;
    const sourceWindows = kpi.sourceWindows;
    const canConfigure =
        data.canManage && Object.keys(kpi.allowedSources).length > 0;
    const ratioYear = sourceWindows.some(
        (window) =>
            window.reducer === 'ratio' &&
            window.start.slice(0, 4) === date.slice(0, 4),
    );
    const automated =
        ratioYear ||
        sourceWindows.some(
            (window) =>
                window.source !== 'manual' &&
                window.start <= date &&
                date <= window.end,
        );
    const manualAvailable = Boolean(date) && date <= data.today && !automated;
    const changeDate = (next: string) => {
        setDate(next);
        setValue('');
        setNote('');
    };
    const sourceLabel = (source: string) =>
        source === 'key_result'
            ? t('Key result source')
            : source === 'contribution'
              ? t('Contribution source')
              : t('Manual reading');

    const submit = (e: FormEvent) => {
        e.preventDefault();
        if (!canRecord || !manualAvailable) return;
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
            className="dir-side dir-kpi-inspector"
            aria-label={t('Indicator details')}
            title={
                <span className="dir-kpi-name">
                    <ChartLine size={19} aria-hidden="true" />
                    {kpi.name}
                </span>
            }
            description={t('Measured :cadence · :direction · :objective', {
                cadence: t(
                    kpi.cadence.charAt(0).toUpperCase() + kpi.cadence.slice(1),
                ),
                direction: t(directionLabel(kpi.direction)),
                objective: kpi.objectiveTitle,
            })}
            actions={<StatusPill status={kpi.status} />}
        >
            <div className="dir-row-actions dir-kpi-owner">
                <PersonChip
                    id={kpi.ownerId ?? undefined}
                    name={kpi.ownerName}
                    full
                    size={22}
                />
                <span className="dir-badge">{kpi.unitName}</span>
            </div>

            <div className="dir-kpi-summary">
                <div className="dir-kpi-metrics">
                    <div className="dir-well dir-stat-mini">
                        <small>{t('Actual')}</small>
                        <strong className="dir-num">
                            {fmtNum(formatter, kpi.actual, kpi.unit)}
                        </strong>
                    </div>
                    <div className="dir-well dir-stat-mini">
                        <small>{t('Target')}</small>
                        <strong className="dir-num">
                            {fmtNum(formatter, kpi.target, kpi.unit)}
                        </strong>
                    </div>
                </div>
                <div className="dir-kpi-thresholds">
                    <div className="dir-well dir-stat-mini">
                        <small>{t('On track')}</small>
                        <strong className="dir-num is-ok">
                            {fmtNum(formatter, kpi.thresholdGreen, kpi.unit)}
                        </strong>
                    </div>
                    <div className="dir-well dir-stat-mini">
                        <small>{t('At risk')}</small>
                        <strong className="dir-num is-warn">
                            {fmtNum(formatter, kpi.thresholdAmber, kpi.unit)}
                        </strong>
                    </div>
                    <div className="dir-well dir-stat-mini">
                        <small>{t('Off track')}</small>
                        <strong className="dir-num is-bad">
                            {fmtNum(formatter, kpi.thresholdRed, kpi.unit)}
                        </strong>
                    </div>
                </div>
            </div>

            {kpi.definition && <p className="dir-muted">{kpi.definition}</p>}
            {kpi.formula && (
                <div className="dir-well dir-formula">
                    <span className="dir-eyebrow">
                        {t('How it is calculated')}
                        <HelpTip label={t('Indicator formula')}>
                            {t(
                                'Keep calculations consistent so readings stay comparable.',
                            )}
                        </HelpTip>
                    </span>
                    <code>{kpi.formula}</code>
                </div>
            )}

            <div className="dir-kpi-section">
                <h3 className="dir-kpi-section-heading v-card-heading">
                    <ChartLine size={16} aria-hidden="true" />
                    {t('Inspect trend')}
                </h3>
                {series.length > 0 ? (
                    <Chart
                        kind="area"
                        label={t(
                            ':indicator recorded readings compared with target',
                            { indicator: kpi.name },
                        )}
                        categories={categories}
                        ticks={ticks}
                        fitLabels
                        series={[
                            { name: t('Actual'), values, tone: 1 },
                            { name: t('Target'), values: targets, tone: 3 },
                        ]}
                        unit={kpi.unit}
                        height={145}
                    />
                ) : (
                    <p className="dir-muted">
                        {t('No recorded readings yet.')}
                    </p>
                )}
            </div>

            {(canConfigure || sourceWindows.length > 0) && (
                <div className="dir-kpi-section">
                    <h3 className="dir-kpi-section-heading v-card-heading">
                        <Settings2 size={16} aria-hidden="true" />
                        {t('Reporting windows')}
                        <HelpTip label={t('Reporting windows')}>
                            {t(
                                'Closed windows with missing evidence leave the result unreported. Open windows are provisional.',
                            )}
                        </HelpTip>
                    </h3>
                    {canConfigure && (
                        <div className="dir-stack-sm">
                            {!configure && (
                                <Button
                                    size="sm"
                                    onClick={() => setConfigure(true)}
                                >
                                    {t('Configure reporting source')}
                                </Button>
                            )}
                            {configure && (
                                <IndicatorSourceForm
                                    key={kpi.id}
                                    kpi={kpi}
                                    base={base}
                                    onClose={() => setConfigure(false)}
                                />
                            )}
                        </div>
                    )}
                    {sourceWindows.length > 0 && (
                        <div className="dir-spark-wrap">
                            {sourceWindows
                                .slice(-6)
                                .reverse()
                                .map((window) => (
                                    <div
                                        key={window.id}
                                        className="dir-well dir-stack"
                                    >
                                        <div className="dir-spark-meta">
                                            <b>{sourceLabel(window.source)}</b>
                                            <span className="dir-num">
                                                {window.end > data.today
                                                    ? t('Open window')
                                                    : fmtNum(
                                                          formatter,
                                                          window.actual,
                                                          kpi.unit,
                                                      )}
                                            </span>
                                        </div>
                                        <small>
                                            {fmtDate(formatter, window.start)} –{' '}
                                            {fmtDate(formatter, window.end)}
                                        </small>
                                        <small>
                                            {t(
                                                window.source === 'contribution'
                                                    ? ':received / :expected validated'
                                                    : ':received / :expected recorded',
                                                {
                                                    received: window.received,
                                                    expected: window.expected,
                                                },
                                            )}
                                            {' · '}
                                            {t('Pending')}: {window.pending}
                                            {' · '}
                                            {t('Returned')}: {window.returned}
                                            {window.overdue && (
                                                <> · {t('Overdue')}</>
                                            )}
                                        </small>
                                    </div>
                                ))}
                        </div>
                    )}
                </div>
            )}

            {canRecord && (
                <form
                    aria-label={t('Manual readings')}
                    className="dir-kpi-section dir-form dir-kpi-reading-form"
                    onSubmit={submit}
                >
                    <h3 className="dir-kpi-section-heading v-card-heading">
                        <ClipboardList size={16} aria-hidden="true" />
                        {t(
                            manualAvailable
                                ? 'Record new reading'
                                : 'Manual readings',
                        )}
                    </h3>
                    <div className="dir-form-row">
                        <label className="dir-field">
                            {t('Period end')}
                            <DateField
                                label={t('Period end')}
                                emptyLabel={t('Select date')}
                                value={date}
                                onChange={changeDate}
                                required
                            />
                        </label>
                        {manualAvailable && (
                            <label className="dir-field">
                                {t('Reading value')} ({kpi.unit})
                                <input
                                    className="dir-input"
                                    type="number"
                                    step="any"
                                    required
                                    value={value}
                                    onChange={(e) => setValue(e.target.value)}
                                />
                            </label>
                        )}
                    </div>
                    {manualAvailable ? (
                        <>
                            <input
                                aria-label={t('Source or verification note…')}
                                className="dir-input"
                                required
                                placeholder={t('Source or verification note…')}
                                value={note}
                                onChange={(e) => setNote(e.target.value)}
                            />
                            <Button type="submit" variant="primary" size="sm">
                                {t('Save reading')}
                            </Button>
                        </>
                    ) : (
                        <small role="status">
                            {t(
                                !date || date > data.today
                                    ? 'Choose a period end no later than today.'
                                    : ratioYear
                                      ? 'Ratio results need a separate indicator from scalar readings.'
                                      : 'This date uses a configured result source. Record evidence in that source instead.',
                            )}
                        </small>
                    )}
                </form>
            )}

            {series.length > 0 && (
                <div className="dir-kpi-section dir-kpi-history">
                    <h3 className="dir-kpi-section-heading v-card-heading">
                        <ClipboardList size={16} aria-hidden="true" />
                        {t('Latest readings')}
                    </h3>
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
                                    {fmtDate(formatter, m.date)} ·{' '}
                                    {m.by ?? sourceLabel(m.source)}
                                </span>
                            </div>
                        ))}
                </div>
            )}
        </Panel>
    );
}
