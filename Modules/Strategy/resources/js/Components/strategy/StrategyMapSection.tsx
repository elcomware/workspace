import { router } from '@inertiajs/react';
import { ArrowUpRight, Compass, Link2, Plus, Trash2, X } from 'lucide-react';
import {
    useCallback,
    useEffect,
    useLayoutEffect,
    useMemo,
    useRef,
    useState,
    type FormEvent,
} from 'react';
import { Button } from '@/components/design-system/Button';
import { Combobox } from '@/components/design-system/Controls';
import { HelpTip } from '@/components/design-system/HelpTip';
import { Panel } from '@/components/design-system/Panel';
import { PersonAvatar } from '@/components/design-system/PersonAvatar';
import { SplitPane } from '@/components/design-system/SplitPane';
import { OkrDetailPanel } from './OkrDetailPanel';
import { StatusPill } from './StatusPill';
import {
    PERSPECTIVE_QUESTIONS,
    pluralize,
    type DirectionData,
    type DirectionObjective,
    type ObjectiveLink,
    type PlanInfo,
} from './types';

type Arrow = {
    id: number;
    fromId: number;
    toId: number;
    d: string;
    label: string;
    tone: string;
};

function computeChain(
    rootId: number | null,
    links: ObjectiveLink[],
): { nodes: Set<number>; edges: Set<number> } {
    const nodes = new Set<number>();
    const edges = new Set<number>();
    if (rootId === null) return { nodes, edges };
    nodes.add(rootId);

    // Traverse upstream (drivers) and downstream (outcomes) separately to capture full chain.
    const walk = (dir: 'up' | 'down') => {
        const queue = [rootId];
        const seen = new Set<number>([rootId]);
        while (queue.length > 0) {
            const cur = queue.shift()!;
            for (const l of links) {
                if (dir === 'up' && l.toId === cur) {
                    edges.add(l.id);
                    nodes.add(l.fromId);
                    if (!seen.has(l.fromId)) {
                        seen.add(l.fromId);
                        queue.push(l.fromId);
                    }
                }
                if (dir === 'down' && l.fromId === cur) {
                    edges.add(l.id);
                    nodes.add(l.toId);
                    if (!seen.has(l.toId)) {
                        seen.add(l.toId);
                        queue.push(l.toId);
                    }
                }
            }
        }
    };
    walk('up');
    walk('down');
    return { nodes, edges };
}

