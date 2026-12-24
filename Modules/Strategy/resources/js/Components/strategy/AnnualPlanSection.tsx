import { useFormat } from '@/lib/format';
import { useState } from 'react';
import { Button } from '@/components/design-system/Button';
import { HelpTip } from '@/components/design-system/HelpTip';
import { Panel } from '@/components/design-system/Panel';
import { Segmented, SegmentMeter } from '@/components/design-system/charts';
import { StatusPill } from './StatusPill';
import {
    fmtNum,
    type DirectionData,
    type KpiItem,
    type PlanInfo,
} from './types';

export function AnnualPlanSection({
    data,
    plan,
}: {
    data: DirectionData;
    plan: PlanInfo | null;
}) {
    const formatter = useFormat();
    const years: number[] = plan
        ? Array.from(
              { length: plan.end - plan.start + 1 },
              (_, i) => plan.start + i,
          )
        : [data.activeYear ?? new Date().getFullYear()];

    const [year, setYear] = useState<string>(String(years[0]));
    const [unitFilter, setUnitFilter] = useState<string>('all');

    const sourceKpis: KpiItem[] = data.annualKpis ?? data.kpis;
    const unitNames: string[] = Array.from(
        new Set<string>(sourceKpis.map((k) => k.unitName).filter(Boolean)),
    ).sort((a, b) => a.localeCompare(b));

    const filtered: KpiItem[] = sourceKpis.filter(
        (k) =>
            String(k.year) === year &&
            (unitFilter === 'all' || k.unitName === unitFilter),
    );

    return (
        <div className="dir-stack">
            <Panel
                title={
                    <span className="dir-title-with-tip">
                        Annual targets by quarter
                        <HelpTip label="Annual plan">
                            Each year of the strategic plan breaks down into
                            quarterly targets compared with actual results. Use
                            the unit buttons to focus on one department.
                        </HelpTip>
                    </span>
                }
                description={`Actual results compared against planned quarterly targets for ${year}.`}
                actions={
                    <Segmented
                        label="Plan year"
                        value={year}
                        onChange={setYear}
                        items={years.map((y) => ({
                            id: String(y),
                            label: String(y),
                        }))}
                    />
                }
            >
                <div
                    className="dir-chips"
                    role="group"
                    aria-label="Filter by business unit"
                >
                    <Button
                        size="sm"
                        aria-pressed={unitFilter === 'all'}
                        onClick={() => setUnitFilter('all')}
                    >
                        All units
                    </Button>
                    {unitNames.map((name) => (
                        <Button
                            key={name}
                            size="sm"
                            aria-pressed={unitFilter === name}
                            onClick={() => setUnitFilter(name)}
                        >
                            {name}
                        </Button>
                    ))}
                </div>

                {filtered.length === 0 ? (
                    <p className="dir-muted">
                        No targets configured for {year}
                        {unitFilter !== 'all' ? ` in ${unitFilter}` : ''}.
                    </p>
                ) : (
                    <>
                        <div className="dir-annual-wrap dir-desktop-table">
                            <table className="dir-annual-table">
                                <thead>
                                    <tr>
                                        <th>Indicator and objective</th>
                                        <th>Unit</th>
                                        <th className="is-right">Q1</th>
                                        <th className="is-right">Q2</th>
                                        <th className="is-right">Q3</th>
                                        <th className="is-right">Q4</th>
                                        <th>Full year</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {filtered.map((kpi) => {
                                        const qt = kpi.quarterlyTargets ?? {};
                                        const qa = kpi.quarterlyActuals ?? {};
                                        const att = Math.max(
                                            0,
                                            Math.min(
                                                100,
                                                Math.round(kpi.attainment ?? 0),
                                            ),
                                        );
                                        return (
                                            <tr key={kpi.id}>
                                                <td>
                                                    <strong>{kpi.name}</strong>
                                                    <small>
                                                        {kpi.objectiveTitle}
                                                    </small>
                                                </td>
                                                <td>{kpi.unitName}</td>
                                                {(
                                                    [
                                                        'Q1',
                                                        'Q2',
                                                        'Q3',
                                                        'Q4',
                                                    ] as const
                                                ).map((q) => {
                                                    const actual = qa[q];
                                                    const target = qt[q];
                                                    return (
                                                        <td
                                                            key={q}
                                                            className="dir-num"
                                                        >
                                                            <strong>
                                                                {fmtNum(
                                                                    formatter,
                                                                    actual,
                                                                    '',
                                                                )}
                                                            </strong>
                                                            <small>
                                                                /{' '}
                                                                {target !==
                                                                    undefined &&
                                                                target !== null
                                                                    ? fmtNum(
                                                                          formatter,
                                                                          target,
                                                                          '',
                                                                      )
                                                                    : '—'}
                                                            </small>
                                                        </td>
                                                    );
                                                })}
                                                <td>
                                                    <div className="dir-annual-meter">
                                                        <span className="dir-num">
                                                            {fmtNum(
                                                                formatter,
                                                                kpi.actual,
                                                                kpi.unit,
                                                            )}{' '}
                                                            of{' '}
                                                            {fmtNum(
                                                                formatter,
                                                                kpi.target,
                                                                kpi.unit,
                                                            )}
                                                        </span>
                                                        <SegmentMeter
                                                            value={att}
                                                            color={
                                                                kpi.status ===
                                                                'off_track'
                                                                    ? 'var(--danger)'
                                                                    : kpi.status ===
                                                                        'at_risk'
                                                                      ? 'var(--accent)'
                                                                      : 'var(--success)'
                                                            }
                                                        />
                                                    </div>
                                                </td>
                                                <td>
                                                    <StatusPill
                                                        status={kpi.status}
                                                    />
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>

                        <div
                            className="dir-mobile-cards"
                            aria-label="Annual plan targets"
                        >
                            {filtered.map((kpi) => {
                                const att = Math.max(
                                    0,
                                    Math.min(
                                        100,
                                        Math.round(kpi.attainment ?? 0),
                                    ),
                                );
                                return (
                                    <div
                                        key={kpi.id}
                                        className="dir-mobile-card"
                                    >
                                        <div className="dir-mobile-card-top">
                                            <strong>{kpi.name}</strong>
                                            <StatusPill status={kpi.status} />
                                        </div>
                                        <small className="dir-muted">
                                            {kpi.objectiveTitle} ·{' '}
                                            {kpi.unitName}
                                        </small>
                                        <div className="dir-mobile-card-meta">
                                            <span className="dir-num">
                                                <b>
                                                    {fmtNum(
                                                        formatter,
                                                        kpi.actual,
                                                        kpi.unit,
                                                    )}
                                                </b>{' '}
                                                of{' '}
                                                {fmtNum(
                                                    formatter,
                                                    kpi.target,
                                                    kpi.unit,
                                                )}
                                            </span>
                                            <span className="dir-num">
                                                {att}%
                                            </span>
                                        </div>
                                        <SegmentMeter
                                            value={att}
                                            color={
                                                kpi.status === 'off_track'
                                                    ? 'var(--danger)'
                                                    : kpi.status === 'at_risk'
                                                      ? 'var(--accent)'
                                                      : 'var(--success)'
                                            }
                                        />
                                    </div>
                                );
                            })}
                        </div>
                    </>
                )}
            </Panel>
        </div>
    );
}
