import {
    Cog,
    GraduationCap,
    Handshake,
    Landmark,
    List,
    ListTree,
    Plus,
    Target,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import { Button } from '@/components/design-system/Button';
import { Tree, TreeRow } from '@/components/design-system/CollapsibleTree';
import {
    DataTable,
    type DataColumn,
} from '@/components/design-system/DataTable';
import { HelpTip } from '@/components/design-system/HelpTip';
import { Panel } from '@/components/design-system/Panel';
import { PersonAvatar } from '@/components/design-system/PersonAvatar';
import { SplitPane } from '@/components/design-system/SplitPane';
import { actionIcons } from '@/components/design-system/actionIcons';
import { Segmented, SegmentMeter } from '@/components/design-system/charts';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import '@Modules/Strategy/resources/css/strategy-objectives.css';
import { OkrDetailPanel } from './OkrDetailPanel';
import { OkrModal } from './OkrModal';
import { StatusPill } from './StatusPill';
import {
    perspectiveLabel,
    type DirectionData,
    type DirectionObjective,
    type PlanInfo,
} from './types';

type Row = Omit<DirectionObjective, 'id'> & { id: string; rawId: number };

function objectiveIcon(code: string) {
    if (code === 'learning') return { Icon: GraduationCap, tone: 'tone-info' };
    if (code === 'process') return { Icon: Cog, tone: 'tone-warning' };
    if (code === 'customer') return { Icon: Handshake, tone: 'tone-info' };
    if (code === 'financial') return { Icon: Landmark, tone: 'tone-success' };
    return { Icon: Target, tone: '' };
}

function progressTone(status: string) {
    if (status === 'on_track' || status === 'achieved') return 'var(--success)';
    if (status === 'at_risk') return 'var(--warning)';
    if (status === 'off_track') return 'var(--danger)';
    return 'var(--ws)';
}

export function OkrsSection({
    data,
    plan,
    base,
    view,
    onChangeView,
    selectedId,
    onSelectId,
}: {
    data: DirectionData;
    plan: PlanInfo | null;
    base: string;
    view: string;
    onChangeView: (view: string) => void;
    selectedId: number | null;
    onSelectId: (id: number | null) => void;
}) {
    const { t, tc } = useT();
    const formatter = useFormat();
    const [editing, setEditing] = useState<DirectionObjective | null>(null);
    const [modalOpen, setModalOpen] = useState(false);
    const [toolbarHost, mountToolbar] = useState<HTMLDivElement | null>(null);

    const [expanded, setExpanded] = useState<Record<number, boolean>>(() => {
        const init: Record<number, boolean> = {};
        for (const o of data.objectives) init[o.id] = true;
        return init;
    });

    const selected =
        data.objectives.find((o) => o.id === selectedId) ??
        data.objectives[0] ??
        null;

    const openNew = () => {
        setEditing(null);
        setModalOpen(true);
    };

    const openEdit = (obj: DirectionObjective) => {
        setEditing(obj);
        setModalOpen(true);
    };

    const rows: Row[] = data.objectives.map((o) => ({
        ...o,
        id: String(o.id),
        rawId: o.id,
    }));

    const columns: DataColumn<Row>[] = [
        {
            key: 'title',
            label: t('Objective'),
            value: (r) => r.title,
            render: (r) => {
                const { Icon, tone } = objectiveIcon(r.perspectiveCode);
                return (
                    <button
                        type="button"
                        className="dt-link okr-row-trigger"
                        aria-current={selected?.id === r.rawId}
                        onClick={() => onSelectId(r.rawId)}
                    >
                        <span className={'v-icon-tile is-sm ' + tone}>
                            <Icon size={17} aria-hidden />
                        </span>
                        <strong>{r.title}</strong>
                    </button>
                );
            },
        },
        {
            key: 'perspectiveUnit',
            label: t('Perspective / unit'),
            value: (r) =>
                perspectiveLabel(r.perspectiveCode, r.perspectiveName, t) +
                ' / ' +
                r.unitName,
            render: (r) => (
                <div className="okr-perspective-unit">
                    <span>
                        {perspectiveLabel(
                            r.perspectiveCode,
                            r.perspectiveName,
                            t,
                        )}
                    </span>
                    <small>{r.unitName}</small>
                </div>
            ),
        },
        {
            key: 'keyResults',
            label: t('Key results'),
            value: (r) => r.keyResults.length,
            align: 'right',
            render: (r) => formatter.number(r.keyResults.length),
        },
        {
            key: 'level',
            label: t('Level'),
            filter: true,
            hidden: true,
            value: (r) => r.level,
            facetLabel: (value) =>
                value === 'company'
                    ? t('Company')
                    : value === 'unit'
                      ? t('Unit')
                      : value === 'team'
                        ? t('Team')
                        : value,
            render: (r) =>
                r.level === 'company'
                    ? t('Company')
                    : r.level === 'unit'
                      ? t('Unit')
                      : r.level === 'team'
                        ? t('Team')
                        : r.level,
        },
        {
            key: 'ownerName',
            label: t('Owner'),
            filter: true,
            hidden: true,
            value: (r) => r.ownerName,
        },
        {
            key: 'progress',
            label: t('Progress'),
            align: 'right',
            value: (r) => r.progress,
            render: (r) => (
                <div className="dir-inline-meter">
                    <SegmentMeter
                        value={r.progress}
                        color={progressTone(r.status)}
                        continuous
                    />
                    <span className="dir-num">
                        {formatter.percent(r.progress / 100)}
                    </span>
                </div>
            ),
        },
        {
            key: 'status',
            label: t('Status'),
            filter: true,
            value: (r) => r.status,
            render: (r) => <StatusPill status={r.status} />,
        },
    ];

    const byParent = useMemo(() => {
        const m = new Map<number | null, DirectionObjective[]>();
        for (const o of data.objectives) {
            const p =
                o.parentId && data.objectives.some((x) => x.id === o.parentId)
                    ? o.parentId
                    : null;
            const list = m.get(p) ?? [];
            list.push(o);
            m.set(p, list);
        }
        return m;
    }, [data.objectives]);

    const renderTree = (parent: number | null, depth: number) =>
        (byParent.get(parent) ?? []).map((obj) => {
            const kids = byParent.get(obj.id) ?? [];
            const isOpen = !!expanded[obj.id];
            return (
                <div key={obj.id}>
                    <TreeRow
                        id={`okr-${obj.id}`}
                        parentId={parent !== null ? `okr-${parent}` : undefined}
                        depth={depth}
                        name={obj.title}
                        label={<span title={obj.title}>{obj.title}</span>}
                        icon={<Target size={15} />}
                        trailing={
                            <span className="dir-count">
                                {formatter.percent(obj.progress / 100)}
                            </span>
                        }
                        selected={selected?.id === obj.id}
                        open={kids.length > 0 ? isOpen : undefined}
                        onToggle={
                            kids.length > 0
                                ? (next) =>
                                      setExpanded((prev) => ({
                                          ...prev,
                                          [obj.id]: next,
                                      }))
                                : undefined
                        }
                        onSelect={() => onSelectId(obj.id)}
                    />
                    {isOpen && kids.length > 0 && renderTree(obj.id, depth + 1)}
                </div>
            );
        });

    const mobileCards = (
        <div className="dir-mobile-cards" aria-label={t('Objectives')}>
            {data.objectives.map((o) => (
                <button
                    key={o.id}
                    type="button"
                    className={
                        'dir-mobile-card' +
                        (selected?.id === o.id ? ' is-active' : '')
                    }
                    onClick={() => onSelectId(o.id)}
                >
                    <div className="dir-mobile-card-top">
                        <strong>{o.title}</strong>
                        <StatusPill status={o.status} />
                    </div>
                    <small className="dir-muted">
                        {perspectiveLabel(
                            o.perspectiveCode,
                            o.perspectiveName,
                            t,
                        )}{' '}
                        · {o.unitName} ·{' '}
                        {tc(
                            ':formatted key result|:formatted key results',
                            o.keyResults.length,
                            {
                                formatted: formatter.number(
                                    o.keyResults.length,
                                ),
                            },
                        )}
                    </small>
                    <SegmentMeter
                        value={o.progress}
                        color={progressTone(o.status)}
                        continuous
                    />
                    <div className="dir-mobile-card-meta">
                        <span className="dir-num">
                            {t(':progress complete', {
                                progress: formatter.percent(o.progress / 100),
                            })}
                        </span>
                        <PersonAvatar
                            id={o.ownerId}
                            name={o.ownerName}
                            size={20}
                        />
                    </div>
                </button>
            ))}
        </div>
    );

    return (
        <div className="dir-stack okr-workbench" data-workspace="direction">
            <div className="dir-toolbar okr-toolbar">
                <div className="dir-row-actions">
                    <Segmented
                        label={t('Objectives view')}
                        value={view}
                        onChange={onChangeView}
                        items={[
                            { id: 'list', label: t('Table'), icon: List },
                            {
                                id: 'tree',
                                label: t('Alignment tree'),
                                icon: ListTree,
                            },
                        ]}
                    />
                    <HelpTip label={t('Objectives and key results')}>
                        {t(
                            'An objective states what we want to achieve. Its key results are the measurable outcomes that show whether we are getting there. Select any row to check in.',
                        )}
                    </HelpTip>
                </div>
                {view === 'list' && (
                    <div
                        className="ew-table okr-table-tools"
                        ref={mountToolbar}
                    />
                )}
                {data.canManage && plan && (
                    <Button variant="primary" onClick={openNew}>
                        <Plus size={15} /> {t('New objective')}
                    </Button>
                )}
            </div>

            <SplitPane
                id="direction-okrs"
                defaultSize={56}
                min={36}
                max={70}
                stackBelow={760}
                startLabel={t('Objectives')}
                endLabel={t('Key results')}
                start={
                    view === 'list' ? (
                        <>
                            <div className="dir-desktop-table okr-register">
                                <DataTable<Row>
                                    id="direction-okrs-table-v2"
                                    title={t('Objectives')}
                                    toolbarHost={toolbarHost}
                                    rows={rows}
                                    columns={columns}
                                    empty={t(
                                        'No objectives yet. Create the first one to start tracking.',
                                    )}
                                    actions={(r) => [
                                        {
                                            label: t('Open check-ins'),
                                            icon: actionIcons.open,
                                            run: () => onSelectId(r.rawId),
                                        },
                                        ...(data.canManage
                                            ? [
                                                  {
                                                      label: t(
                                                          'Edit objective',
                                                      ),
                                                      icon: actionIcons.edit,
                                                      run: () =>
                                                          openEdit({
                                                              ...r,
                                                              id: r.rawId,
                                                          }),
                                                  },
                                              ]
                                            : []),
                                    ]}
                                />
                            </div>
                            {mobileCards}
                        </>
                    ) : (
                        <Panel
                            title={t('Alignment tree')}
                            description={t(
                                'How company goals flow down to business units and teams.',
                            )}
                        >
                            <Tree
                                label={t('Alignment tree')}
                                className="dir-tree"
                            >
                                {renderTree(null, 0)}
                            </Tree>
                        </Panel>
                    )
                }
                end={
                    selected ? (
                        <OkrDetailPanel
                            objective={selected}
                            data={data}
                            base={base}
                            onEditObjective={openEdit}
                        />
                    ) : (
                        <Panel>
                            <p className="dir-muted">
                                {t(
                                    'Select an objective to view its key results and check-ins.',
                                )}
                            </p>
                        </Panel>
                    )
                }
            />

            <OkrModal
                open={modalOpen}
                editing={editing}
                data={data}
                plan={plan}
                base={base}
                onClose={() => setModalOpen(false)}
            />
        </div>
    );
}
