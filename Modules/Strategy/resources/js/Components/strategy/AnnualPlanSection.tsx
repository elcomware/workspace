import { useFormat, type Formatter } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { useState } from 'react';
import {
    CalendarRange,
    Clock3,
    Coins,
    Handshake,
    GraduationCap,
    Network,
    Target,
    UsersRound,
} from 'lucide-react';
import { Combobox } from '@/components/design-system/Controls';
import { HelpTip } from '@/components/design-system/HelpTip';
import { Panel } from '@/components/design-system/Panel';
import { SegmentMeter } from '@/components/design-system/charts';
import '@Modules/Strategy/resources/css/strategy-annual-plan.css';
import { StatusPill } from './StatusPill';
import {
    fmtNum,
    type DirectionData,
    type KpiItem,
    type PlanInfo,
} from './types';

const QUARTERS = ['Q1', 'Q2', 'Q3', 'Q4'] as const;
const PERSPECTIVE_MARKS = {
    financial: { Icon: Coins, workspace: 'finance' },
    customer: { Icon: Handshake, workspace: 'sales' },
    process: { Icon: Network, workspace: 'delivery' },
    learning: { Icon: GraduationCap, workspace: 'operations' },
};

function IndicatorMark({ code, unit }: { code?: string; unit: string }) {
    const measure = unit.toLowerCase();
    const mark = (measure === 'days' || measure === 'hours'
        ? {
              Icon: code === 'learning' ? GraduationCap : Clock3,
              workspace: 'operations',
          }
        : measure === 'teams'
          ? { Icon: UsersRound, workspace: 'publishing' }
          : PERSPECTIVE_MARKS[code as keyof typeof PERSPECTIVE_MARKS]) ?? {
        Icon: Target,
        workspace: 'direction',
    };
    return (
        <span className="v-icon-tile is-sm" data-workspace={mark.workspace}>
            <mark.Icon size={17} aria-hidden="true" />
        </span>
    );
}

function QuarterValue({
    kpi,
    quarter,
    formatter,
}: {
    kpi: KpiItem;
    quarter: (typeof QUARTERS)[number];
    formatter: Formatter;
}) {
    const unit = kpi.unit === '%' ? '%' : '';
    return (
        <div className="dir-annual-quarter-value">
            <strong>
                {fmtNum(formatter, kpi.quarterlyActuals?.[quarter], unit)}
            </strong>
            <small>
                / {fmtNum(formatter, kpi.quarterlyTargets?.[quarter], unit)}
            </small>
        </div>
    );
}

function FullYear({ kpi, formatter }: { kpi: KpiItem; formatter: Formatter }) {
    const { t } = useT();
    const attainment =
        kpi.attainment !== null && Number.isFinite(kpi.attainment)
            ? Math.max(0, Math.min(100, Math.round(kpi.attainment)))
            : null;
    const color =
        kpi.status === 'off_track'
            ? 'var(--danger)'
            : kpi.status === 'at_risk'
              ? 'var(--warning)'
              : 'var(--success)';
    return (
        <div className="dir-annual-meter">
            <span className="dir-num">
                <strong>{fmtNum(formatter, kpi.actual, kpi.unit)}</strong>{' '}
                {t('of')} {fmtNum(formatter, kpi.target, kpi.unit)}
            </span>
            {attainment === null ? (
                <small>{t('No data')}</small>
            ) : (
                <div
                    className="dir-annual-progress"
                    role="meter"
                    aria-label={t('Full year')}
                    aria-valuemin={0}
                    aria-valuemax={100}
                    aria-valuenow={attainment}
                >
                    <SegmentMeter continuous value={attainment} color={color} />
                </div>
            )}
        </div>
    );
}

