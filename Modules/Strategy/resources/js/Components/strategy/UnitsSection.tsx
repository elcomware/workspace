import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { Link } from '@inertiajs/react';
import { Building2, ExternalLink, UsersRound } from 'lucide-react';
import { useMemo, useState } from 'react';
import { Tree, TreeRow } from '@/components/design-system/CollapsibleTree';
import { HelpTip } from '@/components/design-system/HelpTip';
import { Panel } from '@/components/design-system/Panel';
import { PersonChip } from '@/components/design-system/PersonChip';
import { SplitPane } from '@/components/design-system/SplitPane';
import { SegmentMeter } from '@/components/design-system/charts';
import { StatusPill } from './StatusPill';
import { fmtNum, type DirectionData, type UnitTreeItem } from './types';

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
    const [expanded, setExpanded] = useState<Record<number, boolean>>(() => {
        const init: Record<number, boolean> = {};
        for (const u of data.unitTree) init[u.id] = true;
        return init;
    });

    const byParent = useMemo(() => {
        const map = new Map<number | null, UnitTreeItem[]>();
        for (const u of data.unitTree) {
            const p = u.parentId;
            const list = map.get(p) ?? [];
            list.push(u);
            map.set(p, list);
        }
        return map;
    }, [data.unitTree]);

    const selected =
        data.unitTree.find((u) => u.id === selectedId) ??
        data.unitTree[0] ??
        null;

    const renderBranch = (parentId: number | null, depth: number) => {
        const nodes = byParent.get(parentId) ?? [];
        return nodes.map((u) => {
            const kids = byParent.get(u.id) ?? [];
            const isOpen = !!expanded[u.id];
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
                        icon={<Building2 size={15} />}
                        trailing={
                            <span className="dir-count">
                                {u.objectiveCount}
                            </span>
                        }
                        selected={selected?.id === u.id}
                        open={kids.length > 0 ? isOpen : undefined}
                        onToggle={
                            kids.length > 0
                                ? (next) =>
                                      setExpanded((prev) => ({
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
    };

    const roots = byParent.get(null) ?? [];

    return (
        <SplitPane
            id="direction-units"
            defaultSize={36}
            min={26}
            max={50}
            stackBelow={760}
            startLabel={t('Business units')}
            endLabel={t('Unit scorecard')}
            start={
                <Panel
                    title={
                        <span className="dir-title-with-tip">
                            {t('Business units')}
                            <HelpTip label={t('Business units')}>
                                {t(
                                    'Select a department or team to see its objectives and indicators.',
                                )}
                            </HelpTip>
                        </span>
                    }
                    description={t(
                        'Structure is maintained in Access settings.',
                    )}
                    actions={
                        <Link
                            href={`/work/${orgSlug}/access?view=units`}
                            className="v-button v-secondary v-size-sm"
                        >
                            <ExternalLink size={13} /> {t('Manage units')}
                        </Link>
                    }
                >
                    {roots.length === 0 ? (
                        <p className="dir-muted">
                            {t('No business units configured yet.')}
                        </p>
                    ) : (
                        <Tree label={t('Business units')} className="dir-tree">
                            {renderBranch(null, 0)}
                        </Tree>
                    )}
                </Panel>
            }
            end={
                <Panel
                    title={selected?.name ?? t('Unit scorecard')}
                    description={
                        selected
                            ? `${selected.code}${selected.officerTitle ? ` · ${selected.officerTitle}` : ''}${selected.charter ? ` · ${selected.charter}` : ''}`
                            : undefined
                    }
                    actions={
                        selected && selected.averageProgress !== null ? (
                            <div className="dir-unit-score">
                                <b className="dir-num">
                                    {Math.round(selected.averageProgress)}%
                                </b>
                                <SegmentMeter
                                    value={selected.averageProgress}
                                />
                            </div>
                        ) : undefined
                    }
                >
                    {!selected ? (
                        <p className="dir-muted">
                            {t(
                                'Select a unit to inspect its objectives and indicators.',
                            )}
                        </p>
                    ) : (
                        <div className="dir-stack">
                            <div className="dir-row-actions">
                                <span className="dir-muted">{t('Lead:')}</span>
                                {selected.leadName ? (
                                    <PersonChip
                                        id={selected.leadMemberId ?? undefined}
                                        name={selected.leadName}
                                        full
                                        size={22}
                                    />
                                ) : (
                                    <span className="dir-muted">
                                        {t('Unassigned')}
                                    </span>
                                )}
                            </div>

                            {selected.teams.length > 0 && (
                                <div className="dir-pills">
                                    {selected.teams.map((t) => (
                                        <span key={t.id} className="dir-badge">
                                            <UsersRound size={11} /> {t.name}
                                        </span>
                                    ))}
                                </div>
                            )}

                            <div className="dir-stack-sm">
                                <h3 className="dir-subhead">
                                    {t('Linked objectives (:count)', {
                                        count: formatter.number(
                                            selected.objectiveCount,
                                        ),
                                    })}
                                </h3>
                                {selected.objectives.length === 0 ? (
                                    <p className="dir-muted">
                                        {t(
                                            'No objectives assigned to this unit.',
                                        )}
                                    </p>
                                ) : (
                                    <div className="dir-feed">
                                        {selected.objectives.map((o) => (
                                            <button
                                                key={o.id}
                                                type="button"
                                                className="dir-feed-row"
                                                onClick={() =>
                                                    onOpenObjective(o.id)
                                                }
                                            >
                                                <div className="dir-feed-main">
                                                    <strong>{o.title}</strong>
                                                    <small className="dir-num">
                                                        {t(
                                                            ':percent% complete',
                                                            {
                                                                percent:
                                                                    formatter.number(
                                                                        Math.round(
                                                                            o.progress,
                                                                        ),
                                                                    ),
                                                            },
                                                        )}
                                                    </small>
                                                </div>
                                                <StatusPill status={o.status} />
                                            </button>
                                        ))}
                                    </div>
                                )}
                            </div>

                            <div className="dir-stack-sm">
                                <h3 className="dir-subhead">
                                    {t('Linked indicators (:count)', {
                                        count: formatter.number(
                                            selected.kpiCount,
                                        ),
                                    })}
                                </h3>
                                {selected.kpis.length === 0 ? (
                                    <p className="dir-muted">
                                        {t(
                                            'No indicators linked to this unit.',
                                        )}
                                    </p>
                                ) : (
                                    <div className="dir-feed">
                                        {selected.kpis.map((k) => (
                                            <button
                                                key={k.id}
                                                type="button"
                                                className="dir-feed-row"
                                                onClick={() => onOpenKpi(k.id)}
                                            >
                                                <div className="dir-feed-main">
                                                    <strong>{k.name}</strong>
                                                    <small className="dir-num">
                                                        {t(':value of :total', {
                                                            value: fmtNum(
                                                                formatter,
                                                                k.actual,
                                                                k.unit,
                                                            ),
                                                            total: fmtNum(
                                                                formatter,
                                                                k.target,
                                                                k.unit,
                                                            ),
                                                        })}
                                                    </small>
                                                </div>
                                                <StatusPill status={k.status} />
                                            </button>
                                        ))}
                                    </div>
                                )}
                            </div>
                        </div>
                    )}
                </Panel>
            }
        />
    );
}
