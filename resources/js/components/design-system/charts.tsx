import { useFormat, type Formatter } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { Link } from '@inertiajs/react';
import { Table2, type LucideIcon } from 'lucide-react';
import {
    useEffect,
    useId,
    useRef,
    useState,
    type CSSProperties,
    type KeyboardEvent,
    type PointerEvent,
    type ReactNode,
} from 'react';
import './charts.css';
import { lineDomain } from './chart-line-domain';

/** Width of an element, kept in sync with a ResizeObserver (cleaned up on unmount). */
export function useWidth<T extends HTMLElement>() {
    const ref = useRef<T>(null);
    const [width, setWidth] = useState(0);
    useEffect(() => {
        const node = ref.current;
        if (!node) return;
        setWidth(node.clientWidth);
        const watch = new ResizeObserver(([entry]) =>
            setWidth(Math.round(entry.contentRect.width)),
        );
        watch.observe(node);

        return () => watch.disconnect();
    }, []);

    return [ref, width] as const;
}

const tone = (n: number) => (n === 3 ? 'var(--success)' : `var(--chart-${n})`);
const swatch = (color: string) => ({ '--sw': color }) as CSSProperties;
const num = (formatter: Formatter, n: number) => formatter.number(n, 1);

/** Smooth curve through the points that never overshoots (monotone cubic). */
function monotone(pts: [number, number][]) {
    const n = pts.length;
    if (n < 2) return pts.length ? `M${pts[0][0]} ${pts[0][1]}` : '';
    const dx: number[] = [];
    const slope: number[] = [];
    for (let i = 0; i < n - 1; i++) {
        dx.push(pts[i + 1][0] - pts[i][0]);
        slope.push((pts[i + 1][1] - pts[i][1]) / dx[i]);
    }
    const m = [slope[0]];
    for (let i = 1; i < n - 1; i++)
        m.push(
            slope[i - 1] * slope[i] <= 0 ? 0 : (slope[i - 1] + slope[i]) / 2,
        );
    m.push(slope[n - 2]);
    for (let i = 0; i < n - 1; i++) {
        if (slope[i] === 0) {
            m[i] = 0;
            m[i + 1] = 0;
            continue;
        }
        const a = m[i] / slope[i];
        const b = m[i + 1] / slope[i];
        const s = a * a + b * b;
        if (s > 9) {
            const t = 3 / Math.sqrt(s);
            m[i] = t * a * slope[i];
            m[i + 1] = t * b * slope[i];
        }
    }
    let d = `M${pts[0][0]} ${pts[0][1]}`;
    for (let i = 0; i < n - 1; i++) {
        const h = dx[i] / 3;
        d += `C${pts[i][0] + h} ${pts[i][1] + m[i] * h} ${pts[i + 1][0] - h} ${pts[i + 1][1] - m[i + 1] * h} ${pts[i + 1][0]} ${pts[i + 1][1]}`;
    }

    return d;
}

export type ChartSeries = {
    name: string;
    values: number[];
    tone: 1 | 2 | 3;
    reference?: boolean;
};
const seriesColor = (series: ChartSeries) =>
    series.reference ? 'var(--quiet)' : tone(series.tone);

export function Legend({
    items,
}: {
    items: {
        label: string;
        color: string;
        value?: ReactNode;
        reference?: boolean;
    }[];
}) {
    return (
        <ul className="vz-legend">
            {items.map((i) => (
                <li key={i.label}>
                    <i
                        style={swatch(i.color)}
                        data-reference={i.reference || undefined}
                        aria-hidden="true"
                    />
                    {i.label}
                    {i.value !== undefined && <b>{i.value}</b>}
                </li>
            ))}
        </ul>
    );
}

export function Segmented({
    label,
    items,
    value,
    onChange,
}: {
    label: string;
    items: {
        id: string;
        label: string;
        icon?: LucideIcon;
        count?: number;
        urgent?: boolean;
    }[];
    value: string;
    onChange: (id: string) => void;
}) {
    return (
        <div className="vz-seg" role="group" aria-label={label}>
            {items.map(({ id, label: text, icon: Icon, count, urgent }) => (
                <button
                    key={id}
                    type="button"
                    aria-pressed={value === id}
                    data-urgent={!!urgent}
                    onClick={() => onChange(id)}
                >
                    {Icon && <Icon size={14} aria-hidden="true" />}
                    {text}
                    {count !== undefined && <b>{count}</b>}
                </button>
            ))}
        </div>
    );
}

