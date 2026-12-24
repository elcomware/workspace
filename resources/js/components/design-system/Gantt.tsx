import { useState, useId, useRef, useEffect, type CSSProperties } from 'react';

import './gantt.css';

type Group = { id: string; name: string; gate: number | null };
type Job = {
    id: string;
    title: string;
    group?: string;
    fixed?: boolean;
    start: number;
    end: number;
    critical: boolean;
    baseline: number[];
    done?: number;
    preview?: boolean;
    links: string | { from: string; type: string; lag: number }[];
};
type Line = { group: Group; job?: Job; count: number };
type Layout = { min: number; px: number; format: (n: number) => string };
const rowHeight = 42;
const offset = (n: number, layout: Layout) => (n - layout.min) * layout.px;
const segment = (
    start: number,
    end: number,
    layout: Layout,
): CSSProperties => ({
    left: offset(start, layout),
    width: Math.max(4, (end - start + 1) * layout.px),
});
const scales = { day: 38, week: 16, month: 5 };
export function Gantt({
    rows,
    groups = [],
    today = Math.floor(Date.now() / 86400000),
    format,
    open,
    move,
    zoom = 'week',
}: {
    rows: Job[];
    groups?: Group[];
    today?: number;
    format: (n: number) => string;
    open: (id: string) => void;
    move?: (id: string, days: number) => void;
    zoom?: keyof typeof scales;
}) {
    const [collapsed, toggle] = useState<string[]>([]);
    const label = useId();
    const pane = useRef<HTMLDivElement>(null);
    const jobs = rows.flatMap((j) => [
        j.start,
        j.end,
        ...j.baseline,
        j.done ?? j.end,
    ]);
    const dates = groups.flatMap((g) => (g.gate === null ? [] : [g.gate]));
    const earliest = jobs.length ? Math.min(...jobs) : today;
    const min = Math.min(earliest, ...dates, today) - 3;
    const span = Math.max(...jobs, ...dates, today) - min + 6;
    const px = scales[zoom];
    const layout = { min, px, format };
    const width = span * px;
    const lines: Line[] = [];
    for (const group of [
        ...groups,
        { id: '', name: 'Unassigned phase', gate: null },
    ]) {
        const tasks = rows.filter((t) => (t.group ?? '') === group.id);
        if (!tasks.length && !group.id) continue;
        if (groups.length) lines.push({ group, count: tasks.length });
        if (!collapsed.includes(group.id))
            for (const job of tasks)
                lines.push({ group, job, count: tasks.length });
    }
    const height = lines.length * rowHeight;
    const anchor = offset(earliest - 3, layout);
    useEffect(() => {
        if (pane.current) pane.current.scrollLeft = Math.max(0, anchor);
    }, [anchor, zoom]);
    const tick = Math.max(
        zoom === 'day' ? 3 : zoom === 'week' ? 7 : 28,
        Math.ceil(span / 150),
    );
    return (
        <>
            <div className="vg-controls">
                <span>Critical path</span>
                <span>Baseline</span>
                <span>Gate</span>
                <button
                    className="op-btn"
                    onClick={() => {
                        if (pane.current)
                            pane.current.scrollLeft =
                                offset(today, layout) -
                                pane.current.clientWidth / 3;
                    }}
                >
                    Today
                </button>
            </div>
            <div
                className="vg"
                ref={pane}
                role="region"
                aria-label="Timeline"
                tabIndex={0}
            >
                <div className="vg-labels">
                    <strong>Tasks</strong>
                    {lines.map(({ group, job, count }) =>
                        job ? (
                            <button
                                key={job.id}
                                title={
                                    typeof job.links === 'string'
                                        ? job.title + ' · ' + job.links
                                        : job.title
                                }
                                onClick={() => open(job.id)}
                            >
                                {job.title}
                            </button>
                        ) : (
                            <button
                                key={'g' + group.id}
                                aria-expanded={!collapsed.includes(group.id)}
                                title={group.name}
                                onClick={() =>
                                    toggle(
                                        collapsed.includes(group.id)
                                            ? collapsed.filter(
                                                  (x) => x !== group.id,
                                              )
                                            : [...collapsed, group.id],
                                    )
                                }
                            >
                                {group.name} · {count}
                            </button>
                        ),
                    )}
                </div>
                <div style={{ width, flex: 'none' }}>
                    <div className="vg-scale">
                        {Array.from(
                            { length: Math.ceil(span / tick) },
                            (_, i) => min + i * tick,
                        ).map((d) => (
                            <small key={d} style={{ left: offset(d, layout) }}>
                                {format(d)}
                            </small>
                        ))}
                    </div>
                    <div
                        className="vg-plot"
                        style={{
                            height,
                            backgroundSize: 7 * px + 'px 100%',
                            backgroundPositionX:
                                ((((2 - min) % 7) + 7) % 7) * px + 'px',
                        }}
                    >
                        {lines.map(({ group, job }, i) => (
                            <div
                                key={job?.id ?? 'g' + group.id}
                                className={'vg-row' + (job ? '' : ' vg-phase')}
                                style={{
                                    height: rowHeight,
                                    top: i * rowHeight,
                                }}
                            >
                                {job ? (
                                    <Bar
                                        job={job}
                                        open={open}
                                        move={move}
                                        layout={layout}
                                    />
                                ) : (
                                    group.gate !== null && (
                                        <i
                                            className="vg-gate"
                                            style={{
                                                left: offset(
                                                    group.gate,
                                                    layout,
                                                ),
                                            }}
                                            title={
                                                'Gate · ' + format(group.gate)
                                            }
                                        />
                                    )
                                )}
                            </div>
                        ))}
                        <svg
                            aria-label="Predecessor links"
                            width={width}
                            height={height}
                            className="vg-links"
                        >
                            <defs>
                                <marker
                                    id={label}
                                    markerWidth="6"
                                    markerHeight="6"
                                    refX="5"
                                    refY="3"
                                    orient="auto"
                                >
                                    <path
                                        d="M0,0 L6,3 L0,6Z"
                                        fill="currentColor"
                                    />
                                </marker>
                            </defs>
                            {lines.map(
                                ({ job }, i) =>
                                    job &&
                                    typeof job.links !== 'string' &&
                                    job.links.map((link) => {
                                        const index = lines.findIndex(
                                            (l) => l.job?.id === link.from,
                                        );
                                        const parent = lines[index]?.job;
                                        if (!parent) return null;
                                        const end = link.type[0] === 'F';
                                        const start = link.type[1] === 'S';
                                        const x = offset(
                                            end ? parent.end + 1 : parent.start,
                                            layout,
                                        );
                                        const y = index * rowHeight + 18;
                                        const dx = offset(
                                            start ? job.start : job.end + 1,
                                            layout,
                                        );
                                        const dy = i * rowHeight + 18;
                                        const middle = y + (dy > y ? 19 : -17);
                                        return (
                                            <path
                                                key={job.id + '-' + link.from}
                                                d={`M${x} ${y} h${end ? 8 : -8} V${middle} H${dx + (start ? -10 : 10)} V${dy} H${dx}`}
                                                fill="none"
                                                stroke="currentColor"
                                                strokeWidth="1.5"
                                                markerEnd={
                                                    'url(#' + label + ')'
                                                }
                                            >
                                                <title>
                                                    {parent.title +
                                                        ' → ' +
                                                        job.title +
                                                        ' · ' +
                                                        link.type +
                                                        ' ' +
                                                        link.lag +
                                                        'd'}
                                                </title>
                                            </path>
                                        );
                                    }),
                            )}
                        </svg>
                        <i
                            className="vg-today"
                            style={{ left: offset(today, layout) }}
                            title={'Today · ' + format(today)}
                        />
                    </div>
                </div>
            </div>
            {move && (
                <small>
                    Drag a bar or focus it and use the arrow keys to preview a
                    shift. Fixed and completed tasks stay in place.
                </small>
            )}
        </>
    );
}

