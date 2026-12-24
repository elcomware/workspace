import { useFormat } from '@/lib/format';
import { Grid2x2, List } from 'lucide-react';
import { useMemo, useState } from 'react';
import { Button } from '@/components/design-system/Button';
import {
    DataTable,
    type DataColumn,
} from '@/components/design-system/DataTable';
import { HeatMap } from '@/components/design-system/HeatMap';
import { HelpTip } from '@/components/design-system/HelpTip';
import { Panel } from '@/components/design-system/Panel';
import { SplitPane } from '@/components/design-system/SplitPane';
import { actionIcons } from '@/components/design-system/actionIcons';
import { Segmented } from '@/components/design-system/charts';
import { StakeholderDetailPanel } from './StakeholderDetailPanel';
import { StatusPill } from './StatusPill';
import {
    fmtDate,
    fmtNum,
    type DirectionData,
    type StakeholderProfile,
} from './types';

type ProfileRow = Omit<StakeholderProfile, 'id'> & {
    id: string;
    rawId: number;
};

const QUADRANT = (power: number, interest: number): string => {
    if (power >= 4 && interest >= 4) return 'Manage closely';
    if (power >= 4) return 'Keep satisfied';
    if (interest >= 4) return 'Keep informed';
    return 'Monitor';
};

export function StakeholdersSection({
    data,
    base,
    view,
    onChangeView,
    selectedId,
    onSelectId,
}: {
    data: DirectionData;
    base: string;
    view: string;
    onChangeView: (view: string) => void;
    selectedId: number | null;
    onSelectId: (id: number | null) => void;
}) {
    const formatter = useFormat();
    const [cell, setCell] = useState('');

    const selected =
        data.stakeholderProfiles.find((s) => s.id === selectedId) ??
        data.stakeholderProfiles[0] ??
        null;

    const counts = useMemo(() => {
        const c: Record<string, number> = {};
        for (const s of data.stakeholderProfiles) {
            const key = `${s.power}-${s.interestLevel}`;
            c[key] = (c[key] ?? 0) + 1;
        }
        return c;
    }, [data.stakeholderProfiles]);

    const visible = cell
        ? data.stakeholderProfiles.filter(
              (s) => `${s.power}-${s.interestLevel}` === cell,
          )
        : data.stakeholderProfiles;

    const rows: ProfileRow[] = visible.map((s) => ({
        ...s,
        id: String(s.id),
        rawId: s.id,
    }));

    const columns: DataColumn<ProfileRow>[] = [
        {
            key: 'name',
            label: 'Stakeholder group',
            value: (r) => r.name,
            render: (r) => (
                <button
                    type="button"
                    className="dt-link"
                    onClick={() => onSelectId(r.rawId)}
                >
                    <strong>{r.name}</strong>
                    <span className="dir-cell-sub">
                        {r.engagementStrategy ||
                            QUADRANT(r.power, r.interestLevel)}
                    </span>
                </button>
            ),
        },
        {
            key: 'lastReading',
            label: 'Latest reading',
            sortable: false,
            value: (r) => r.lastReading?.date ?? '',
            render: (r) =>
                r.lastReading ? (
                    <div className="dir-reading-cell">
                        <strong className="dir-num">
                            {fmtNum(
                                formatter,
                                r.lastReading.value,
                                r.lastReading.symbol,
                            )}
                        </strong>
                        <small className="dir-cell-sub">
                            {fmtDate(formatter, r.lastReading.date)}
                        </small>
                    </div>
                ) : (
                    <span className="dir-muted">No reading</span>
                ),
        },
        {
            key: 'power',
            label: 'Power and interest',
            align: 'right',
            hidden: true,
            value: (r) => r.power * 10 + r.interestLevel,
            render: (r) => (
                <span className="dir-num">
                    Power {r.power}, interest {r.interestLevel}
                </span>
            ),
        },
        {
            key: 'status',
            label: 'Status',
            sortable: false,
            value: (r) => r.lastReading?.status ?? 'No reading',
            render: (r) =>
                r.lastReading ? (
                    <StatusPill status={r.lastReading.status.toLowerCase()} />
                ) : (
                    <span className="dir-muted">No reading</span>
                ),
        },
    ];

    const mobileCards = (
        <div className="dir-mobile-cards" aria-label="Stakeholders">
            {visible.map((s) => (
                <button
                    key={s.id}
                    type="button"
                    className={
                        'dir-mobile-card' +
                        (selected?.id === s.id ? ' is-active' : '')
                    }
                    onClick={() => onSelectId(s.id)}
                >
                    <div className="dir-mobile-card-top">
                        <strong>{s.name}</strong>
                        {s.lastReading ? (
                            <StatusPill
                                status={s.lastReading.status.toLowerCase()}
                            />
                        ) : (
                            <span className="dir-muted">No reading</span>
                        )}
                    </div>
                    <small className="dir-muted">
                        {s.engagementStrategy ||
                            QUADRANT(s.power, s.interestLevel)}{' '}
                        · Power {s.power}, interest {s.interestLevel}
                    </small>
                    {s.lastReading && (
                        <div className="dir-mobile-card-meta">
                            <span className="dir-num">
                                Latest:{' '}
                                <b>
                                    {fmtNum(
                                        formatter,
                                        s.lastReading.value,
                                        s.lastReading.symbol,
                                    )}
                                </b>
                            </span>
                            <span>
                                {fmtDate(formatter, s.lastReading.date)}
                            </span>
                        </div>
                    )}
                </button>
            ))}
        </div>
    );

    const leftPane =
        view === 'map' ? (
            <Panel
                title="Power compared with interest"
                description="Use the grid to focus on stakeholders with the highest influence and interest."
                actions={
                    cell ? (
                        <Button size="sm" onClick={() => setCell('')}>
                            Clear filter
                        </Button>
                    ) : undefined
                }
            >
                <HeatMap
                    x="Interest"
                    y="Power"
                    counts={counts}
                    selected={cell}
                    onSelect={setCell}
                />
                <div className="dir-quadrants">
                    <span>
                        <b>High power, high interest:</b> Manage closely
                    </span>
                    <span>
                        <b>High power, low interest:</b> Keep satisfied
                    </span>
                    <span>
                        <b>Low power, high interest:</b> Keep informed
                    </span>
                    <span>
                        <b>Low power, low interest:</b> Monitor
                    </span>
                </div>
                <div className="dir-feed">
                    {visible.map((s) => (
                        <button
                            key={s.id}
                            type="button"
                            className={
                                'dir-feed-row' +
                                (selected?.id === s.id ? ' is-active' : '')
                            }
                            onClick={() => onSelectId(s.id)}
                        >
                            <div className="dir-feed-main">
                                <strong>{s.name}</strong>
                                <small>
                                    {s.lastReading
                                        ? `Latest: ${fmtNum(formatter, s.lastReading.value, s.lastReading.symbol)} (${fmtDate(formatter, s.lastReading.date)})`
                                        : 'No readings recorded'}
                                </small>
                            </div>
                            <span className="dir-badge">
                                Power {s.power}, interest {s.interestLevel}
                            </span>
                        </button>
                    ))}
                </div>
            </Panel>
        ) : (
            <>
                <div className="dir-desktop-table">
                    <DataTable<ProfileRow>
                        id="direction-stakeholders-table-v2"
                        title="Stakeholders"
                        rows={rows}
                        columns={columns}
                        empty="No stakeholders registered yet."
                        actions={(r) => [
                            {
                                label: 'Open commitments',
                                icon: actionIcons.open,
                                run: () => onSelectId(r.rawId),
                            },
                        ]}
                    />
                </div>
                {mobileCards}
            </>
        );

    return (
        <div className="dir-stack">
            <div className="dir-toolbar">
                <div className="dir-row-actions">
                    <Segmented
                        label="Stakeholder view"
                        value={view}
                        onChange={onChangeView}
                        items={[
                            { id: 'list', label: 'Register', icon: List },
                            {
                                id: 'map',
                                label: 'Power and interest',
                                icon: Grid2x2,
                            },
                        ]}
                    />
                    <HelpTip label="Stakeholders">
                        Groups affected by or influencing our strategy. Each row
                        shows the latest verified reading against our
                        commitments to them.
                    </HelpTip>
                </div>
            </div>

            <SplitPane
                id="direction-stakeholders-split"
                defaultSize={58}
                min={36}
                max={70}
                stackBelow={760}
                startLabel="Stakeholders"
                endLabel="Commitments"
                start={leftPane}
                end={
                    selected ? (
                        <StakeholderDetailPanel
                            profile={selected}
                            data={data}
                            base={base}
                        />
                    ) : (
                        <Panel>
                            <p className="dir-muted">
                                Select a stakeholder group to inspect
                                commitments and readings.
                            </p>
                        </Panel>
                    )
                }
            />
        </div>
    );
}