/**
 * Area/line or grouped-bar chart. Colours come from CSS tokens, so theme
 * switches repaint it without JavaScript. Hover or arrow keys show a tooltip.
 */
export function Chart({
    kind,
    label,
    categories,
    ticks,
    series,
    marker,
    markerLabel,
    unit,
    height = 200,
    labelPeak = true,
    fitLabels = false,
}: {
    kind: 'area' | 'bars' | 'line';
    label: string;
    categories: string[];
    ticks: string[];
    series: ChartSeries[];
    marker?: number;
    markerLabel?: string;
    unit: string;
    height?: number;
    labelPeak?: boolean;
    /** Reserve space for the full first and last label, including localized dates. */
    fitLabels?: boolean;
}) {
    const formatter = useFormat();
    const { t } = useT();
    const [box, width] = useWidth<HTMLDivElement>();
    const [active, setActive] = useState<number | null>(null);
    const [table, setTable] = useState(false);
    const dataRegion = useRef<HTMLDivElement>(null);
    const viewToggle = useRef<HTMLButtonElement>(null);
    const id = useId();
    const captionId = id + '-data-caption';
    useEffect(() => {
        if (table) dataRegion.current?.focus({ preventScroll: true });
    }, [table]);
    const tickWidth = fitLabels
        ? Math.max(54, ...ticks.map((t) => t.length * 7 + 12))
        : 46;
    const pad = fitLabels ? Math.min(width / 4, tickWidth / 2) : 0;
    const m = { l: Math.max(30, pad), r: Math.max(10, pad), t: 16, b: 24 };
    const w = Math.max(0, width - m.l - m.r);
    const h = height - m.t - m.b;
    const n = categories.length;
    const singleton = kind !== 'bars' && n === 1;
    const samples = series.flatMap((s) => s.values);
    const domain = kind === 'line' ? lineDomain(samples) : null;
    const top = Math.max(1, ...samples);
    const bottom = singleton ? Math.min(0, ...samples) : 0;
    const magnitude = Math.max(top, -bottom);
    const step =
        magnitude <= 4
            ? 1
            : magnitude <= 8
              ? 2
              : Math.ceil(magnitude / 4 / 5) * 5;
    const min = domain?.min ?? Math.floor(bottom / step) * step;
    const max =
        domain?.max ??
        (bottom < 0 && samples.every((value) => value <= 0)
            ? 0
            : Math.ceil(top / step) * step);
    const yTicks =
        domain?.ticks ??
        Array.from(
            { length: Math.round((max - min) / step) + 1 },
            (_, i) => min + i * step,
        );
    const preciseValue = (value: number) => {
        const decimal = String(value).split('e');
        const digits = Math.max(
            0,
            (decimal[0].split('.')[1]?.length ?? 0) - Number(decimal[1] ?? 0),
        );
        return formatter.number(value, Math.min(20, digits));
    };
    const y = (v: number) => m.t + h - ((v - min) / (max - min)) * h;
    const band = n ? w / n : 0;
    const x = (i: number) =>
        kind === 'bars'
            ? m.l + band * (i + 0.5)
            : m.l + (n > 1 ? (w * i) / (n - 1) : w / 2);
    const every = Math.max(1, Math.ceil(n / Math.max(1, Math.floor(w / 46))));
    const intervals = Math.max(1, Math.min(n - 1, Math.floor(w / tickWidth)));
    const fitted = new Set(
        Array.from({ length: intervals + 1 }, (_, i) =>
            Math.round((i * (n - 1)) / intervals),
        ),
    );
    const summary =
        label +
        '. ' +
        categories
            .map(
                (c, i) =>
                    c +
                    ': ' +
                    series.map((s) => s.name + ' ' + s.values[i]).join(', '),
            )
            .join('; ');

    function move(e: PointerEvent<SVGRectElement>) {
        const r = e.currentTarget.getBoundingClientRect();
        const px = e.clientX - r.left;
        const i =
            kind === 'bars'
                ? Math.floor(px / band)
                : Math.round((px / Math.max(1, w)) * (n - 1));
        setActive(Math.max(0, Math.min(n - 1, i)));
    }
    function keys(e: KeyboardEvent) {
        if (e.key === 'ArrowRight')
            setActive((a) => Math.min(n - 1, (a ?? -1) + 1));
        else if (e.key === 'ArrowLeft')
            setActive((a) => Math.max(0, (a ?? n) - 1));
        else if (e.key === 'Escape') setActive(null);
        else return;
        e.preventDefault();
    }

    const tipLeft =
        active === null
            ? 0
            : Math.max(
                  0,
                  Math.min(
                      width - 150,
                      x(active) + 12 - (x(active) > width * 0.6 ? 174 : 0),
                  ),
              );
    const empty = series.every((s) => s.values.every((v) => v === 0));

    return (
        <div className="vz">
            <div
                ref={box}
                className="vz-plot"
                style={{ height }}
                tabIndex={table ? undefined : 0}
                role={table ? undefined : 'group'}
                aria-label={
                    table
                        ? undefined
                        : t(
                              ':chart. Use the left and right arrow keys to read each value.',
                              { chart: label },
                          )
                }
                onKeyDown={table ? undefined : keys}
                onFocus={
                    table
                        ? undefined
                        : () => active === null && setActive(marker ?? 0)
                }
                onBlur={table ? undefined : () => setActive(null)}
                onPointerLeave={table ? undefined : () => setActive(null)}
            >
                {table ? (
                    <div
                        ref={dataRegion}
                        className="vz-data"
                        style={{ height }}
                        tabIndex={0}
                        role="region"
                        aria-labelledby={captionId}
                    >
                        <table>
                            <caption className="vz-sr" id={captionId}>
                                {label}
                            </caption>
                            <thead>
                                <tr>
                                    <th scope="col">{t('Period')}</th>
                                    {series.map((s) => (
                                        <th scope="col" key={s.name}>
                                            {s.name}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {categories.map((c, i) => (
                                    <tr key={c}>
                                        <th scope="row">{c}</th>
                                        {series.map((s) => (
                                            <td key={s.name}>{s.values[i]}</td>
                                        ))}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                ) : (
                    width > 0 && (
                        <svg
                            width={width}
                            height={height}
                            role="img"
                            aria-label={summary}
                        >
                            <defs>
                                {series.map((s, i) => (
                                    <linearGradient
                                        key={i}
                                        id={id + i}
                                        x1="0"
                                        x2="0"
                                        y1="0"
                                        y2="1"
                                    >
                                        <stop
                                            offset="0"
                                            style={{ stopColor: tone(s.tone) }}
                                            stopOpacity=".28"
                                        />
                                        <stop
                                            offset="1"
                                            style={{ stopColor: tone(s.tone) }}
                                            stopOpacity="0"
                                        />
                                    </linearGradient>
                                ))}
                            </defs>
                            <g className="vz-grid">
                                {yTicks.map((t) => (
                                    <line
                                        key={t}
                                        className={
                                            t === 0 ? 'vz-base' : undefined
                                        }
                                        x1={m.l}
                                        x2={m.l + w}
                                        y1={y(t)}
                                        y2={y(t)}
                                    />
                                ))}
                            </g>
                            <g className="vz-axis" aria-hidden="true">
                                {yTicks.map((t) => (
                                    <text
                                        key={t}
                                        x={m.l - 8}
                                        y={y(t) + 3}
                                        textAnchor="end"
                                    >
                                        {kind === 'line' ? preciseValue(t) : t}
                                    </text>
                                ))}
                                {ticks.map(
                                    (t, i) =>
                                        (fitLabels
                                            ? fitted.has(i)
                                            : i % every === 0) && (
                                            <text
                                                key={i}
                                                x={x(i)}
                                                y={height - 6}
                                                textAnchor="middle"
                                            >
                                                {t}
                                            </text>
                                        ),
                                )}
                            </g>
                            {marker !== undefined &&
                                marker >= 0 &&
                                marker < n && (
                                    <g aria-hidden="true">
                                        <line
                                            className="vz-now"
                                            x1={x(marker)}
                                            x2={x(marker)}
                                            y1={m.t - 4}
                                            y2={m.t + h}
                                        />
                                        <text
                                            className="vz-now-label"
                                            x={x(marker) + 4}
                                            y={m.t - 5}
                                        >
                                            {markerLabel ?? t('Today')}
                                        </text>
                                    </g>
                                )}
                            {kind !== 'bars' &&
                                series.map((s, si) => {
                                    const pts = s.values.map(
                                        (v, i) =>
                                            [x(i), y(v)] as [number, number],
                                    );
                                    if (singleton && pts.length === 1) {
                                        const [cx, cy] = pts[0];
                                        const peers = series
                                            .map((candidate, i) => ({
                                                i,
                                                value: candidate.values[0],
                                            }))
                                            .filter(
                                                ({ value }) =>
                                                    value === s.values[0],
                                            );
                                        const offset =
                                            (peers.findIndex(
                                                ({ i }) => i === si,
                                            ) -
                                                (peers.length - 1) / 2) *
                                            Math.min(
                                                11,
                                                w / (peers.length + 1),
                                            );
                                        return (
                                            <circle
                                                key={s.name}
                                                className="vz-dot vz-single-point"
                                                aria-hidden="true"
                                                cx={cx + offset}
                                                cy={cy}
                                                r={4.5}
                                                style={{ fill: seriesColor(s) }}
                                            />
                                        );
                                    }
                                    const line = monotone(pts);
                                    const peak = s.values.indexOf(
                                        Math.max(...s.values),
                                    );

                                    return (
                                        <g key={s.name}>
                                            {kind === 'area' && n > 1 && (
                                                <path
                                                    className="vz-fade"
                                                    d={`${line}L${x(n - 1)} ${y(0)}L${x(0)} ${y(0)}Z`}
                                                    fill={`url(#${id + si})`}
                                                />
                                            )}
                                            <path
                                                className={
                                                    kind === 'line'
                                                        ? 'vz-line'
                                                        : 'vz-line vz-draw'
                                                }
                                                pathLength={
                                                    kind === 'line'
                                                        ? undefined
                                                        : 1
                                                }
                                                d={line}
                                                style={{
                                                    stroke: seriesColor(s),
                                                    strokeDasharray:
                                                        kind === 'line' &&
                                                        s.reference
                                                            ? '2 5'
                                                            : undefined,
                                                }}
                                            />
                                            {kind === 'line' &&
                                                !s.reference &&
                                                pts.map(([cx, cy], i) => (
                                                    <circle
                                                        key={i}
                                                        cx={cx}
                                                        cy={cy}
                                                        r={3}
                                                        fill={seriesColor(s)}
                                                        aria-hidden="true"
                                                    />
                                                ))}
                                            {kind !== 'line' &&
                                                labelPeak &&
                                                si === 0 &&
                                                s.values[peak] > 0 && (
                                                    <text
                                                        className="vz-val vz-fade"
                                                        x={x(peak)}
                                                        y={
                                                            y(s.values[peak]) -
                                                            8
                                                        }
                                                        textAnchor="middle"
                                                    >
                                                        {s.values[peak]}
                                                    </text>
                                                )}
                                        </g>
                                    );
                                })}
                            {kind === 'bars' &&
                                series.map((s, si) => {
                                    const gap = 2;
                                    const bw = Math.max(
                                        4,
                                        Math.min(
                                            22,
                                            (band * 0.6) / series.length,
                                        ),
                                    );
                                    const x0 = (i: number) =>
                                        x(i) -
                                        (bw * series.length +
                                            gap * (series.length - 1)) /
                                            2 +
                                        si * (bw + gap);

                                    return (
                                        <g key={s.name}>
                                            {s.values.map((v, i) => {
                                                const bh = Math.max(
                                                    v > 0 ? 3 : 0,
                                                    (v / max) * h,
                                                );

                                                return (
                                                    <rect
                                                        key={i}
                                                        className="vz-in"
                                                        x={x0(i)}
                                                        y={m.t + h - bh}
                                                        width={bw}
                                                        height={bh}
                                                        rx={3}
                                                        style={{
                                                            fill: tone(s.tone),
                                                            opacity:
                                                                active ===
                                                                    null ||
                                                                active === i
                                                                    ? 1
                                                                    : 0.45,
                                                        }}
                                                    />
                                                );
                                            })}
                                        </g>
                                    );
                                })}
                            {active !== null && (
                                <g aria-hidden="true">
                                    {kind !== 'bars' && (
                                        <line
                                            className="vz-cross"
                                            x1={x(active)}
                                            x2={x(active)}
                                            y1={m.t - 4}
                                            y2={m.t + h}
                                        />
                                    )}
                                    {kind !== 'bars' &&
                                        !singleton &&
                                        series.map((s) => (
                                            <circle
                                                key={s.name}
                                                className="vz-dot"
                                                cx={x(active)}
                                                cy={y(s.values[active])}
                                                r={4.5}
                                                style={{ fill: seriesColor(s) }}
                                            />
                                        ))}
                                </g>
                            )}
                            <rect
                                x={m.l}
                                y={0}
                                width={w}
                                height={height}
                                fill="transparent"
                                onPointerMove={move}
                                onPointerDown={move}
                            />
                        </svg>
                    )
                )}
                {!table && active !== null && width > 0 && (
                    <div
                        className="vz-tip"
                        style={{ left: tipLeft }}
                        role="status"
                    >
                        <strong>{categories[active]}</strong>
                        {series.map((s) => (
                            <div key={s.name}>
                                <i
                                    style={swatch(seriesColor(s))}
                                    aria-hidden="true"
                                />
                                {s.name}
                                <b>
                                    {kind === 'line'
                                        ? preciseValue(s.values[active])
                                        : num(formatter, s.values[active])}{' '}
                                    {unit}
                                </b>
                            </div>
                        ))}
                    </div>
                )}
                {!table && kind !== 'line' && empty && width > 0 && (
                    <p
                        className="vz-note"
                        style={{
                            position: 'absolute',
                            inset: '35% 0 auto',
                            textAlign: 'center',
                        }}
                    >
                        {t('Nothing scheduled in this period.')}
                    </p>
                )}
            </div>
            <div className="vz-head" style={{ marginTop: '0.4rem' }}>
                <Legend
                    items={series.map((s) => ({
                        label: s.name,
                        color: seriesColor(s),
                        reference: kind === 'line' && s.reference,
                    }))}
                />
                <button
                    type="button"
                    ref={viewToggle}
                    className="vz-link"
                    aria-pressed={table}
                    onClick={() => {
                        if (table)
                            viewToggle.current?.focus({ preventScroll: true });
                        setTable(!table);
                    }}
                >
                    <Table2 size={14} aria-hidden="true" />
                    {table ? t('View chart') : t('View data')}
                </button>
            </div>
        </div>
    );
}

/** Circular gauge; `value` is 0-100 or null when nothing is reported. */
export function Ring({
    value,
    size = 56,
    stroke = 6,
    color = 'var(--chart-1)',
    label,
    children,
}: {
    value: number | null;
    size?: number;
    stroke?: number;
    color?: string;
    label: string;
    children?: ReactNode;
}) {
    const formatter = useFormat();
    const r = (size - stroke) / 2;
    const c = 2 * Math.PI * r;
    const v = Math.max(0, Math.min(100, value ?? 0));

    return (
        <span
            className="vz vz-ring"
            role="img"
            aria-label={label}
            style={{ width: size, height: size, ...swatch(color) }}
        >
            <svg width={size} height={size} aria-hidden="true">
                <circle
                    className="vz-track"
                    cx={size / 2}
                    cy={size / 2}
                    r={r}
                    strokeWidth={stroke}
                />
                {v > 0 && (
                    <circle
                        className="vz-arc"
                        cx={size / 2}
                        cy={size / 2}
                        r={r}
                        strokeWidth={stroke}
                        strokeDasharray={c}
                        strokeDashoffset={c * (1 - v / 100)}
                        style={{ '--c': c } as CSSProperties}
                    />
                )}
            </svg>
            <span>
                {children ??
                    (value === null ? '–' : formatter.percent(v / 100))}
            </span>
        </span>
    );
}

/** Part-of-whole bar with 2px gaps; zero segments are left out but stay in the legend. */
export function StackBar({
    label,
    parts,
}: {
    label: string;
    parts: { label: string; value: number; color: string; tone?: 'muted' }[];
}) {
    const formatter = useFormat();
    const total = parts.reduce((s, p) => s + p.value, 0);

    return (
        <div className="vz" style={{ display: 'grid', gap: '0.55rem' }}>
            {total ? (
                <div
                    className="vz-stack"
                    role="img"
                    aria-label={
                        label +
                        ': ' +
                        parts
                            .map(
                                (p) =>
                                    p.label + ' ' + formatter.number(p.value),
                            )
                            .join(', ')
                    }
                >
                    {parts
                        .filter((p) => p.value > 0)
                        .map((p) => (
                            <span
                                key={p.label}
                                data-tone={p.tone}
                                style={{
                                    flexGrow: p.value,
                                    ...swatch(p.color),
                                }}
                                title={
                                    p.label + ' ' + formatter.number(p.value)
                                }
                            >
                                {formatter.number(p.value)}
                            </span>
                        ))}
                </div>
            ) : (
                <div
                    className="vz-empty-bar"
                    role="img"
                    aria-label={label + ': nothing reported'}
                />
            )}
            <Legend
                items={parts.map((p) => ({
                    label: p.label,
                    color: p.color,
                    value:
                        formatter.number(p.value) +
                        (total
                            ? ' · ' + formatter.percent(p.value / total)
                            : ''),
                }))}
            />
        </div>
    );
}

export function SegmentMeter({
    value,
    color = 'var(--chart-1)',
    continuous = false,
}: {
    value: number;
    color?: string;
    continuous?: boolean;
}) {
    if (continuous) {
        return (
            <span
                className="vz vz-segs vz-segs-continuous"
                aria-hidden="true"
                style={swatch(color)}
            >
                <i
                    style={{
                        inlineSize: Math.max(0, Math.min(100, value)) + '%',
                    }}
                />
            </span>
        );
    }
    const on = Math.round(Math.max(0, Math.min(100, value)) / 10);

    return (
        <span className="vz vz-segs" aria-hidden="true" style={swatch(color)}>
            {Array.from({ length: 10 }, (_, i) => (
                <i key={i} data-on={i < on} />
            ))}
        </span>
    );
}

/** Compact KPI: big number, "of total", and a ring for the share. */
export function KpiTile({
    label,
    icon: Icon,
    value,
    total,
    noun,
    href,
    percent,
    ringSize = 50,
    display = 'ring',
    current = false,
    tone,
}: {
    label: string;
    icon: LucideIcon;
    value: number;
    total: number;
    noun: string;
    href: string;
    percent: number;
    /** Ring diameter in px; use a smaller ring when tiles sit in a narrow column. */
    ringSize?: number;
    /** Use a compact horizontal meter when the share belongs beneath the value. */
    display?: 'ring' | 'meter' | 'continuous';
    current?: boolean;
    tone?: 'warning' | 'danger' | 'success' | 'info';
}) {
    const formatter = useFormat();
    const { t } = useT();
    return (
        <Link
            href={href}
            className={
                'vz vz-kpi' + (display !== 'ring' ? ' vz-kpi-linear' : '')
            }
            aria-current={current ? 'page' : undefined}
            title={t(':value of :total :noun', {
                value: formatter.number(value),
                total: formatter.number(total),
                noun,
            })}
        >
            <span>
                <span
                    className={
                        'v-icon-tile is-sm' + (tone ? ' tone-' + tone : '')
                    }
                >
                    <Icon size={15} strokeWidth={1.7} aria-hidden="true" />
                </span>
                {label}
            </span>
            <strong>
                {formatter.number(value)}
                <small>
                    {t('of :total', { total: formatter.number(total) })}
                </small>
            </strong>
            {display !== 'ring' ? (
                <span className="vz-kpi-meter">
                    <SegmentMeter
                        value={percent}
                        continuous={display === 'continuous'}
                        color={tone ? `var(--${tone})` : 'var(--ws)'}
                    />
                    <small>{formatter.percent(percent / 100)}</small>
                </span>
            ) : (
                <Ring
                    value={percent}
                    size={ringSize}
                    stroke={ringSize < 46 ? 4 : 5}
                    color={tone ? `var(--${tone})` : 'var(--ws)'}
                    label={t(':percent of :noun', {
                        percent: formatter.percent(percent / 100),
                        noun,
                    })}
                >
                    <small>{formatter.percent(percent / 100)}</small>
                </Ring>
            )}
        </Link>
    );
}
