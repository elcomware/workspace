import { List, ListTree, Plus, Target } from 'lucide-react';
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
import { OkrDetailPanel } from './OkrDetailPanel';
import { OkrModal } from './OkrModal';
import { StatusPill } from './StatusPill';
import {
    pluralize,
    type DirectionData,
    type DirectionObjective,
    type PlanInfo,
} from './types';

type Row = Omit<DirectionObjective, 'id'> & { id: string; rawId: number };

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
    const [editing, setEditing] = useState<DirectionObjective | null>(null);
    const [modalOpen, setModalOpen] = useState(false);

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
            label: 'Objective',
            value: (r) => r.title,
            render: (r) => (
                <button
                    type="button"
                    className="dt-link"
                    onClick={() => onSelectId(r.rawId)}
                >
                    <strong>{r.title}</strong>
                    <span className="dir-cell-sub">
                        <PersonAvatar
                            id={r.ownerId}
                            name={r.ownerName}
                            size={18}
                        />
                        {r.perspectiveName} · {r.unitName} ·{' '}
                        {pluralize(r.keyResults.length, 'key result')}
                    </span>
                </button>
            ),
        },
        {
            key: 'level',
            label: 'Level',
            filter: true,
            hidden: true,
            value: (r) => r.level,
        },
        {
            key: 'ownerName',
            label: 'Owner',
            filter: true,
            hidden: true,
            value: (r) => r.ownerName,
        },
        {
            key: 'progress',
            label: 'Progress',
            align: 'right',
            value: (r) => r.progress,
            render: (r) => (
                <div className="dir-inline-meter">
                    <SegmentMeter value={r.progress} />
                    <span className="dir-num">{Math.round(r.progress)}%</span>
                </div>
            ),
        },
        {
            key: 'status',
            label: 'Status',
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
                                {Math.round(obj.progress)}%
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
        <div className="dir-mobile-cards" aria-label="Objectives">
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
                        {o.perspectiveName} · {o.unitName} ·{' '}
                        {pluralize(o.keyResults.length, 'key result')}
                    </small>
                    <SegmentMeter value={o.progress} />
                    <div className="dir-mobile-card-meta">
                        <span className="dir-num">
                            {Math.round(o.progress)}% complete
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
        <div className="dir-stack">
            <div className="dir-toolbar">
                <div className="dir-row-actions">
                    <Segmented
                        label="Objectives view"
                        value={view}
                        onChange={onChangeView}
                        items={[
                            { id: 'list', label: 'Table', icon: List },
                            {
                                id: 'tree',
                                label: 'Alignment tree',
                                icon: ListTree,
                            },
                        ]}
                    />
                    <HelpTip label="Objectives and key results">
                        An objective states what we want to achieve. Its key
                        results are the measurable outcomes that show whether we
                        are getting there. Select any row to check in.
                    </HelpTip>
                </div>
                {data.canManage && plan && (
                    <Button variant="primary" onClick={openNew}>
                        <Plus size={15} /> New objective
                    </Button>
                )}
            </div>

            <SplitPane
                id="direction-okrs"
                defaultSize={58}
                min={36}
                max={70}
                stackBelow={760}
                startLabel="Objectives"
                endLabel="Key results"
                start={
                    view === 'list' ? (
                        <>
                            <div className="dir-desktop-table">
                                <DataTable<Row>
                                    id="direction-okrs-table-v2"
                                    title="Objectives"
                                    rows={rows}
                                    columns={columns}
                                    empty="No objectives yet. Create the first one to start tracking."
                                    actions={(r) => [
                                        {
                                            label: 'Open check-ins',
                                            icon: actionIcons.open,
                                            run: () => onSelectId(r.rawId),
                                        },
                                        ...(data.canManage
                                            ? [
                                                  {
                                                      label: 'Edit objective',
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
                            title="Alignment tree"
                            description="How company goals flow down to business units and teams."
                        >
                            <Tree label="Alignment tree" className="dir-tree">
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
                                Select an objective to view its key results and
                                check-ins.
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
