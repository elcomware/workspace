import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { fmtConfidence, fmtDate, fmtNum, type KrCheckin } from './types';

export function KrCheckinSparkline({
    checkins,
    unit,
}: {
    checkins: KrCheckin[];
    unit: string;
}) {
    const formatter = useFormat();
    const { t } = useT();
    if (checkins.length === 0) return null;

    // Sort chronologically for the trend curve.
    const ordered = [...checkins].sort((a, b) => a.date.localeCompare(b.date));
    const latest = ordered[ordered.length - 1];
    const first = ordered[0];
    const vals = ordered.map((c) => c.value);
    const min = Math.min(...vals);
    const max = Math.max(...vals);
    const span = Math.max(0.0001, max - min);

    const W = 260;
    const H = 36;
    const padX = 6;
    const padY = 6;

    const pts = ordered.map((c, idx) => {
        const x =
            ordered.length === 1
                ? W / 2
                : padX + (idx / (ordered.length - 1)) * (W - padX * 2);
        const y =
            ordered.length === 1
                ? H / 2
                : H - padY - ((c.value - min) / span) * (H - padY * 2);
        return { c, x, y };
    });

    const linePath = pts
        .map(
            (p, i) =>
                `${i === 0 ? 'M' : 'L'} ${p.x.toFixed(1)} ${p.y.toFixed(1)}`,
        )
        .join(' ');
    const areaPath =
        pts.length > 1
            ? `${linePath} L ${pts[pts.length - 1].x.toFixed(1)} ${(H - 2).toFixed(1)} L ${pts[0].x.toFixed(1)} ${(H - 2).toFixed(1)} Z`
            : '';

    return (
        <div className="dir-spark-wrap">
            <div className="dir-spark-meta">
                <span>Check-in trend ({ordered.length})</span>
                <span className="dir-num">
                    {fmtDate(formatter, first.date)} →{' '}
                    {fmtDate(formatter, latest.date)}
                </span>
            </div>
            <svg
                className="dir-spark-svg"
                viewBox={`0 0 ${W} ${H}`}
                preserveAspectRatio="none"
                role="img"
                aria-label={`Check-in trend from ${fmtNum(formatter, first.value, unit)} to ${fmtNum(formatter, latest.value, unit)}`}
            >
                {areaPath && (
                    <path
                        d={areaPath}
                        fill="color-mix(in srgb, var(--chart-1) 18%, transparent)"
                    />
                )}
                {pts.length > 1 && (
                    <path
                        d={linePath}
                        fill="none"
                        stroke="var(--chart-1)"
                        strokeWidth="2"
                        strokeLinecap="round"
                        strokeLinejoin="round"
                    />
                )}
                {pts.map(({ c, x, y }) => (
                    <circle
                        key={c.id}
                        cx={x}
                        cy={y}
                        r={c.id === latest.id ? 3.5 : 2.5}
                        fill={
                            c.id === latest.id
                                ? 'var(--accent)'
                                : 'var(--chart-1)'
                        }
                        stroke="var(--surface)"
                        strokeWidth="1"
                    >
                        <title>
                            {fmtDate(formatter, c.date)}:{' '}
                            {fmtNum(formatter, c.value, unit)} ·{' '}
                            {fmtConfidence(formatter, c.confidence, t)} · {c.by}
                            {c.comment ? ` — ${c.comment}` : ''}
                        </title>
                    </circle>
                ))}
            </svg>
            <div className="dir-spark-meta">
                <span>
                    Latest: <b>{fmtNum(formatter, latest.value, unit)}</b> ·{' '}
                    {fmtConfidence(formatter, latest.confidence, t)}
                </span>
                <span>{latest.by}</span>
            </div>
        </div>
    );
}
