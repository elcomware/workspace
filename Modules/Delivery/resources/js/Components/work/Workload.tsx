import { useFormat } from '@/lib/format';
import { Panel as SharedPanel } from '@/components/design-system/Panel';
import { day, week, iso, type ViewProps } from './model';
import { date } from '../delivery/desk-model';
export function Workload(p: ViewProps) {
    const formatter = useFormat();
    const first =
        week(Math.min(...p.rows.map((t) => day(t.forecastEnd)))) +
        7 *
            Math.max(
                -5200,
                Math.min(5200, Math.trunc(Number(p.query.get('offset')) || 0)),
            );
    const weeks = Array.from({ length: 6 }, (_, i) => first + 7 * i);
    const people = [...new Set(p.rows.map((t) => t.assignee))];
    const cells = people.map((id) =>
        weeks.map((w) =>
            p.rows
                .filter(
                    (t) =>
                        t.assignee === id &&
                        t.status !== 'Done' &&
                        week(day(t.forecastEnd)) === w,
                )
                .reduce((n, t) => n + t.points, 0),
        ),
    );
    const totals = weeks.map((_, i) =>
        cells.reduce((sum, person) => sum + person[i], 0),
    );
    const limit = p.info.weekly;
    const max = Math.max(1, ...cells.flat());
    return (
        <>
            <SharedPanel className="wk-card wk-scroll">
                <h3>Open points by forecast finish week</h3>
                <div className="wk-load">
                    <strong>Assignee</strong>
                    {weeks.map((w) => (
                        <small key={w}>{date(formatter, iso(w))}</small>
                    ))}
                    {people.map((id, i) => (
                        <div style={{ display: 'contents' }} key={id}>
                            <strong>{p.person(id)}</strong>
                            {cells[i].map((n, j) => (
                                <span
                                    key={weeks[j]}
                                    style={{
                                        background:
                                            'color-mix(in srgb,var(--accent) ' +
                                            (45 * n) / max +
                                            '%,var(--field))',
                                    }}
                                >
                                    {n || '–'}
                                </span>
                            ))}
                        </div>
                    ))}
                    <strong>Committed</strong>
                    {totals.map((n, i) => (
                        <b key={weeks[i]} data-over={!!limit && n > limit}>
                            {n}
                        </b>
                    ))}
                    <strong>Team capacity</strong>
                    {weeks.map((w) => (
                        <b key={w}>{limit ?? '–'}</b>
                    ))}
                </div>
            </SharedPanel>
            <small>
                {limit
                    ? 'Weekly capacity is based on five working days at the team hours and effort per point in the charter.'
                    : 'Approve a charter to set weekly capacity.'}
            </small>
        </>
    );
}