export function StrategyMapSection({
    data,
    plan,
    base,
    selectedId,
    onSelectId,
    onEditObjective,
}: {
    data: DirectionData;
    plan: PlanInfo | null;
    base: string;
    selectedId: number | null;
    onSelectId: (id: number | null) => void;
    onEditObjective: (obj: DirectionObjective) => void;
}) {
    const canvasRef = useRef<HTMLDivElement>(null);
    const nodeRefs = useRef<Record<number, HTMLButtonElement | null>>({});
    const [arrows, setArrows] = useState<Arrow[]>([]);
    const [size, setSize] = useState({ w: 0, h: 0 });
    const [hoveredId, setHoveredId] = useState<number | null>(null);
    const [linkOpen, setLinkOpen] = useState(false);
    const [fromId, setFromId] = useState('');
    const [toId, setToId] = useState('');
    const [linkLabel, setLinkLabel] = useState('');

    const selected = data.objectives.find((o) => o.id === selectedId) ?? null;
    const activeFocusId = hoveredId ?? selected?.id ?? null;

    const chain = useMemo(
        () => computeChain(activeFocusId, data.objectiveLinks),
        [activeFocusId, data.objectiveLinks],
    );

    const recalc = useCallback(() => {
        const root = canvasRef.current;
        if (!root) return;
        const rootBox = root.getBoundingClientRect();
        const w = Math.max(1, rootBox.width);
        const h = Math.max(1, rootBox.height);
        setSize({ w, h });

        const objMap = new Map(data.objectives.map((o) => [o.id, o]));
        const bandOrder = new Map(
            data.perspectives.map((p, idx) => [p.id, idx]),
        );

        const next: Arrow[] = [];
        let laneIdx = 0;

        data.objectiveLinks.forEach((link, idx) => {
            const fromEl = nodeRefs.current[link.fromId];
            const toEl = nodeRefs.current[link.toId];
            if (!fromEl || !toEl) return;

            const a = fromEl.getBoundingClientRect();
            const b = toEl.getBoundingClientRect();
            const src = objMap.get(link.fromId);
            const dst = objMap.get(link.toId);
            const srcBand = bandOrder.get(src?.perspectiveId ?? -1) ?? 0;
            const dstBand = bandOrder.get(dst?.perspectiveId ?? -1) ?? 0;
            const bandDiff = Math.abs(srcBand - dstBand);

            const jitter = ((idx % 3) - 1) * 14;
            let d = '';

            if (bandDiff > 1) {
                // Multi-band jump: route cleanly through the right-side bypass lane so it never crosses cards!
                const laneX = rootBox.width - 10 - (laneIdx % 3) * 10;
                laneIdx++;
                const sx = a.right - rootBox.left;
                const sy = a.top - rootBox.top + a.height / 2 + jitter * 0.4;
                const tx = b.right - rootBox.left;
                const ty = b.top - rootBox.top + b.height / 2;
                const r = 8;
                const dirY = ty < sy ? -1 : 1;
                d = `M ${sx.toFixed(1)} ${sy.toFixed(1)} L ${(laneX - r).toFixed(1)} ${sy.toFixed(1)} Q ${laneX.toFixed(1)} ${sy.toFixed(1)} ${laneX.toFixed(1)} ${(sy + dirY * r).toFixed(1)} L ${laneX.toFixed(1)} ${(ty - dirY * r).toFixed(1)} Q ${laneX.toFixed(1)} ${ty.toFixed(1)} ${(laneX - r).toFixed(1)} ${ty.toFixed(1)} L ${(tx + 2).toFixed(1)} ${ty.toFixed(1)}`;
            } else if (bandDiff === 0) {
                // Same band: gentle arc across the top gutter.
                const ax = a.left - rootBox.left + a.width / 2;
                const bx = b.left - rootBox.left + b.width / 2;
                const ay = a.top - rootBox.top;
                const by = b.top - rootBox.top;
                d = `M ${ax.toFixed(1)} ${ay.toFixed(1)} Q ${((ax + bx) / 2).toFixed(1)} ${(Math.min(ay, by) - 18).toFixed(1)} ${bx.toFixed(1)} ${by.toFixed(1)}`;
            } else {
                // Adjacent bands: orthogonal rounded connector strictly inside the 2.25rem gutter between bands!
                const upward = a.top > b.top + 8;
                const ax = a.left - rootBox.left + a.width / 2 + jitter;
                const bx = b.left - rootBox.left + b.width / 2;
                const ay = upward
                    ? a.top - rootBox.top
                    : a.bottom - rootBox.top;
                const by = upward
                    ? b.bottom - rootBox.top
                    : b.top - rootBox.top;
                const midY = (ay + by) / 2;
                d = `M ${ax.toFixed(1)} ${ay.toFixed(1)} C ${ax.toFixed(1)} ${midY.toFixed(1)}, ${bx.toFixed(1)} ${midY.toFixed(1)}, ${bx.toFixed(1)} ${by.toFixed(1)}`;
            }

            const tone =
                src?.status === 'off_track'
                    ? 'var(--danger)'
                    : src?.status === 'at_risk'
                      ? 'var(--accent)'
                      : 'var(--success)';
            next.push({
                id: link.id,
                fromId: link.fromId,
                toId: link.toId,
                d,
                label: link.label || 'Contributes to',
                tone,
            });
        });
        setArrows(next);
    }, [data.objectiveLinks, data.objectives, data.perspectives]);

    useLayoutEffect(() => {
        recalc();
    }, [recalc, selectedId]);

    useEffect(() => {
        const root = canvasRef.current;
        if (!root) return;
        const ro = new ResizeObserver(recalc);
        ro.observe(root);
        window.addEventListener('resize', recalc);
        return () => {
            ro.disconnect();
            window.removeEventListener('resize', recalc);
        };
    }, [recalc]);

    const addLink = (e: FormEvent) => {
        e.preventDefault();
        if (!plan || !fromId || !toId) return;
        router.post(
            `${base}/plans/${plan.id}/links`,
            {
                from_objective_id: Number(fromId),
                to_objective_id: Number(toId),
                label: linkLabel,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setLinkOpen(false);
                    setFromId('');
                    setToId('');
                    setLinkLabel('');
                },
            },
        );
    };

    const removeLink = (id: number) => {
        router.delete(`${base}/links/${id}`, { preserveScroll: true });
    };

    const mapCanvas = (
        <Panel
            title={
                <span className="dir-title-with-tip">
                    Cause and effect strategy map
                    <HelpTip label="Strategy map">
                        Shows how team capabilities (bottom) drive faster
                        workflows, happier partners, and financial
                        sustainability (top). Hover or click any objective to
                        highlight its full cause-to-effect chain.
                    </HelpTip>
                </span>
            }
            description="Hover or select an objective to trace what drives it and what it contributes to."
            actions={
                data.canManage &&
                plan && (
                    <Button size="sm" onClick={() => setLinkOpen(true)}>
                        <Link2 size={14} /> Manage links
                    </Button>
                )
            }
        >
            <div className="dir-map-legend" aria-label="Strategy map legend">
                <span className="dir-map-legend-item">
                    <ArrowUpRight size={14} aria-hidden="true" />
                    Arrow means &ldquo;contributes to&rdquo;
                </span>
                <span className="dir-map-legend-item">
                    <i
                        className="dir-dot"
                        style={{ background: 'var(--success)' }}
                    />{' '}
                    On track
                </span>
                <span className="dir-map-legend-item">
                    <i
                        className="dir-dot"
                        style={{ background: 'var(--accent)' }}
                    />{' '}
                    At risk
                </span>
                <span className="dir-map-legend-item">
                    <i
                        className="dir-dot"
                        style={{ background: 'var(--danger)' }}
                    />{' '}
                    Off track
                </span>
                {activeFocusId !== null && (
                    <span className="dir-badge is-accent">
                        Tracing chain (
                        {pluralize(chain.nodes.size, 'objective')})
                    </span>
                )}
            </div>

            <div ref={canvasRef} className="dir-map-canvas">
                {size.w > 0 && arrows.length > 0 && (
                    <svg
                        className="dir-map-svg"
                        width={size.w}
                        height={size.h}
                        viewBox={`0 0 ${size.w} ${size.h}`}
                        aria-hidden="true"
                    >
                        <defs>
                            <marker
                                id="dir-arrow-ok"
                                viewBox="0 0 10 10"
                                refX="8"
                                refY="5"
                                markerWidth="7"
                                markerHeight="7"
                                orient="auto"
                            >
                                <path
                                    d="M 0 1 L 10 5 L 0 9 z"
                                    fill="var(--success)"
                                />
                            </marker>
                            <marker
                                id="dir-arrow-warn"
                                viewBox="0 0 10 10"
                                refX="8"
                                refY="5"
                                markerWidth="7"
                                markerHeight="7"
                                orient="auto"
                            >
                                <path
                                    d="M 0 1 L 10 5 L 0 9 z"
                                    fill="var(--accent)"
                                />
                            </marker>
                            <marker
                                id="dir-arrow-bad"
                                viewBox="0 0 10 10"
                                refX="8"
                                refY="5"
                                markerWidth="7"
                                markerHeight="7"
                                orient="auto"
                            >
                                <path
                                    d="M 0 1 L 10 5 L 0 9 z"
                                    fill="var(--danger)"
                                />
                            </marker>
                        </defs>
                        {arrows.map((arrow) => {
                            const highlighted =
                                activeFocusId !== null &&
                                chain.edges.has(arrow.id);
                            const dimmed =
                                activeFocusId !== null && !highlighted;
                            return (
                                <path
                                    key={arrow.id}
                                    d={arrow.d}
                                    fill="none"
                                    stroke={arrow.tone}
                                    strokeWidth={highlighted ? 2.6 : 1.7}
                                    strokeOpacity={
                                        dimmed
                                            ? 0.16
                                            : highlighted
                                              ? 0.95
                                              : 0.65
                                    }
                                    markerEnd={
                                        arrow.tone === 'var(--danger)'
                                            ? 'url(#dir-arrow-bad)'
                                            : arrow.tone === 'var(--accent)'
                                              ? 'url(#dir-arrow-warn)'
                                              : 'url(#dir-arrow-ok)'
                                    }
                                >
                                    <title>{`Contributes to: ${arrow.label}`}</title>
                                </path>
                            );
                        })}
                    </svg>
                )}

                <div className="dir-map-bands">
                    {data.perspectives.map((p) => {
                        const bandObjs = data.objectives.filter(
                            (o) => o.perspectiveId === p.id,
                        );
                        return (
                            <div key={p.id} className="dir-map-band">
                                <div className="dir-band-label">
                                    <i
                                        className="dir-band-bar"
                                        style={{
                                            background: `var(${p.colorToken})`,
                                        }}
                                        aria-hidden="true"
                                    />
                                    <strong>{p.name}</strong>
                                    <span className="dir-band-question">
                                        {PERSPECTIVE_QUESTIONS[p.code] ??
                                            p.description}
                                    </span>
                                    <small className="dir-num">
                                        {Math.round(p.averageProgress)}% average
                                        progress
                                    </small>
                                </div>
                                <div className="dir-band-nodes">
                                    {bandObjs.length === 0 ? (
                                        <span className="dir-muted">
                                            No objectives in this perspective
                                        </span>
                                    ) : (
                                        bandObjs.map((obj) => {
                                            const isSelected =
                                                selected?.id === obj.id;
                                            const inChain =
                                                activeFocusId !== null &&
                                                chain.nodes.has(obj.id);
                                            const dimmed =
                                                activeFocusId !== null &&
                                                !inChain;
                                            return (
                                                <button
                                                    key={obj.id}
                                                    type="button"
                                                    ref={(el) => {
                                                        nodeRefs.current[
                                                            obj.id
                                                        ] = el;
                                                    }}
                                                    className={
                                                        'dir-map-node' +
                                                        (isSelected
                                                            ? ' is-selected'
                                                            : inChain &&
                                                                obj.id !==
                                                                    activeFocusId
                                                              ? ' is-in-chain'
                                                              : '') +
                                                        (dimmed
                                                            ? ' is-dimmed'
                                                            : '')
                                                    }
                                                    aria-pressed={isSelected}
                                                    onMouseEnter={() =>
                                                        setHoveredId(obj.id)
                                                    }
                                                    onMouseLeave={() =>
                                                        setHoveredId(null)
                                                    }
                                                    onFocus={() =>
                                                        setHoveredId(obj.id)
                                                    }
                                                    onBlur={() =>
                                                        setHoveredId(null)
                                                    }
                                                    onClick={() =>
                                                        onSelectId(obj.id)
                                                    }
                                                >
                                                    <span className="dir-map-node-top">
                                                        <StatusPill
                                                            status={obj.status}
                                                        />
                                                        <b className="dir-num">
                                                            {Math.round(
                                                                obj.progress,
                                                            )}
                                                            %
                                                        </b>
                                                    </span>
                                                    <strong>{obj.title}</strong>
                                                    <span className="dir-map-node-foot">
                                                        <PersonAvatar
                                                            id={obj.ownerId}
                                                            name={obj.ownerName}
                                                            size={20}
                                                        />
                                                        <span>
                                                            {pluralize(
                                                                obj.keyResults
                                                                    .length,
                                                                'key result',
                                                            )}
                                                        </span>
                                                    </span>
                                                </button>
                                            );
                                        })
                                    )}
                                </div>
                            </div>
                        );
                    })}
                </div>
            </div>
        </Panel>
    );

    return (
        <div className="dir-stack">
            {plan && (
                <Panel aria-label="Strategic foundation">
                    <div className="dir-mvv-strip">
                        <div className="dir-mvv-col">
                            <span className="dir-eyebrow">
                                <Compass size={13} aria-hidden="true" /> Mission
                            </span>
                            <p>{plan.mission || plan.intent}</p>
                        </div>
                        <div className="dir-mvv-col">
                            <span className="dir-eyebrow">Vision</span>
                            <p>
                                {plan.vision ||
                                    'Add a vision statement in Edit plan.'}
                            </p>
                        </div>
                        <div className="dir-mvv-col">
                            <span className="dir-eyebrow">Core values</span>
                            <div className="dir-pills">
                                {plan.values.map((v) => (
                                    <span key={v} className="dir-badge">
                                        {v}
                                    </span>
                                ))}
                            </div>
                        </div>
                    </div>
                </Panel>
            )}

            {selected ? (
                <SplitPane
                    id="direction-map-split"
                    defaultSize={60}
                    min={38}
                    max={72}
                    stackBelow={760}
                    startLabel="Strategy map"
                    endLabel="Objective"
                    start={mapCanvas}
                    end={
                        <OkrDetailPanel
                            objective={selected}
                            data={data}
                            base={base}
                            onClose={() => onSelectId(null)}
                            onEditObjective={onEditObjective}
                        />
                    }
                />
            ) : (
                mapCanvas
            )}

            {linkOpen && (
                <div className="dir-modal-wrap">
                    <button
                        type="button"
                        className="dir-backdrop"
                        aria-label="Close links dialog"
                        onClick={() => setLinkOpen(false)}
                    />
                    <div
                        className="dir-dialog"
                        role="dialog"
                        aria-modal="true"
                        aria-label="Manage cause and effect links"
                    >
                        <header className="dir-dialog-head">
                            <h2>Cause and effect links</h2>
                            <Button
                                variant="icon"
                                size="sm"
                                aria-label="Close"
                                onClick={() => setLinkOpen(false)}
                            >
                                <X size={15} />
                            </Button>
                        </header>
                        <form className="dir-form" onSubmit={addLink}>
                            <div className="dir-field">
                                <span>Driver (contributes from)</span>
                                <Combobox
                                    label="Driver objective"
                                    value={fromId}
                                    options={[
                                        {
                                            value: '',
                                            label: 'Choose objective',
                                        },
                                        ...data.objectives.map((o) => ({
                                            value: String(o.id),
                                            label: `${o.title} (${o.perspectiveName})`,
                                        })),
                                    ]}
                                    onChange={setFromId}
                                />
                            </div>
                            <div className="dir-field">
                                <span>Outcome (contributes to)</span>
                                <Combobox
                                    label="Outcome objective"
                                    value={toId}
                                    options={[
                                        {
                                            value: '',
                                            label: 'Choose objective',
                                        },
                                        ...data.objectives.map((o) => ({
                                            value: String(o.id),
                                            label: `${o.title} (${o.perspectiveName})`,
                                        })),
                                    ]}
                                    onChange={setToId}
                                />
                            </div>
                            <label className="dir-field">
                                How does it contribute?
                                <input
                                    className="dir-input"
                                    value={linkLabel}
                                    onChange={(e) =>
                                        setLinkLabel(e.target.value)
                                    }
                                    placeholder="e.g. Faster releases raise partner renewals"
                                />
                            </label>
                            <Button
                                type="submit"
                                variant="primary"
                                disabled={!fromId || !toId}
                            >
                                <Plus size={14} /> Add link
                            </Button>
                        </form>
                        <div className="dir-divider" role="presentation" />
                        <div className="dir-feed">
                            {data.objectiveLinks.map((lnk) => {
                                const fromObj = data.objectives.find(
                                    (o) => o.id === lnk.fromId,
                                );
                                const toObj = data.objectives.find(
                                    (o) => o.id === lnk.toId,
                                );
                                return (
                                    <div key={lnk.id} className="dir-feed-row">
                                        <div className="dir-feed-main">
                                            <strong>
                                                {fromObj?.title ??
                                                    `Objective ${lnk.fromId}`}{' '}
                                                contributes to{' '}
                                                {toObj?.title ??
                                                    `Objective ${lnk.toId}`}
                                            </strong>
                                            {lnk.label && (
                                                <small>{lnk.label}</small>
                                            )}
                                        </div>
                                        <Button
                                            variant="danger"
                                            size="sm"
                                            aria-label="Remove link"
                                            onClick={() => removeLink(lnk.id)}
                                        >
                                            <Trash2 size={13} />
                                        </Button>
                                    </div>
                                );
                            })}
                        </div>
                    </div>
                </div>
            )}
        </div>
    );
}