function Bar({
    job,
    layout,
    open,
    move,
}: {
    job: Job;
    layout: Layout;
    open: (id: string) => void;
    move?: (id: string, d: number) => void;
}) {
    const [shift, setShift] = useState(0);
    const drag = !!move && !job.fixed;
    const text =
        job.title +
        ' · ' +
        layout.format(job.start + shift) +
        ' – ' +
        layout.format(job.end + shift) +
        (typeof job.links === 'string' ? ' · ' + job.links : '') +
        (job.fixed ? ' · Fixed' : '');
    return (
        <>
            <button
                className="vg-bar"
                data-critical={job.critical}
                data-preview={job.preview}
                data-drag={drag}
                aria-label={text}
                title={text}
                style={segment(job.start + shift, job.end + shift, layout)}
                onPointerDown={(e) => {
                    if (!drag) return;
                    e.currentTarget.dataset.x = String(e.clientX);
                    e.currentTarget.setPointerCapture(e.pointerId);
                }}
                onPointerMove={(e) => {
                    if (e.currentTarget.hasPointerCapture(e.pointerId))
                        setShift(
                            Math.round(
                                (e.clientX -
                                    Number(e.currentTarget.dataset.x)) /
                                    layout.px,
                            ),
                        );
                }}
                onPointerCancel={() => setShift(0)}
                onPointerUp={(e) => {
                    if (
                        !drag ||
                        !e.currentTarget.hasPointerCapture(e.pointerId)
                    )
                        return;
                    setShift(0);
                    if (shift) move(job.id, shift);
                    else open(job.id);
                }}
                onKeyDown={(e) => {
                    if (drag && ['ArrowRight', 'ArrowLeft'].includes(e.key)) {
                        e.preventDefault();
                        move(job.id, e.key === 'ArrowRight' ? 1 : -1);
                    }
                }}
                onClick={(e) => {
                    if (e.detail === 0 || !drag) open(job.id);
                }}
            />
            <i
                className="vg-base"
                style={segment(job.baseline[0], job.baseline[1], layout)}
                title={
                    'Baseline · ' +
                    layout.format(job.baseline[0]) +
                    ' – ' +
                    layout.format(job.baseline[1])
                }
            />
            {job.done !== undefined && (
                <i
                    className="vg-finish"
                    title={'Completed · ' + layout.format(job.done)}
                    style={{ left: offset(job.done, layout) }}
                />
            )}
        </>
    );
}
