import '@Modules/Strategy/resources/css/strategy-kpis.css';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { router } from '@inertiajs/react';
import { ChartLine, List, ListTree, Upload, X } from 'lucide-react';
import { useMemo, useState, type FormEvent } from 'react';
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
import { Segmented } from '@/components/design-system/charts';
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
    const { t } = useT();
    const cadence = (value: string) =>
        t(value.charAt(0).toUpperCase() + value.slice(1));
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
            label: t('Indicator'),
            value: (r) => r.name,
            render: (r) => (
                <button
                    type="button"
                    className="dt-link dir-kpi-select"
                    aria-pressed={selected?.id === r.rawId}
                    onClick={() => onSelectId(r.rawId)}
                >
                    <span className="dir-kpi-name">
                        <span
                            className="v-icon-tile is-sm"
                            data-workspace={
                                r.status === 'off_track'
                                    ? 'sales'
                                    : r.status === 'at_risk'
                                      ? 'operations'
                                      : 'delivery'
                            }
                        >
                            <ChartLine size={15} aria-hidden="true" />
                        </span>
                        <strong>{r.name}</strong>
                    </span>
                    <span className="dir-cell-sub">
                        <PersonAvatar
                            id={r.ownerId ?? undefined}
                            name={r.ownerName}
                            size={18}
                        />
                        {r.objectiveTitle} · {cadence(r.cadence)}
                    </span>
                </button>
            ),
        },
        {
            key: 'unitName',
            label: t('Unit'),
            filter: true,
            hidden: true,
            value: (r) => r.unitName,
        },
        {
            key: 'actual',
            label: t('Actual / Target'),
            align: 'right',
            value: (r) => r.actual,
            render: (r) => (
                <div className="dir-reading-cell">
                    <strong className="dir-num">
                        {fmtNum(formatter, r.actual, r.unit)}
                    </strong>
                    <small className="dir-cell-sub dir-num">
                        {t('Target')} {fmtNum(formatter, r.target, r.unit)}
                    </small>
                </div>
            ),
        },
        {
            key: 'target',
            label: t('Target'),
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
            label: t('Status'),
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
        <div className="dir-mobile-cards" aria-label={t('Indicators')}>
            {data.kpis.map((k) => (
                <button
                    key={k.id}
                    type="button"
                    className={
                        'dir-mobile-card' +
                        (selected?.id === k.id ? ' is-active' : '')
                    }
                    aria-pressed={selected?.id === k.id}
                    onClick={() => onSelectId(k.id)}
                >
                    <div className="dir-mobile-card-top">
                        <strong>{k.name}</strong>
                        <StatusPill status={k.status} />
                    </div>
                    <small className="dir-muted">
                        {k.objectiveTitle} · {cadence(k.cadence)}
                    </small>
                    <div className="dir-mobile-card-meta">
                        <span className="dir-num">
                            <b>{fmtNum(formatter, k.actual, k.unit)}</b>{' '}
                            {t('of')} {fmtNum(formatter, k.target, k.unit)}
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
        <div className="dir-stack dir-kpi-workbench">
            <div className="dir-toolbar">
                <div className="dir-row-actions">
                    <Segmented
                        label={t('Indicator view')}
                        value={view}
                        onChange={onChangeView}
                        items={[
                            { id: 'list', label: t('Library'), icon: List },
                            {
                                id: 'tree',
                                label: t('Driver tree'),
                                icon: ListTree,
                            },
                        ]}
                    />
                    <HelpTip label={t('Key performance indicators')}>
                        {t(
                            'Select an indicator to view its trend and record a reading.',
                        )}
                    </HelpTip>
                </div>
                {data.canManage && (
                    <Button onClick={() => setCsvOpen(true)}>
                        <Upload size={14} /> {t('Import CSV')}
                    </Button>
                )}
            </div>

            <SplitPane
                id="direction-kpis"
                defaultSize={50}
                min={36}
                max={70}
                stackBelow={760}
                startLabel={t('Indicator library')}
                endLabel={t('Indicator detail')}
                start={
                    view === 'list' ? (
                        <>
                            <div className="dir-desktop-table">
                                <DataTable<KpiRow>
                                    id="direction-kpis-table-v2"
                                    title={t('Indicator library')}
                                    pageSize={10}
                                    rows={rows}
                                    columns={columns}
                                    empty={t(
                                        'No indicators configured for this plan.',
                                    )}
                                    actions={(r) => [
                                        {
                                            label: t('Inspect trend'),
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
                            title={t('Indicator driver tree')}
                            description={t(
                                'How operational indicators roll up into headline outcomes.',
                            )}
                        >
                            <Tree
                                label={t('Indicator driver tree')}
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
                            key={selected.id}
                            kpi={selected}
                            data={data}
                            base={base}
                        />
                    ) : (
                        <Panel>
                            <p className="dir-muted">
                                {t(
                                    'Select an indicator to inspect its formula, thresholds and trend.',
                                )}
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
                        aria-label={t('Close')}
                        onClick={() => setCsvOpen(false)}
                    />
                    <div
                        className="dir-dialog"
                        role="dialog"
                        aria-modal="true"
                        aria-label={t('Import indicator readings from CSV')}
                    >
                        <header className="dir-dialog-head">
                            <h2>{t('Import indicator readings')}</h2>
                            <Button
                                variant="icon"
                                size="sm"
                                aria-label={t('Close')}
                                onClick={() => setCsvOpen(false)}
                            >
                                <X size={15} />
                            </Button>
                        </header>
                        <form className="dir-form" onSubmit={submitCsv}>
                            <p className="dir-muted">
                                {t('CSV columns')}:{' '}
                                <code>indicator,date,value,note</code>.{' '}
                                {t('Match by ID or exact name. Dates use')}{' '}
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
                                    {t('Cancel')}
                                </Button>
                                <Button type="submit" variant="primary">
                                    {t('Import readings')}
                                </Button>
                            </footer>
                        </form>
                    </div>
                </div>
            )}
        </div>
    );
}