export function AnnualPlanSection({
    data,
    plan,
}: {
    data: DirectionData;
    plan: PlanInfo | null;
}) {
    const formatter = useFormat();
    const { t } = useT();
    const years: number[] = plan
        ? Array.from(
              { length: plan.end - plan.start + 1 },
              (_, i) => plan.start + i,
          )
        : [data.activeYear ?? new Date().getFullYear()];
    const [year, setYear] = useState<string>(String(years[0]));
    const [unitFilter, setUnitFilter] = useState<string>('all');
    const sourceKpis: KpiItem[] = data.annualKpis ?? data.kpis;
    const unitNames = Array.from(
        new Set(sourceKpis.map((k) => k.unitName).filter(Boolean)),
    ).sort((a, b) => a.localeCompare(b));
    const filtered = sourceKpis.filter(
        (k) =>
            String(k.year) === year &&
            (unitFilter === 'all' || k.unitName === unitFilter),
    );
    const perspectiveByObjective = new Map(
        data.objectives.map((o) => [o.id, o.perspectiveCode]),
    );
    return (
        <div className="dir-stack">
            <Panel
                className="dir-annual-plan"
                data-workspace="direction"
                title={
                    <>
                        <span
                            className="v-icon-tile is-sm"
                            data-workspace="operations"
                            aria-hidden="true"
                        >
                            <CalendarRange size={21} />
                        </span>
                        {t('Annual targets by quarter')}
                        <HelpTip label={t('Annual plan')}>
                            {t(
                                'Actual results compared against planned quarterly targets for :year.',
                                { year },
                            )}
                        </HelpTip>
                    </>
                }
                actions={
                    <div
                        className="dir-annual-filters"
                        role="group"
                        aria-label={t('Filters')}
                    >
                        <span className="dir-annual-filter">
                            <span>{t('Year')}</span>
                            <Combobox
                                label={t('Plan year')}
                                value={year}
                                onChange={setYear}
                                options={years.map((y) => ({
                                    value: String(y),
                                    label: String(y),
                                }))}
                            />
                        </span>
                        <span className="dir-annual-filter">
                            <span>{t('Unit')}</span>
                            <Combobox
                                label={t('Filter by business unit')}
                                value={unitFilter}
                                onChange={setUnitFilter}
                                options={[
                                    { value: 'all', label: t('All units') },
                                    ...unitNames.map((name) => ({
                                        value: name,
                                        label: name,
                                    })),
                                ]}
                            />
                        </span>
                    </div>
                }
            >
                {filtered.length === 0 ? (
                    <p className="dir-muted">
                        {unitFilter === 'all'
                            ? t('No targets configured for :year.', { year })
                            : t('No targets configured for :year in :unit.', {
                                  year,
                                  unit: unitFilter,
                              })}
                    </p>
                ) : (
                    <>
                        <div className="dir-annual-wrap dir-desktop-table">
                            <table className="dir-annual-table">
                                <thead>
                                    <tr>
                                        <th scope="col">
                                            {t('Indicator and objective')}
                                        </th>
                                        <th scope="col">{t('Unit')}</th>
                                        {QUARTERS.map((q) => (
                                            <th
                                                key={q}
                                                scope="col"
                                                className="dir-annual-quarter is-right"
                                            >
                                                {q}
                                            </th>
                                        ))}
                                        <th scope="col">{t('Full year')}</th>
                                        <th scope="col">{t('Status')}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {filtered.map((kpi) => (
                                        <tr key={kpi.id}>
                                            <td>
                                                <div className="dir-annual-indicator">
                                                    <IndicatorMark
                                                        unit={kpi.unit}
                                                        code={perspectiveByObjective.get(
                                                            kpi.objectiveId,
                                                        )}
                                                    />
                                                    <span>
                                                        <strong>
                                                            {kpi.name}
                                                        </strong>
                                                        <small>
                                                            {kpi.objectiveTitle}
                                                        </small>
                                                    </span>
                                                </div>
                                            </td>
                                            <td>{kpi.unitName}</td>
                                            {QUARTERS.map((q) => (
                                                <td
                                                    key={q}
                                                    className="dir-num dir-annual-quarter"
                                                >
                                                    <QuarterValue
                                                        kpi={kpi}
                                                        quarter={q}
                                                        formatter={formatter}
                                                    />
                                                </td>
                                            ))}
                                            <td>
                                                <FullYear
                                                    kpi={kpi}
                                                    formatter={formatter}
                                                />
                                            </td>
                                            <td>
                                                <StatusPill
                                                    status={kpi.status}
                                                />
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                        <div
                            className="dir-mobile-cards"
                            aria-label={t('Annual plan targets')}
                        >
                            {filtered.map((kpi) => (
                                <div key={kpi.id} className="dir-mobile-card">
                                    <div className="dir-mobile-card-top">
                                        <div className="dir-annual-indicator">
                                            <IndicatorMark
                                                unit={kpi.unit}
                                                code={perspectiveByObjective.get(
                                                    kpi.objectiveId,
                                                )}
                                            />
                                            <strong>{kpi.name}</strong>
                                        </div>
                                        <StatusPill status={kpi.status} />
                                    </div>
                                    <small className="dir-muted">
                                        {kpi.objectiveTitle} · {kpi.unitName}
                                    </small>
                                    <div className="dir-annual-mobile-quarter-grid">
                                        {QUARTERS.map((q) => (
                                            <div key={q}>
                                                <span className="dir-eyebrow">
                                                    {q}
                                                </span>
                                                <QuarterValue
                                                    kpi={kpi}
                                                    quarter={q}
                                                    formatter={formatter}
                                                />
                                            </div>
                                        ))}
                                    </div>
                                    <FullYear kpi={kpi} formatter={formatter} />
                                </div>
                            ))}
                        </div>
                    </>
                )}
            </Panel>
        </div>
    );
}
