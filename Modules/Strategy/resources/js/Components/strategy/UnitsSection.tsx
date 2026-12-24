import { Button } from '@/components/design-system/Button';
import { Tree, TreeRow } from '@/components/design-system/CollapsibleTree';
import { HelpTip } from '@/components/design-system/HelpTip';
import { Panel } from '@/components/design-system/Panel';
import { PersonChip } from '@/components/design-system/PersonChip';
import { SplitPane } from '@/components/design-system/SplitPane';
import { SegmentMeter } from '@/components/design-system/charts';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { Link } from '@inertiajs/react';
import {
    ArrowRight,
    Building2,
    ChartLine,
    ExternalLink,
    Search,
    Target,
    UsersRound,
    X,
} from 'lucide-react';
import { useMemo, useRef, useState } from 'react';
import '@Modules/Strategy/resources/css/strategy-units.css';
import { StatusPill } from './StatusPill';
import { fmtNum, type DirectionData, type UnitTreeItem } from './types';

const normalize = (value: string) =>
    value
        .normalize('NFKD')
        .replace(/\p{Diacritic}/gu, '')
        .toLocaleLowerCase();

function progressTone(status: string) {
    switch (status.toLowerCase()) {
        case 'on_track':
        case 'achieved':
        case 'completed':
            return 'var(--success)';
        case 'at_risk':
            return 'var(--warning)';
        case 'off_track':
            return 'var(--danger)';
        default:
            return 'var(--ws)';
    }
}

