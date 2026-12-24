import { useFormat, type Formatter } from '@/lib/format';
import { router } from '@inertiajs/react';
import {
    FolderKanban,
    Grid2x2,
    List,
    Plus,
    SlidersHorizontal,
    X,
} from 'lucide-react';
import { useMemo, useState, type FormEvent } from 'react';
import { Button } from '@/components/design-system/Button';
import { Combobox, MemberPicker } from '@/components/design-system/Controls';
import {
    DataTable,
    type DataColumn,
} from '@/components/design-system/DataTable';
import { DateField } from '@/components/design-system/DateField';
import { Gantt } from '@/components/design-system/Gantt';
import { HeatMap } from '@/components/design-system/HeatMap';
import { HelpTip } from '@/components/design-system/HelpTip';
import { Panel } from '@/components/design-system/Panel';
import { PersonAvatar } from '@/components/design-system/PersonAvatar';
import { SplitPane } from '@/components/design-system/SplitPane';
import { actionIcons } from '@/components/design-system/actionIcons';
import { Segmented, SegmentMeter } from '@/components/design-system/charts';
import { InitiativeDetailPanel } from './InitiativeDetailPanel';
import { StatusPill } from './StatusPill';
import {
    fmtDate,
    fmtMoney,
    type DirectionData,
    type InitiativeItem,
    type PlanInfo,
} from './types';

type InitRow = Omit<InitiativeItem, 'id'> & { id: string; rawId: number };

const toDay = (iso: string | null): number => {
    if (!iso) return Math.floor(Date.now() / 86_400_000);
    return Math.floor(new Date(iso + 'T12:00:00Z').valueOf() / 86_400_000);
};
const fromDay = (formatter: Formatter, day: number): string =>
    formatter.monthYear(new Date(day * 86_400_000).toISOString().slice(0, 10));

