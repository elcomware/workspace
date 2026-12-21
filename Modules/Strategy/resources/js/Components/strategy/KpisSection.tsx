import { useFormat } from '@/lib/format';
import { router } from '@inertiajs/react';
import { ChartLine, List, ListTree, Upload, X } from 'lucide-react';
import { useMemo, useState, type FormEvent } from 'react';
import { Button } from '@/components/v11/Button';
import { Tree, TreeRow } from '@/components/v11/CollapsibleTree';
import { DataTable, type DataColumn } from '@/components/v11/DataTable';
import { HelpTip } from '@/components/v11/HelpTip';
import { Panel } from '@/components/v11/Panel';
import { PersonAvatar } from '@/components/v11/PersonAvatar';
import { SplitPane } from '@/components/v11/SplitPane';
import { actionIcons } from '@/components/v11/actionIcons';
import { Segmented } from '@/components/v11/charts';
import { KpiDetailPanel } from './KpiDetailPanel';
import { StatusPill } from './StatusPill';
import { fmtNum, type DirectionData, type KpiItem } from './types';

type KpiRow = Omit<KpiItem, 'id'> & { id: string; rawId: number };

export function KpisSection({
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
    const [csvOpen, setCsvOpen] = useState(false);
    const [csvText, setCsvText] = useState(
        'indicator,date,value,note\nPartner retention rate,2026-12-20,91,Year-end confirmed',
    );
    const [expanded, setExpanded] = useState<Record<number, boolean>>(() => {
        const init: Record<number, boolean> = {};
        for (const k of data.kpis) init[k.id] = true;
        return init;
    });

    const selected =
        data.kpis.find((k) => k.id === selectedId) ?? data.kpis[0] ?? null;

    const rows: KpiRow[] = data.kpis.map((k) => ({
        ...k,
        id: String(k.id),
        rawId: k.id,
    }));

    const columns: DataColumn<KpiRow>[] = [
        {
            key: 'name',
            label: 'Indicator',
            value: (r) => r.name,
            render: (r) => (
                <button
                    type="button"
                    className="dt-link"
                    onClick={() => onSelectId(r.rawId)}
                >
                    <strong>{r.name}</strong>
                    <span className="dir-cell-sub">
                        <PersonAvatar
                            id={r.ownerId ?? undefined}
                            name={r.ownerName}
                            size={18}
                        />
                        {r.objectiveTitle} · {r.cadence}
                    </span>
                </button>
            ),
        },
        {
            key: 'unitName',
            label: 'Unit',
            filter: true,
            hidden: true,
            value: (r) => r.unitName,
        },
        {
            key: 'actual',
            label: 'Actual / Target',
            align: 'right',
            value: (r) => r.actual ?? -1,
            render: (r) => (
                <div className="dir-reading-cell">
                    <strong className="dir-num">
                        {fmtNum(formatter, r.actual, r.unit)}
                    </strong>
                    <small className="dir-cell-sub dir-num">
                        Target {fmtNum(formatter, r.target, r.unit)}
                    </small>
                </div>
            ),
        },
        {
            key: 'target',
            label: 'Target',
            align: 'right',
            hidden: true,
            value: (r) => r.target,
            render: (r) => (
                <span className="dir-num">
                    {fmtNum(formatter, r.target, r.unit)}
                </span>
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
        const map = new Map<number | null, KpiItem[]>();
        for (const k of data.kpis) {
            const p =
                k.parentIndicatorId &&
                data.kpis.some((x) => x.id === k.parentIndicatorId)
                    ? k.parentIndicatorId
                    : null;
            const list = map.get(p) ?? [];
            list.push(k);
            map.set(p, list);
        }
        return map;
    }, [data.kpis]);

    const renderBranch = (parent: number | null, depth: number) =>
        (byParent.get(parent) ?? []).map((kpi) => {
            const kids = byParent.get(kpi.id) ?? [];
            const isOpen = !!expanded[kpi.id];
            return (
                <div key={kpi.id}>
                    <TreeRow
                        id={`kpi-${kpi.id}`}
                        parentId={parent !== null ? `kpi-${parent}` : undefined}
                        depth={depth}
                        name={kpi.name}
                        label={<span title={kpi.name}>{kpi.name}</span>}
                        icon={<ChartLine size={15} />}
                        trailing={
                            <span className="dir-count">
                                {fmtNum(formatter, kpi.actual, kpi.unit)}
                            </span>
                        }
                        selected={selected?.id === kpi.id}
                        open={kids.length > 0 ? isOpen : undefined}
                        onToggle={
                            kids.length > 0
                                ? (next) =>
                                      setExpanded((prev) => ({
                                          ...prev,
                                          [kpi.id]: next,
                                      }))
                                : undefined
                        }
                        onSelect={() => onSelectId(kpi.id)}
                    />
                    {isOpen &&
                        kids.length > 0 &&
                        renderBranch(kpi.id, depth + 1)}
                </div>
            );
        });

    const submitCsv = (e: FormEvent) => {
        e.preventDefault();
        router.post(
            `${base}/kpis/import`,
            { csv: csvText },
            { preserveScroll: true, onSuccess: () => setCsvOpen(false) },
        );
    };

    const mobileCards = (
        <div className="dir-mobile-cards" aria-label="Indicators">
            {data.kpis.map((k) => (
                <button
                    key={k.id}
                    type="button"
                    className={
                        'dir-mobile-card' +
                        (selected?.id === k.id ? ' is-active' : '')
                    }
                    onClick={() => onSelectId(k.id)}
                >
                    <div className="dir-mobile-card-top">
                        <strong>{k.name}</strong>
                        <StatusPill status={k.status} />
                    </div>
                    <small className="dir-muted">
                        {k.objectiveTitle} · {k.cadence}
                    </small>
                    <div className="dir-mobile-card-meta">
                        <span className="dir-num">
                            <b>{fmtNum(formatter, k.actual, k.unit)}</b> of{' '}
                            {fmtNum(formatter, k.target, k.unit)}
                        </span>
                        <PersonAvatar
                            id={k.ownerId ?? undefined}
                            name={k.ownerName}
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
                        label="Indicator view"
                        value={view}
                        onChange={onChangeView}
                        items={[
                            { id: 'list', label: 'Library', icon: List },
                            {
                                id: 'tree',
                                label: 'Driver tree',
                                icon: ListTree,
                            },
                        ]}
                    />
                    <HelpTip label="Key performance indicators">
                        Indicators track ongoing health (such as retention,
                        margin, or response time). Select any indicator to view
                        its trend and record a new reading.
                    </HelpTip>
                </div>
                {data.canManage && (
                    <Button onClick={() => setCsvOpen(true)}>
                        <Upload size={14} /> Import CSV
                    </Button>
                )}
            </div>

            <SplitPane
                id="direction-kpis"
                defaultSize={58}
                min={36}
                max={70}
                stackBelow={760}
                startLabel="Indicator library"
                endLabel="Indicator detail"
                start={
                    view === 'list' ? (
                        <>
                            <div className="dir-desktop-table">
                                <DataTable<KpiRow>
                                    id="direction-kpis-table-v2"
                                    title="Indicators"
                                    rows={rows}
                                    columns={columns}
                                    empty="No indicators configured for this plan."
                                    actions={(r) => [
                                        {
                                            label: 'Inspect trend',
                                            icon: actionIcons.chart,
                                            run: () => onSelectId(r.rawId),
                                        },
                                    ]}
                                />
                            </div>
                            {mobileCards}
                        </>
                    ) : (
                        <Panel
                            title="Indicator driver tree"
                            description="How operational indicators roll up into headline outcomes."
                        >
                            <Tree
                                label="Indicator driver tree"
                                className="dir-tree"
                            >
                                {renderBranch(null, 0)}
                            </Tree>
                        </Panel>
                    )
                }
                end={
                    selected ? (
                        <KpiDetailPanel
                            kpi={selected}
                            data={data}
                            base={base}
                        />
                    ) : (
                        <Panel>
                            <p className="dir-muted">
                                Select an indicator to inspect its formula,
                                thresholds and trend.
                            </p>
                        </Panel>
                    )
                }
            />

            {csvOpen && (
                <div className="dir-modal-wrap">
                    <button
                        type="button"
                        className="dir-backdrop"
                        aria-label="Close"
                        onClick={() => setCsvOpen(false)}
                    />
                    <div
                        className="dir-dialog"
                        role="dialog"
                        aria-modal="true"
                        aria-label="Import indicator readings from CSV"
                    >
                        <header className="dir-dialog-head">
                            <h2>Import indicator readings</h2>
                            <Button
                                variant="icon"
                                size="sm"
                                aria-label="Close"
                                onClick={() => setCsvOpen(false)}
                            >
                                <X size={15} />
                            </Button>
                        </header>
                        <form className="dir-form" onSubmit={submitCsv}>
                            <p className="dir-muted">
                                Columns: <code>indicator,date,value,note</code>.
                                Match by indicator ID or exact name; dates use{' '}
                                <code>YYYY-MM-DD</code>.
                            </p>
                            <textarea
                                className="dir-textarea dir-mono"
                                rows={7}
                                required
                                value={csvText}
                                onChange={(e) => setCsvText(e.target.value)}
                            />
                            <footer className="dir-dialog-foot">
                                <Button onClick={() => setCsvOpen(false)}>
                                    Cancel
                                </Button>
                                <Button type="submit" variant="primary">
                                    Import readings
                                </Button>
                            </footer>
                        </form>
                    </div>
                </div>
            )}
        </div>
    );
}
