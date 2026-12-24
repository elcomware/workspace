import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { Grid2x2, List, UsersRound } from 'lucide-react';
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
import {
    StakeholderDetailPanel,
    StakeholderMark,
    engagementLabel,
} from './StakeholderDetailPanel';
import '@Modules/Strategy/resources/css/strategy-stakeholders.css';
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
    const { t } = useT();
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

    const visible =
        view === 'map' && cell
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
            label: t('Stakeholder group'),
            value: (r) => r.name,
            render: (r) => (
                <button
                    type="button"
                    className="dt-link dir-stakeholder-name"
                    aria-pressed={selected?.id === r.rawId}
                    onClick={() => onSelectId(r.rawId)}
                >
                    <StakeholderMark profile={r} small />
                    <span className="dir-stakeholder-copy">
                        <strong>{r.name}</strong>
                        <span className="dir-cell-sub">
                            {t('Engagement approach')}:{' '}
                            {engagementLabel(
                                r.engagementStrategy ||
                                    QUADRANT(r.power, r.interestLevel),
                                t,
                            )}
                        </span>
                    </span>
                </button>
            ),
        },
        {
            key: 'lastReading',
            label: t('Latest reading'),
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
                    <span className="dir-muted">{t('No reading')}</span>
                ),
        },
        {
            key: 'power',
            label: t('Power and interest'),
            align: 'right',
            hidden: true,
            value: (r) => r.power * 10 + r.interestLevel,
            render: (r) => (
                <span className="dir-num">
                    {t('Power :power, interest :interest', {
                        power: r.power,
                        interest: r.interestLevel,
                    })}
                </span>
            ),
        },
        {
            key: 'status',
            label: t('Status'),
            sortable: false,
            value: (r) => r.lastReading?.status ?? t('No reading'),
            render: (r) =>
                r.lastReading ? (
                    <span
                        data-reading-status={r.lastReading.status.toLowerCase()}
                    >
                        <StatusPill
                            status={r.lastReading.status.toLowerCase()}
                        />
                    </span>
                ) : (
                    <span className="dir-badge">
                        <i className="dir-dot" aria-hidden="true" />
                        {t('No reading')}
                    </span>
                ),
        },
    ];

    const mobileCards = (
        <div className="dir-mobile-cards" aria-label={t('Stakeholders')}>
            {visible.map((s) => (
                <button
                    key={s.id}
                    type="button"
                    className={
                        'dir-mobile-card' +
                        (selected?.id === s.id ? ' is-active' : '')
                    }
                    onClick={() => onSelectId(s.id)}
                    aria-pressed={selected?.id === s.id}
                >
                    <div className="dir-mobile-card-top">
                        <span className="dir-stakeholder-mobile-name">
                            <StakeholderMark profile={s} small />
                            <strong>{s.name}</strong>
                        </span>
                        {s.lastReading ? (
                            <span
                                data-reading-status={s.lastReading.status.toLowerCase()}
                            >
                                <StatusPill
                                    status={s.lastReading.status.toLowerCase()}
                                />
                            </span>
                        ) : (
                            <span className="dir-muted">{t('No reading')}</span>
                        )}
                    </div>
                    <small className="dir-muted">
                        {engagementLabel(
                            s.engagementStrategy ||
                                QUADRANT(s.power, s.interestLevel),
                            t,
                        )}
                        {' · '}
                        {t('Power :power, interest :interest', {
                            power: s.power,
                            interest: s.interestLevel,
                        })}
                    </small>
                    {s.lastReading && (
                        <div className="dir-mobile-card-meta">
                            <span className="dir-num">
                                {t('Latest reading')}:{' '}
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
                title={t('Power compared with interest')}
                description={t(
                    'Use the grid to focus on stakeholders with the highest influence and interest.',
                )}
                actions={
                    cell ? (
                        <Button size="sm" onClick={() => setCell('')}>
                            {t('Clear filters')}
                        </Button>
                    ) : undefined
                }
            >
                <HeatMap
                    x={t('Interest')}
                    y={t('Power')}
                    counts={counts}
                    selected={cell}
                    onSelect={setCell}
                />
                <div className="dir-quadrants">
                    <span>
                        <b>{t('High power, high interest:')}</b>{' '}
                        {engagementLabel('Manage closely', t)}
                    </span>
                    <span>
                        <b>{t('High power, low interest:')}</b>{' '}
                        {engagementLabel('Keep satisfied', t)}
                    </span>
                    <span>
                        <b>{t('Low power, high interest:')}</b>{' '}
                        {engagementLabel('Keep informed', t)}
                    </span>
                    <span>
                        <b>{t('Low power, low interest:')}</b>{' '}
                        {engagementLabel('Monitor', t)}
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
                            aria-pressed={selected?.id === s.id}
                        >
                            <StakeholderMark profile={s} small />
                            <div className="dir-feed-main">
                                <strong>{s.name}</strong>
                                <small>
                                    {s.lastReading
                                        ? t('Latest reading: :value (:date)', {
                                              value: fmtNum(
                                                  formatter,
                                                  s.lastReading.value,
                                                  s.lastReading.symbol,
                                              ),
                                              date: fmtDate(
                                                  formatter,
                                                  s.lastReading.date,
                                              ),
                                          })
                                        : t('No readings recorded')}
                                </small>
                            </div>
                            <span className="dir-badge">
                                {t('Power :power, interest :interest', {
                                    power: s.power,
                                    interest: s.interestLevel,
                                })}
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
                        title={t('Stakeholders')}
                        heading={
                            <h2 className="dir-stakeholder-table-heading">
                                <span className="v-icon-tile is-sm tone-success">
                                    <UsersRound size={18} aria-hidden="true" />
                                </span>
                                {t('Stakeholders')}
                            </h2>
                        }
                        rows={rows}
                        columns={columns}
                        empty={t('No stakeholders registered yet.')}
                        actions={(r) => [
                            {
                                label: t('Open commitments'),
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
        <div className="dir-stack dir-stakeholders">
            <div className="dir-toolbar">
                <div className="dir-row-actions">
                    <Segmented
                        label={t('Stakeholder view')}
                        value={view}
                        onChange={onChangeView}
                        items={[
                            { id: 'list', label: t('Register'), icon: List },
                            {
                                id: 'map',
                                label: t('Power and interest'),
                                icon: Grid2x2,
                            },
                        ]}
                    />
                    <HelpTip label={t('Stakeholders')}>
                        {t(
                            'Groups affected by or influencing our strategy. Each row shows the latest reading against our commitments to them.',
                        )}
                    </HelpTip>
                </div>
            </div>

            <SplitPane
                id="direction-stakeholders-split"
                defaultSize={56}
                min={36}
                max={70}
                stackBelow={760}
                startLabel={t('Stakeholders')}
                endLabel={t('Commitments')}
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
                                {t(
                                    'Select a stakeholder group to inspect commitments and readings.',
                                )}
                            </p>
                        </Panel>
                    )
                }
            />
        </div>
    );
}