export function InitiativesSection({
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
    const formatter = useFormat();
    const [selectedCell, setSelectedCell] = useState('');
    const [createOpen, setCreateOpen] = useState(false);

    const [title, setTitle] = useState('');
    const [desc, setDesc] = useState('');
    const [objectiveId, setObjectiveId] = useState(
        data.objectives[0] ? String(data.objectives[0].id) : '',
    );
    const [ownerId, setOwnerId] = useState(
        data.members[0] ? String(data.members[0].id) : String(data.me),
    );
    const [projectId, setProjectId] = useState('');
    const [budget, setBudget] = useState('0');
    const [startsOn, setStartsOn] = useState(data.today);
    const [endsOn, setEndsOn] = useState(`${plan?.end ?? 2027}-06-30`);

    const selected =
        data.initiatives.find((i) => i.id === selectedId) ??
        data.initiatives[0] ??
        null;

    const createInitiative = (e: FormEvent) => {
        e.preventDefault();
        router.post(
            `${base}/initiatives`,
            {
                plan_id: plan?.id ?? null,
                objective_id: Number(objectiveId),
                owner_id: Number(ownerId),
                project_id: projectId ? Number(projectId) : null,
                title,
                description: desc,
                status: 'active',
                health: 'on_track',
                budget: Number(budget),
                spent: 0,
                starts_on: startsOn || null,
                ends_on: endsOn || null,
                progress: 0,
                value_score: 4,
                effort_score: 3,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setCreateOpen(false);
                    setTitle('');
                    setDesc('');
                },
            },
        );
    };

    const rows: InitRow[] = data.initiatives.map((i) => ({
        ...i,
        id: String(i.id),
        rawId: i.id,
    }));

    const matrixCounts = useMemo(() => {
        const counts: Record<string, number> = {};
        for (const i of data.initiatives) {
            const key = `${i.valueScore}-${i.effortScore}`;
            counts[key] = (counts[key] ?? 0) + 1;
        }
        return counts;
    }, [data.initiatives]);

    const matrixItems = selectedCell
        ? data.initiatives.filter(
              (i) => `${i.valueScore}-${i.effortScore}` === selectedCell,
          )
        : data.initiatives;

    const columns: DataColumn<InitRow>[] = [
        {
            key: 'title',
            label: 'Initiative',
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
                        {r.objectiveTitle}
                    </span>
                </button>
            ),
        },
        {
            key: 'delivery',
            label: 'Project link',
            sortable: false,
            value: (r) => r.projectHealth?.code ?? '',
            render: (r) =>
                r.projectHealth ? (
                    <span className="dir-badge is-accent">
                        <FolderKanban size={11} />
                        {r.projectHealth.code} ·{' '}
                        {r.projectHealth.progressPercent}%
                    </span>
                ) : (
                    <span className="dir-muted">—</span>
                ),
        },
        {
            key: 'budget',
            label: 'Budget used',
            align: 'right',
            hidden: true,
            value: (r) => r.budget,
            render: (r) => (
                <div className="dir-reading-cell">
                    <strong className="dir-num">
                        {fmtMoney(formatter, r.spent, data.currency)}
                    </strong>
                    <small className="dir-cell-sub dir-num">
                        of {fmtMoney(formatter, r.budget, data.currency)}
                    </small>
                </div>
            ),
        },
        {
            key: 'health',
            label: 'Health',
            filter: true,
            value: (r) => r.health,
            render: (r) => <StatusPill status={r.health} />,
        },
    ];

    const ganttRows = data.initiatives.map((i) => ({
        id: String(i.id),
        title: i.title,
        start: toDay(i.startsOn),
        end: Math.max(toDay(i.startsOn) + 7, toDay(i.endsOn)),
        baseline: [
            toDay(i.baselineStart ?? i.startsOn),
            Math.max(
                toDay(i.baselineStart ?? i.startsOn) + 7,
                toDay(i.baselineEnd ?? i.endsOn),
            ),
        ],
        critical: i.health === 'at_risk' || i.health === 'off_track',
        done: i.progress >= 100 ? toDay(i.endsOn) : undefined,
        links: i.projectHealth
            ? `${i.projectHealth.code} · ${i.progress}%`
            : `${i.progress}%`,
    }));

    const mobileCards = (
        <div className="dir-mobile-cards" aria-label="Initiatives">
            {data.initiatives.map((i) => (
                <button
                    key={i.id}
                    type="button"
                    className={
                        'dir-mobile-card' +
                        (selected?.id === i.id ? ' is-active' : '')
                    }
                    onClick={() => onSelectId(i.id)}
                >
                    <div className="dir-mobile-card-top">
                        <strong>{i.title}</strong>
                        <StatusPill status={i.health} />
                    </div>
                    <small className="dir-muted">{i.objectiveTitle}</small>
                    <SegmentMeter value={i.progress} />
                    <div className="dir-mobile-card-meta">
                        <span>
                            {i.projectHealth
                                ? `${i.projectHealth.code} · ${i.progress}%`
                                : `${i.progress}% complete`}
                        </span>
                        <PersonAvatar
                            id={i.ownerId}
                            name={i.ownerName}
                            size={20}
                        />
                    </div>
                </button>
            ))}
        </div>
    );

    const leftPane =
        view === 'timeline' ? (
            <Panel
                title="Initiative schedule"
                description="Planned start and end dates across the active portfolio."
            >
                {ganttRows.length > 0 ? (
                    <Gantt
                        rows={ganttRows}
                        format={(day) => fromDay(formatter, day)}
                        zoom="month"
                        open={(id) => onSelectId(Number(id))}
                    />
                ) : (
                    <p className="dir-muted">
                        Add initiatives with dates to display the schedule.
                    </p>
                )}
            </Panel>
        ) : view === 'matrix' ? (
            <Panel
                title="Value compared with effort"
                description="Higher value with lower effort makes the best next investment."
                actions={
                    selectedCell ? (
                        <Button size="sm" onClick={() => setSelectedCell('')}>
                            Clear filter
                        </Button>
                    ) : undefined
                }
            >
                <HeatMap
                    x="Effort"
                    y="Value"
                    counts={matrixCounts}
                    selected={selectedCell}
                    onSelect={setSelectedCell}
                />
                <div className="dir-feed">
                    {matrixItems.map((i) => (
                        <button
                            key={i.id}
                            type="button"
                            className={
                                'dir-feed-row' +
                                (selected?.id === i.id ? ' is-active' : '')
                            }
                            onClick={() => onSelectId(i.id)}
                        >
                            <div className="dir-feed-main">
                                <strong>{i.title}</strong>
                                <small>
                                    Value {i.valueScore} of 5 · Effort{' '}
                                    {i.effortScore} of 5 ·{' '}
                                    {fmtDate(formatter, i.endsOn)}
                                </small>
                            </div>
                            <span className="dir-num dir-badge">
                                {i.progress}%
                            </span>
                        </button>
                    ))}
                </div>
            </Panel>
        ) : (
            <>
                <div className="dir-desktop-table">
                    <DataTable<InitRow>
                        id="direction-initiatives-table-v2"
                        title="Initiatives"
                        rows={rows}
                        columns={columns}
                        empty="No strategic initiatives yet."
                        actions={(r) => [
                            {
                                label: 'Inspect initiative',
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
                        label="Initiative view"
                        value={view}
                        onChange={onChangeView}
                        items={[
                            { id: 'list', label: 'Portfolio', icon: List },
                            {
                                id: 'timeline',
                                label: 'Timeline',
                                icon: SlidersHorizontal,
                            },
                            {
                                id: 'matrix',
                                label: 'Value vs effort',
                                icon: Grid2x2,
                            },
                        ]}
                    />
                    <HelpTip label="Strategic initiatives">
                        Initiatives are the concrete projects and programmes
                        that move our objectives forward. Link them to live
                        Delivery projects to track real progress automatically.
                    </HelpTip>
                </div>
                {data.canManage && (
                    <Button
                        variant="primary"
                        onClick={() => setCreateOpen(true)}
                    >
                        <Plus size={15} /> New initiative
                    </Button>
                )}
            </div>

            <SplitPane
                id="direction-initiatives-split"
                defaultSize={58}
                min={36}
                max={70}
                stackBelow={760}
                startLabel="Portfolio"
                endLabel="Initiative detail"
                start={leftPane}
                end={
                    selected ? (
                        <InitiativeDetailPanel
                            item={selected}
                            data={data}
                            plan={plan}
                            base={base}
                        />
                    ) : (
                        <Panel>
                            <p className="dir-muted">
                                Select an initiative to view its status, budget,
                                and linked project health.
                            </p>
                        </Panel>
                    )
                }
            />

            {createOpen && (
                <div className="dir-modal-wrap">
                    <button
                        type="button"
                        className="dir-backdrop"
                        aria-label="Close"
                        onClick={() => setCreateOpen(false)}
                    />
                    <div
                        className="dir-dialog"
                        role="dialog"
                        aria-modal="true"
                        aria-label="New initiative"
                    >
                        <header className="dir-dialog-head">
                            <h2>New initiative</h2>
                            <Button
                                variant="icon"
                                size="sm"
                                aria-label="Close"
                                onClick={() => setCreateOpen(false)}
                            >
                                <X size={15} />
                            </Button>
                        </header>
                        <form className="dir-form" onSubmit={createInitiative}>
                            <label className="dir-field">
                                Title
                                <input
                                    className="dir-input"
                                    required
                                    value={title}
                                    onChange={(e) => setTitle(e.target.value)}
                                />
                            </label>
                            <label className="dir-field">
                                Description
                                <textarea
                                    className="dir-textarea"
                                    rows={2}
                                    value={desc}
                                    onChange={(e) => setDesc(e.target.value)}
                                />
                            </label>
                            <div className="dir-form-row">
                                <div className="dir-field">
                                    <span>Objective</span>
                                    <Combobox
                                        label="Objective"
                                        value={objectiveId}
                                        options={data.objectives.map((o) => ({
                                            value: String(o.id),
                                            label: o.title,
                                        }))}
                                        onChange={setObjectiveId}
                                    />
                                </div>
                                <div className="dir-field">
                                    <span>Owner</span>
                                    <MemberPicker
                                        label="Owner"
                                        value={ownerId}
                                        members={data.members}
                                        onChange={setOwnerId}
                                    />
                                </div>
                            </div>
                            <div className="dir-field">
                                <span>Linked Delivery project</span>
                                <Combobox
                                    label="Delivery project"
                                    value={projectId}
                                    options={[
                                        {
                                            value: '',
                                            label: 'None (standalone)',
                                        },
                                        ...data.deliveryProjects.map((p) => ({
                                            value: String(p.id),
                                            label: `${p.code} — ${p.name}`,
                                        })),
                                    ]}
                                    onChange={setProjectId}
                                />
                            </div>
                            <div className="dir-form-row">
                                <label className="dir-field">
                                    Budget ({data.currency})
                                    <input
                                        className="dir-input"
                                        type="number"
                                        min={0}
                                        step="any"
                                        value={budget}
                                        onChange={(e) =>
                                            setBudget(e.target.value)
                                        }
                                    />
                                </label>
                                <label className="dir-field">
                                    Start date
                                    <DateField
                                        value={startsOn}
                                        onChange={setStartsOn}
                                    />
                                </label>
                                <label className="dir-field">
                                    End date
                                    <DateField
                                        value={endsOn}
                                        onChange={setEndsOn}
                                    />
                                </label>
                            </div>
                            <footer className="dir-dialog-foot">
                                <Button onClick={() => setCreateOpen(false)}>
                                    Cancel
                                </Button>
                                <Button type="submit" variant="primary">
                                    Create initiative
                                </Button>
                            </footer>
                        </form>
                    </div>
                </div>
            )}
        </div>
    );
}
