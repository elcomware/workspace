import { useFormat } from '@/lib/format';
import { Panel as SharedPanel } from '@/components/design-system/Panel';
import { day, week, iso, type ViewProps } from './model';
import { date } from '../delivery/desk-model';
export function monthStart(p: ViewProps) {
    const selected =
        p.query.get('month') || p.rows.find((t) => !!t.due)?.due || p.today;
    const d = new Date(
        Number.isFinite(day(selected)) ? selected.slice(0, 10) : p.today,
    );
    d.setUTCDate(1);
    return d;
}
export function Calendar(p: ViewProps) {
    const formatter = useFormat();
    const d = monthStart(p);
    const nextMonth =
        Date.UTC(d.getUTCFullYear(), d.getUTCMonth() + 1, 1) / 86400000;
    const first = week(Math.floor(+d / 86400000));
    return (
        <>
            <SharedPanel className="wk-scroll wk-card">
                <div className="wk-calendar">
                    {['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'].map(
                        (n) => (
                            <strong key={n}>{n}</strong>
                        ),
                    )}
                    {Array.from(
                        { length: Math.ceil((nextMonth - first) / 7) * 7 },
                        (_, i) => {
                            const dt = iso(first + i);
                            return (
                                <div
                                    key={dt}
                                    className="wk-track"
                                    data-busy={p.rows.some((t) => t.due === dt)}
                                    data-today={dt === p.today}
                                    data-outside={
                                        first + i < +d / 86400000 ||
                                        first + i >= nextMonth
                                    }
                                >
                                    <small>{date(formatter, dt)}</small>
                                    {p.rows
                                        .filter((t) => t.due === dt)
                                        .map((t) => (
                                            <button
                                                className="wk-link"
                                                key={t.id}
                                                onClick={() => p.open(t.id)}
                                            >
                                                {t.title}
                                            </button>
                                        ))}
                                </div>
                            );
                        },
                    )}
                </div>
            </SharedPanel>
        </>
    );
}