export function UnitsSection({
    data,
    orgSlug,
    selectedId,
    onSelectId,
    onOpenObjective,
    onOpenKpi,
}: {
    data: DirectionData;
    orgSlug: string;
    selectedId: number | null;
    onSelectId: (id: number | null) => void;
    onOpenObjective: (id: number) => void;
    onOpenKpi: (id: number) => void;
}) {
    const formatter = useFormat();
    const { t } = useT();
    const [expanded, setExpanded] = useState<Record<number, boolean>>({});
    const [search, setSearch] = useState('');
    const [searchExpanded, setSearchExpanded] = useState<
        Record<number, boolean>
    >({});
    const searchInput = useRef<HTMLInputElement>(null);

    const { byParent, byId } = useMemo(() => {
        const byParent = new Map<number | null, UnitTreeItem[]>();
        const byId = new Map<number, UnitTreeItem>();
        for (const u of data.unitTree) {
            const list = byParent.get(u.parentId) ?? [];
            list.push(u);
            byParent.set(u.parentId, list);
            byId.set(u.id, u);
        }
        return { byParent, byId };
    }, [data.unitTree]);

    // Retain the path to a matching unit so search never flattens the tree.
    const query = normalize(search.trim());
    const visibleIds = useMemo(() => {
        if (!query) return null;
        const ids = new Set<number>();
        for (const unit of data.unitTree) {
            if (
                !normalize(unit.name).includes(query) &&
                !normalize(unit.code).includes(query)
            )
                continue;
            let node: UnitTreeItem | undefined = unit;
            while (node && !ids.has(node.id)) {
                ids.add(node.id);
                node =
                    node.parentId === null
                        ? undefined
                        : byId.get(node.parentId);
            }
        }
        return ids;
    }, [byId, data.unitTree, query]);

    const selected =
        data.unitTree.find((u) => u.id === selectedId) ??
        data.unitTree[0] ??
        null;
    const visibleBranch = (parent: number | null) =>
        (byParent.get(parent) ?? []).filter(
            (u) => !visibleIds || visibleIds.has(u.id),
        );

    const renderBranch = (parentId: number | null, depth: number) =>
        visibleBranch(parentId).map((u) => {
            const kids = visibleBranch(u.id);
            const isOpen =
                (visibleIds ? searchExpanded[u.id] : expanded[u.id]) !== false;
            return (
                <div key={u.id}>
                    <TreeRow
                        id={`unit-${u.id}`}
                        parentId={
                            parentId !== null ? `unit-${parentId}` : undefined
                        }
                        depth={depth}
                        name={u.name}
                        label={<span title={u.name}>{u.name}</span>}
                        icon={<Building2 size={15} aria-hidden="true" />}
                        trailing={
                            <span className="dir-count">
                                {formatter.number(u.objectiveCount)}
                            </span>
                        }
                        selected={selected?.id === u.id}
                        open={kids.length > 0 ? isOpen : undefined}
                        onToggle={
                            kids.length > 0
                                ? (next) =>
                                      (visibleIds
                                          ? setSearchExpanded
                                          : setExpanded)((prev) => ({
                                          ...prev,
                                          [u.id]: next,
                                      }))
                                : undefined
                        }
                        onSelect={() => onSelectId(u.id)}
                    />
                    {isOpen && kids.length > 0 && renderBranch(u.id, depth + 1)}
                </div>
            );
        });

    return (
        <div className="dir-units" data-workspace="direction">
            <Panel className="dir-page-head">
                <div className="dir-head-title">
                    <h1>{t('Business units')}</h1>
                    <span className="dir-count">
                        {formatter.number(data.unitTree.length)}
                    </span>
                </div>
                <Link
                    href={`/work/${orgSlug}/access?view=units`}
                    className="v-button v-secondary v-size-sm"
                >
                    <ExternalLink size={15} aria-hidden="true" />{' '}
                    {t('Manage units')}
                </Link>
            </Panel>
            <SplitPane
                id="direction-units"
                className="dir-units-split"
                defaultSize={32}
                min={26}
                max={50}
                stackBelow={760}
                startLabel={t('Business units')}
                endLabel={t('Unit scorecard')}
                start={
                    <Panel
                        title={
                            <span className="dir-title-with-tip">
                                {t('Organisation structure')}
                                <HelpTip label={t('Business units')}>
                                    {t(
                                        'Select a department or team to see its objectives and indicators.',
                                    )}
                                </HelpTip>
                            </span>
                        }
                        className="dir-units-tree-panel"
                    >
                        {data.unitTree.length > 0 && (
                            <div className="dir-units-search">
                                <Search size={16} aria-hidden="true" />
                                <input
                                    ref={searchInput}
                                    type="search"
                                    aria-label={t('Search units')}
                                    placeholder={t('Search units')}
                                    value={search}
                                    onChange={(e) => {
                                        setSearch(e.target.value);
                                        setSearchExpanded({});
                                    }}
                                />
                                {search !== '' && (
                                    <Button
                                        variant="icon"
                                        size="sm"
                                        aria-label={t('Clear search')}
                                        onClick={() => {
                                            setSearch('');
                                            setSearchExpanded({});
                                            searchInput.current?.focus();
                                        }}
                                    >
                                        <X size={15} aria-hidden="true" />
                                    </Button>
                                )}
                            </div>
                        )}
                        {(byParent.get(null) ?? []).length === 0 ? (
                            <p className="dir-muted">
                                {t('No business units configured yet.')}
                            </p>
                        ) : visibleBranch(null).length === 0 ? (
                            <p className="dir-muted" role="status">
                                {t('No results')}
                            </p>
                        ) : (
                            <Tree
                                label={t('Business units')}
                                className="dir-tree"
                            >
                                {renderBranch(null, 0)}
                            </Tree>
                        )}
                    </Panel>
                }
                end={
                    !selected ? (
                        <Panel title={t('Unit scorecard')}>
                            <p className="dir-muted">
                                {t(
                                    'Select a unit to inspect its objectives and indicators.',
                                )}
                            </p>
                        </Panel>
                    ) : (
                        <Panel
                            title={
                                <span className="dir-units-selected-title">
                                    <span className="v-icon-tile">
                                        <Building2
                                            size={20}
                                            aria-hidden="true"
                                        />
                                    </span>
                                    <span>{selected.name}</span>
                                </span>
                            }
                            className="dir-units-detail"
                        >
                            <div className="dir-units-meta">
                                {selected.code && (
                                    <span className="dir-num">
                                        {selected.code}
                                    </span>
                                )}
                                {selected.officerTitle && (
                                    <span>{selected.officerTitle}</span>
                                )}
                                <div className="dir-row-actions">
                                    <span className="dir-muted">
                                        {t('Lead:')}
                                    </span>
                                    {selected.leadName ? (
                                        <PersonChip
                                            id={
                                                selected.leadMemberId ??
                                                undefined
                                            }
                                            name={selected.leadName}
                                            full
                                            size={22}
                                        />
                                    ) : (
                                        <span>{t('Unassigned')}</span>
                                    )}
                                </div>
                            </div>
                            {selected.charter && (
                                <p className="dir-lead">{selected.charter}</p>
                            )}
                            {selected.teams.length > 0 && (
                                <div className="dir-pills">
                                    <span className="dir-muted">
                                        {t('Teams')}
                                    </span>
                                    {selected.teams.map((team) => (
                                        <span
                                            key={team.id}
                                            className="dir-badge"
                                        >
                                            <UsersRound
                                                size={13}
                                                aria-hidden="true"
                                            />{' '}
                                            {team.name}
                                        </span>
                                    ))}
                                </div>
                            )}

                            <div className="dir-units-metrics">
                                <Panel className="dir-units-metric dir-units-progress">
                                    <div className="dir-units-metric-label">
                                        {t('Average objective progress')}
                                        <HelpTip
                                            label={t(
                                                'Average objective progress',
                                            )}
                                        >
                                            {t(
                                                'Average progress across objectives linked to this unit.',
                                            )}
                                        </HelpTip>
                                    </div>
                                    <div className="dir-units-metric-value">
                                        <strong className="dir-num">
                                            {selected.averageProgress === null
                                                ? '—'
                                                : formatter.percent(
                                                      selected.averageProgress /
                                                          100,
                                                  )}
                                        </strong>
                                        {selected.averageProgress !== null && (
                                            <SegmentMeter
                                                value={selected.averageProgress}
                                                color="var(--ws)"
                                            />
                                        )}
                                    </div>
                                </Panel>
                                <Panel className="dir-units-metric">
                                    <div className="dir-units-metric-label">
                                        <span className="v-icon-tile is-sm">
                                            <Target
                                                size={16}
                                                aria-hidden="true"
                                            />
                                        </span>
                                        {t('Linked objectives')}
                                    </div>
                                    <strong className="dir-num">
                                        {formatter.number(
                                            selected.objectiveCount,
                                        )}
                                    </strong>
                                </Panel>
                                <Panel className="dir-units-metric">
                                    <div className="dir-units-metric-label">
                                        <span className="v-icon-tile is-sm">
                                            <ChartLine
                                                size={16}
                                                aria-hidden="true"
                                            />
                                        </span>
                                        {t('Linked indicators')}
                                    </div>
                                    <strong className="dir-num">
                                        {formatter.number(selected.kpiCount)}
                                    </strong>
                                </Panel>
                            </div>

                            <Panel
                                title={t('Linked objectives (:count)', {
                                    count: formatter.number(
                                        selected.objectiveCount,
                                    ),
                                })}
                                className="dir-units-records"
                            >
                                {selected.objectives.length === 0 ? (
                                    <p className="dir-muted">
                                        {t(
                                            'No objectives assigned to this unit.',
                                        )}
                                    </p>
                                ) : (
                                    <>
                                        <div
                                            className="dir-units-columns dir-units-objective-row"
                                            aria-hidden="true"
                                        >
                                            <span>{t('Objective')}</span>
                                            <span>{t('Completion')}</span>
                                            <span>{t('Status')}</span>
                                        </div>
                                        <ul className="dir-units-list">
                                            {selected.objectives.map((o) => (
                                                <li key={o.id}>
                                                    <button
                                                        type="button"
                                                        className="dir-feed-row dir-units-record dir-units-objective-row"
                                                        onClick={() =>
                                                            onOpenObjective(
                                                                o.id,
                                                            )
                                                        }
                                                    >
                                                        <strong className="dir-units-record-name">
                                                            {o.title}
                                                        </strong>
                                                        <span className="dir-units-completion">
                                                            <span className="dir-units-cell-label">
                                                                {t(
                                                                    'Completion',
                                                                )}
                                                            </span>
                                                            <span className="dir-num">
                                                                {formatter.percent(
                                                                    o.progress /
                                                                        100,
                                                                )}
                                                            </span>
                                                            <SegmentMeter
                                                                value={
                                                                    o.progress
                                                                }
                                                                color={progressTone(
                                                                    o.status,
                                                                )}
                                                            />
                                                        </span>
                                                        <StatusPill
                                                            status={o.status}
                                                        />
                                                        <ArrowRight
                                                            size={15}
                                                            aria-hidden="true"
                                                            className="dir-units-row-arrow"
                                                        />
                                                    </button>
                                                </li>
                                            ))}
                                        </ul>
                                    </>
                                )}
                            </Panel>

                            <Panel
                                title={t('Linked indicators (:count)', {
                                    count: formatter.number(selected.kpiCount),
                                })}
                                className="dir-units-records"
                            >
                                {selected.kpis.length === 0 ? (
                                    <p className="dir-muted">
                                        {t(
                                            'No indicators linked to this unit.',
                                        )}
                                    </p>
                                ) : (
                                    <>
                                        <div
                                            className="dir-units-columns dir-units-indicator-row"
                                            aria-hidden="true"
                                        >
                                            <span>{t('Indicator')}</span>
                                            <span>{t('Latest')}</span>
                                            <span>{t('Target')}</span>
                                            <span>{t('Status')}</span>
                                        </div>
                                        <ul className="dir-units-list">
                                            {selected.kpis.map((k) => (
                                                <li key={k.id}>
                                                    <button
                                                        type="button"
                                                        className="dir-feed-row dir-units-record dir-units-indicator-row"
                                                        onClick={() =>
                                                            onOpenKpi(k.id)
                                                        }
                                                    >
                                                        <strong className="dir-units-record-name">
                                                            {k.name}
                                                        </strong>
                                                        <span className="dir-num">
                                                            <span className="dir-units-cell-label">
                                                                {t('Latest')}
                                                            </span>
                                                            {fmtNum(
                                                                formatter,
                                                                k.actual,
                                                                k.unit,
                                                            )}
                                                        </span>
                                                        <span className="dir-num">
                                                            <span className="dir-units-cell-label">
                                                                {t('Target')}
                                                            </span>
                                                            {fmtNum(
                                                                formatter,
                                                                k.target,
                                                                k.unit,
                                                            )}
                                                        </span>
                                                        <StatusPill
                                                            status={k.status}
                                                        />
                                                        <ArrowRight
                                                            size={15}
                                                            aria-hidden="true"
                                                            className="dir-units-row-arrow"
                                                        />
                                                    </button>
                                                </li>
                                            ))}
                                        </ul>
                                    </>
                                )}
                            </Panel>
                        </Panel>
                    )
                }
            />
        </div>
    );
}
