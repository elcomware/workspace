import { router } from '@inertiajs/react';
import {
    ArrowRight,
    Coins,
    Compass,
    Eye,
    Gem,
    GraduationCap,
    Link2,
    Network,
    Plus,
    Target,
    Trash2,
    UsersRound,
    X,
    type LucideIcon,
} from 'lucide-react';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { SegmentMeter } from '@/components/design-system/charts';
import '@Modules/Strategy/resources/css/strategy-map.css';
import {
    useCallback,
    useEffect,
    useLayoutEffect,
    useMemo,
    useRef,
    useState,
    type CSSProperties,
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
    perspectiveLabel,
    perspectiveQuestion,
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

type MapPoint = [number, number];

/** Rounded orthogonal routes, with the radius clamped to each real segment. */
function roundedRoute(points: MapPoint[], radius = 14): string {
    const path = points.filter(
        (point, i) =>
            i === 0 ||
            Math.hypot(
                point[0] - points[i - 1][0],
                point[1] - points[i - 1][1],
            ) > 0.1,
    );
    const xy = (point: MapPoint) => point.map((v) => v.toFixed(1)).join(' ');
    let d = `M ${xy(path[0])}`;
    for (let i = 1; i < path.length - 1; i++) {
        const [prev, cur, next] = [path[i - 1], path[i], path[i + 1]];
        const before = Math.hypot(cur[0] - prev[0], cur[1] - prev[1]);
        const after = Math.hypot(next[0] - cur[0], next[1] - cur[1]);
        const r = Math.min(radius, before / 2, after / 2);
        const entry: MapPoint = [
            cur[0] + (prev[0] - cur[0]) * (r / before),
            cur[1] + (prev[1] - cur[1]) * (r / before),
        ];
        const exit: MapPoint = [
            cur[0] + (next[0] - cur[0]) * (r / after),
            cur[1] + (next[1] - cur[1]) * (r / after),
        ];
        d += ` L ${xy(entry)} Q ${xy(cur)} ${xy(exit)}`;
    }
    return `${d} L ${xy(path[path.length - 1])}`;
}

const perspectiveDesign: Record<
    string,
    { icon: LucideIcon; workspace: string }
> = {
    financial: { icon: Coins, workspace: 'operations' },
    customer: { icon: UsersRound, workspace: 'publishing' },
    process: { icon: Network, workspace: 'direction' },
    learning: { icon: GraduationCap, workspace: 'finance' },
};

function objectiveTone(status: string): string {
    return status === 'off_track'
        ? 'var(--danger)'
        : status === 'at_risk'
          ? 'var(--warning)'
          : 'var(--success)';
}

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
    const formatter = useFormat();
    const { t, tc } = useT();
    const canvasRef = useRef<HTMLDivElement>(null);
    const nodeRefs = useRef<Record<number, HTMLButtonElement | null>>({});
    const bandRefs = useRef<Record<number, HTMLDivElement | null>>({});
    const [arrows, setArrows] = useState<Arrow[]>([]);
    const [size, setSize] = useState({ w: 0, h: 0 });
    const [hoveredId, setHoveredId] = useState<number | null>(null);
    const [linkOpen, setLinkOpen] = useState(false);
    const [fromId, setFromId] = useState('');
    const [toId, setToId] = useState('');
    const [linkLabel, setLinkLabel] = useState('');

    const selected = data.objectives.find((o) => o.id === selectedId) ?? null;
    const objectiveName = (id: number) =>
        data.objectives.find((o) => o.id === id)?.title ??
        t('Objective :id', { id: formatter.number(id) });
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
        const rightmost = (rect: DOMRect, perspectiveId: number | null) =>
            !data.objectives.some((obj) => {
                if (obj.perspectiveId !== perspectiveId) return false;
                const box = nodeRefs.current[obj.id]?.getBoundingClientRect();
                return (
                    box &&
                    box.left >= rect.right &&
                    box.top < rect.bottom &&
                    box.bottom > rect.top
                );
            });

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
                // Multi-band jumps use the reserved bypass lane. If a node has
                // a sibling beside it, leave via its band gutter instead.
                const upward = a.top > b.top;
                const sourceRight = rightmost(a, src?.perspectiveId ?? null);
                const targetRight = rightmost(b, dst?.perspectiveId ?? null);
                // A clear bypass can enter the target from the facing edge,
                // rather than turning sideways into the card. Reserve the
                // last lane strictly outside all intervening card rectangles.
                const occupiedRight =
                    Math.max(
                        a.right,
                        ...data.objectives.flatMap((obj) => {
                            const index =
                                bandOrder.get(obj.perspectiveId ?? -1) ?? 0;
                            if (
                                index <= Math.min(srcBand, dstBand) ||
                                index >= Math.max(srcBand, dstBand)
                            )
                                return [];
                            const box =
                                nodeRefs.current[
                                    obj.id
                                ]?.getBoundingClientRect();
                            return box ? [box.right] : [];
                        }),
                    ) - rootBox.left;
                const arrivalX =
                    b.right - rootBox.left - 24 - (laneIdx % 3) * 8;
                const bottomEntry =
                    targetRight && arrivalX > occupiedRight + 12;
                const laneX = bottomEntry
                    ? arrivalX
                    : rootBox.width - 10 - (laneIdx % 3) * 8;
                laneIdx++;
                const sourceBandBox =
                    bandRefs.current[
                        src?.perspectiveId ?? -1
                    ]?.getBoundingClientRect() ?? a;
                const targetBandBox =
                    bandRefs.current[
                        dst?.perspectiveId ?? -1
                    ]?.getBoundingClientRect() ?? b;
                const ax =
                    (sourceRight
                        ? a.right
                        : a.left + a.width / 2 + jitter * 0.4) - rootBox.left;
                const ay =
                    (sourceRight
                        ? a.top + a.height / 2
                        : upward
                          ? a.top
                          : a.bottom) - rootBox.top;
                const bx = bottomEntry
                    ? laneX
                    : (targetRight ? b.right : b.left + b.width / 2) -
                      rootBox.left;
                const by =
                    (targetRight && !bottomEntry
                        ? b.top + b.height / 2
                        : upward
                          ? b.bottom
                          : b.top) - rootBox.top;
                const sy = sourceRight
                    ? ay
                    : (upward
                          ? sourceBandBox.top - 6
                          : sourceBandBox.bottom + 6) - rootBox.top;
                const ty =
                    targetRight && !bottomEntry
                        ? by
                        : (upward
                              ? targetBandBox.bottom + 6
                              : targetBandBox.top - 6) - rootBox.top;
                d = roundedRoute(
                    [
                        [ax, ay],
                        [ax, sy],
                        [laneX, sy],
                        [laneX, ty],
                        [bx, ty],
                        [bx, by],
                    ],
                    26,
                );
            } else if (bandDiff === 0) {
                // Neighbouring nodes link directly; longer links remain in the
                // gutter rather than passing over an intervening node.
                const rightward = a.left < b.left;
                const gapStart = rightward ? a.right : b.right;
                const gapEnd = rightward ? b.left : a.left;
                const neighbour =
                    gapEnd >= gapStart &&
                    Math.abs(a.top - b.top) < 8 &&
                    !data.objectives.some((obj) => {
                        const box =
                            nodeRefs.current[obj.id]?.getBoundingClientRect();
                        return (
                            box &&
                            box.left >= gapStart &&
                            box.right <= gapEnd &&
                            box.top < a.bottom &&
                            box.bottom > a.top
                        );
                    });
                if (neighbour) {
                    const ax = (rightward ? a.right : a.left) - rootBox.left;
                    const bx = (rightward ? b.left : b.right) - rootBox.left;
                    const ay = a.top - rootBox.top + a.height / 2;
                    const by = b.top - rootBox.top + b.height / 2;
                    d = `M ${ax.toFixed(1)} ${ay.toFixed(1)} L ${bx.toFixed(1)} ${by.toFixed(1)}`;
                } else {
                    const ax = a.left - rootBox.left + a.width / 2;
                    const bx = b.left - rootBox.left + b.width / 2;
                    const ay = a.top - rootBox.top;
                    const by = b.top - rootBox.top;
                    const top = Math.min(ay, by) - 9;
                    d = roundedRoute([
                        [ax, ay],
                        [ax, top],
                        [bx, top],
                        [bx, by],
                    ]);
                }
            } else {
                // Adjacent bands: round elbows in the actual free space
                // between cards, never a broad diagonal over a lane.
                const upward = a.top > b.top + 8;
                const ax = a.left - rootBox.left + a.width / 2 + jitter;
                const bx = b.left - rootBox.left + b.width / 2;
                const ay = upward
                    ? a.top - rootBox.top
                    : a.bottom - rootBox.top;
                const by = upward
                    ? b.bottom - rootBox.top
                    : b.top - rootBox.top;
                const midY = (ay + by) / 2 + (idx % 2 ? 4 : -4);
                d = roundedRoute(
                    [
                        [ax, ay],
                        [ax, midY],
                        [bx, midY],
                        [bx, by],
                    ],
                    22,
                );
            }

            next.push({
                id: link.id,
                fromId: link.fromId,
                toId: link.toId,
                d,
                label: link.label || '',
                tone: objectiveTone(src?.status ?? ''),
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
    }, [recalc, selectedId]);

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
        <div className="strategy-map-layout">
            <Panel
                className="strategy-map-toolbar"
                title={
                    <span className="dir-title-with-tip">
                        <span
                            className="v-icon-tile is-sm"
                            data-workspace="operations"
                        >
                            <Network size={19} aria-hidden="true" />
                        </span>
                        {t('Cause and effect strategy map')}
                        <HelpTip label={t('Strategy map')}>
                            {t(
                                'Shows how team capabilities (bottom) drive faster workflows, happier partners, and financial sustainability (top). Hover or click any objective to highlight its full cause-to-effect chain.',
                            )}
                        </HelpTip>
                    </span>
                }
                actions={
                    data.canManage &&
                    plan && (
                        <Button size="sm" onClick={() => setLinkOpen(true)}>
                            <Link2 size={14} /> {t('Manage links')}
                        </Button>
                    )
                }
            >
                <div
                    className="dir-map-legend"
                    aria-label={t('Strategy map legend')}
                >
                    <span className="dir-map-legend-item">
                        <ArrowRight size={14} aria-hidden="true" />
                        {t('Contributes to')}
                    </span>
                    <span className="dir-map-legend-item">
                        <i
                            className="dir-dot"
                            style={{ background: 'var(--success)' }}
                        />{' '}
                        {t('On track')}
                    </span>
                    <span className="dir-map-legend-item">
                        <i
                            className="dir-dot"
                            style={{ background: 'var(--warning)' }}
                        />{' '}
                        {t('At risk')}
                    </span>
                    <span className="dir-map-legend-item">
                        <i
                            className="dir-dot"
                            style={{ background: 'var(--danger)' }}
                        />{' '}
                        {t('Off track')}
                    </span>
                    {activeFocusId !== null && (
                        <span className="dir-badge is-accent">
                            {t('Tracing chain: :objectives', {
                                objectives: tc(
                                    ':count objective|:count objectives',
                                    chain.nodes.size,
                                ),
                            })}
                        </span>
                    )}
                    {activeFocusId === null && (
                        <span className="strategy-map-hint">
                            {t(
                                'Hover or select an objective to trace its chain.',
                            )}
                        </span>
                    )}
                </div>
            </Panel>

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
                                id="dir-arrow-neutral"
                                viewBox="0 0 10 10"
                                refX="8"
                                refY="5"
                                markerWidth="6"
                                markerHeight="6"
                                orient="auto"
                            >
                                <path
                                    d="M 0 1 L 10 5 L 0 9 z"
                                    fill="var(--strategy-map-connector)"
                                />
                            </marker>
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
                                    fill="var(--warning)"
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
                                    data-link-id={arrow.id}
                                    data-from-id={arrow.fromId}
                                    data-to-id={arrow.toId}
                                    d={arrow.d}
                                    fill="none"
                                    stroke={
                                        highlighted
                                            ? arrow.tone
                                            : 'var(--strategy-map-connector)'
                                    }
                                    strokeWidth={highlighted ? 3 : 2.5}
                                    strokeLinecap="round"
                                    strokeLinejoin="round"
                                    strokeOpacity={
                                        dimmed
                                            ? 0.16
                                            : highlighted
                                              ? 0.95
                                              : 0.94
                                    }
                                    markerEnd={
                                        !highlighted
                                            ? 'url(#dir-arrow-neutral)'
                                            : arrow.tone === 'var(--danger)'
                                              ? 'url(#dir-arrow-bad)'
                                              : arrow.tone === 'var(--warning)'
                                                ? 'url(#dir-arrow-warn)'
                                                : 'url(#dir-arrow-ok)'
                                    }
                                >
                                    <title>
                                        {arrow.label
                                            ? t('Contributes to: :label', {
                                                  label: arrow.label,
                                              })
                                            : t('Contributes to')}
                                    </title>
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
                        const display = perspectiveDesign[p.code];
                        const Icon = display?.icon ?? Compass;
                        return (
                            <div
                                key={p.id}
                                ref={(el) => {
                                    bandRefs.current[p.id] = el;
                                }}
                                className="dir-map-band"
                                data-workspace={
                                    display?.workspace ?? 'direction'
                                }
                                style={
                                    display
                                        ? undefined
                                        : ({
                                              '--strategy-map-tone': `var(${p.colorToken})`,
                                          } as CSSProperties)
                                }
                            >
                                <div className="dir-band-label">
                                    <span
                                        className="v-icon-tile strategy-map-perspective-icon"
                                        data-workspace={
                                            p.code === 'learning'
                                                ? 'operations'
                                                : undefined
                                        }
                                        aria-hidden="true"
                                    >
                                        <Icon size={26} />
                                    </span>
                                    <div className="strategy-map-perspective-copy">
                                        <strong>
                                            {perspectiveLabel(
                                                p.code,
                                                p.name,
                                                t,
                                            )}
                                        </strong>
                                        <span className="dir-band-question">
                                            {perspectiveQuestion(
                                                p.code,
                                                p.name,
                                                p.description,
                                                t,
                                            )}
                                        </span>
                                        <span
                                            className="dir-badge dir-num strategy-map-average"
                                            title={t('Average progress')}
                                        >
                                            {t('Avg. :progress', {
                                                progress: formatter.percent(
                                                    p.averageProgress / 100,
                                                ),
                                            })}
                                        </span>
                                    </div>
                                </div>
                                <div
                                    className="dir-band-nodes"
                                    data-count={bandObjs.length}
                                >
                                    {bandObjs.length === 0 ? (
                                        <span className="dir-muted">
                                            {t(
                                                'No objectives in this perspective',
                                            )}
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
                                            const count = obj.keyResults.length;
                                            const resultLabel = tc(
                                                ':count key result|:count key results',
                                                count,
                                            );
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
                                                    </span>
                                                    <strong>{obj.title}</strong>
                                                    <span className="dir-map-node-foot">
                                                        <PersonAvatar
                                                            id={obj.ownerId}
                                                            name={obj.ownerName}
                                                            size={28}
                                                        />
                                                        <SegmentMeter
                                                            continuous
                                                            value={obj.progress}
                                                            color={objectiveTone(
                                                                obj.status,
                                                            )}
                                                        />
                                                        <b className="dir-num">
                                                            {formatter.percent(
                                                                obj.progress /
                                                                    100,
                                                            )}
                                                        </b>
                                                        <span
                                                            className="dir-badge strategy-map-result-count"
                                                            aria-label={
                                                                resultLabel
                                                            }
                                                            title={resultLabel}
                                                        >
                                                            {tc(
                                                                ':count KR|:count KRs',
                                                                count,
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
            {data.objectiveLinks.length > 0 && (
                <ul
                    className="strategy-map-relationships"
                    aria-label={t('Cause and effect links')}
                >
                    {data.objectiveLinks.map((lnk) => (
                        <li key={lnk.id}>
                            {t(':driver contributes to :outcome', {
                                driver: objectiveName(lnk.fromId),
                                outcome: objectiveName(lnk.toId),
                            })}
                            {lnk.label && <small>{lnk.label}</small>}
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );

    return (
        <div className="dir-stack strategy-map-content">
            {plan && (
                <Panel
                    className="strategy-map-foundation"
                    aria-label={t('Strategic foundation')}
                >
                    <div className="dir-mvv-strip">
                        <div className="dir-mvv-col">
                            <span
                                className="v-icon-tile is-sm"
                                data-workspace="operations"
                            >
                                <Target size={20} aria-hidden="true" />
                            </span>
                            <h2>
                                {t('Mission')}{' '}
                                <HelpTip label={t('Mission')}>
                                    {t(
                                        'Why this organisation exists and who it serves.',
                                    )}
                                </HelpTip>
                            </h2>
                            <p>{plan.mission || plan.intent}</p>
                        </div>
                        <div className="dir-mvv-col">
                            <span
                                className="v-icon-tile is-sm"
                                data-workspace="operations"
                            >
                                <Eye size={20} aria-hidden="true" />
                            </span>
                            <h2>
                                {t('Vision')}{' '}
                                <HelpTip label={t('Vision')}>
                                    {t(
                                        'What success looks like at the end of this multi-year plan.',
                                    )}
                                </HelpTip>
                            </h2>
                            <p>
                                {plan.vision ||
                                    t('Add a vision statement in Edit plan.')}
                            </p>
                        </div>
                        <div className="dir-mvv-col">
                            <span
                                className="v-icon-tile is-sm"
                                data-workspace="operations"
                            >
                                <Gem size={20} aria-hidden="true" />
                            </span>
                            <h2>{t('Core values')}</h2>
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
                    startLabel={t('Strategy map')}
                    endLabel={t('Objective')}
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
                        aria-label={t('Close links dialog')}
                        onClick={() => setLinkOpen(false)}
                    />
                    <div
                        className="dir-dialog"
                        role="dialog"
                        aria-modal="true"
                        aria-label={t('Manage cause and effect links')}
                    >
                        <header className="dir-dialog-head">
                            <h2>{t('Cause and effect links')}</h2>
                            <Button
                                variant="icon"
                                size="sm"
                                aria-label={t('Close')}
                                onClick={() => setLinkOpen(false)}
                            >
                                <X size={15} />
                            </Button>
                        </header>
                        <form className="dir-form" onSubmit={addLink}>
                            <div className="dir-field">
                                <span>{t('Driver (contributes from)')}</span>
                                <Combobox
                                    label={t('Driver objective')}
                                    value={fromId}
                                    options={[
                                        {
                                            value: '',
                                            label: t('Choose objective'),
                                        },
                                        ...data.objectives.map((o) => ({
                                            value: String(o.id),
                                            label: `${o.title} (${perspectiveLabel(data.perspectives.find((p) => p.id === o.perspectiveId)?.code ?? '', o.perspectiveName, t)})`,
                                        })),
                                    ]}
                                    onChange={setFromId}
                                />
                            </div>
                            <div className="dir-field">
                                <span>{t('Outcome (contributes to)')}</span>
                                <Combobox
                                    label={t('Outcome objective')}
                                    value={toId}
                                    options={[
                                        {
                                            value: '',
                                            label: t('Choose objective'),
                                        },
                                        ...data.objectives.map((o) => ({
                                            value: String(o.id),
                                            label: `${o.title} (${perspectiveLabel(data.perspectives.find((p) => p.id === o.perspectiveId)?.code ?? '', o.perspectiveName, t)})`,
                                        })),
                                    ]}
                                    onChange={setToId}
                                />
                            </div>
                            <label className="dir-field">
                                {t('How does it contribute?')}
                                <input
                                    className="dir-input"
                                    value={linkLabel}
                                    onChange={(e) =>
                                        setLinkLabel(e.target.value)
                                    }
                                    placeholder={t(
                                        'e.g. Faster releases raise partner renewals',
                                    )}
                                />
                            </label>
                            <Button
                                type="submit"
                                variant="primary"
                                disabled={!fromId || !toId}
                            >
                                <Plus size={14} /> {t('Add link')}
                            </Button>
                        </form>
                        <div className="dir-divider" role="presentation" />
                        <div className="dir-feed">
                            {data.objectiveLinks.map((lnk) => {
                                return (
                                    <div key={lnk.id} className="dir-feed-row">
                                        <div className="dir-feed-main">
                                            <strong>
                                                {t(
                                                    ':driver contributes to :outcome',
                                                    {
                                                        driver: objectiveName(
                                                            lnk.fromId,
                                                        ),
                                                        outcome: objectiveName(
                                                            lnk.toId,
                                                        ),
                                                    },
                                                )}
                                            </strong>
                                            {lnk.label && (
                                                <small>{lnk.label}</small>
                                            )}
                                        </div>
                                        <Button
                                            variant="danger"
                                            size="sm"
                                            aria-label={t('Remove link')}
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
