import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { Link } from '@inertiajs/react';
import {
    CalendarDays,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    FolderClosed,
    Kanban,
} from 'lucide-react';
import { useState } from 'react';
import { Legend } from '@/components/design-system/charts';
import {
    formatDay,
    shift,
    work,
    type Panel,
    type Project,
    type Task,
} from './types';

const SPAN = 14;
const tones: Record<string, string> = {
    Backlog: 'var(--quiet)',
    'To do': 'var(--quiet)',
    'In progress': 'var(--chart-1)',
    Review: 'var(--chart-2)',
    Done: 'var(--success)',
};

/** Gantt-style strip: one bar per task from start to due date, coloured by status. */
export function Timeline({
    panel,
    project,
    choose,
    edit,
}: {
    panel: Panel;
    project: Project;
    choose: (id: number) => void;
    edit: (task: Task) => void;
}) {
    const formatter = useFormat();
    const { t: translate } = useT();
    const current = panel.today;
    const board = work(panel.organization.slug, 'delivery', 'board', {
        project: project.id,
    });
    const tasks = panel.portfolio.tasks
        .filter(
            (t): t is Task & { due: string } =>
                t.projectId === project.id &&
                !!t.due &&
                /^\d{4}-\d{2}-\d{2}$/.test(t.due),
        )
        .sort((a, b) => a.due.localeCompare(b.due));
    const [start, setStart] = useState(() => {
        const first = tasks.find((t) => t.due >= current)?.due;
        if (
            !tasks.some(
                (t) =>
                    t.due >= shift(current, -2) &&
                    t.due <= shift(current, SPAN - 3),
            ) &&
            first
        )
            return shift(first, -2);

        return shift(current, -2);
    });
    const dates = Array.from({ length: SPAN }, (_, i) => shift(start, i));
    const end = dates[SPAN - 1];
    const rows = tasks.filter((t) =>
        t.starts && t.starts <= end
            ? t.due >= start
            : t.due >= start && t.due <= end,
    );
    const col = (d: string) =>
        Math.max(
            0,
            Math.min(
                SPAN - 1,
                dates.indexOf(d) === -1
                    ? d < start
                        ? 0
                        : SPAN - 1
                    : dates.indexOf(d),
            ),
        );
    const todayCol = dates.indexOf(current);
    const next = tasks.find((t) => t.due > end);
    const prev = [...tasks].reverse().find((t) => t.due < start);

    return (
        <section
            className="dbx-gantt"
            aria-label={translate('Delivery timeline')}
        >
            <div className="vz-head">
                <label className="dbx-pick">
                    <FolderClosed size={15} aria-hidden="true" />
                    <select
                        aria-label={translate('Timeline project')}
                        value={project.id}
                        onChange={(e) => choose(Number(e.target.value))}
                    >
                        {panel.portfolio.projects.map((p) => (
                            <option value={p.id} key={p.id}>
                                {p.name}
                            </option>
                        ))}
                    </select>
                    <ChevronDown size={14} aria-hidden="true" />
                </label>
                <div className="vz-seg dbx-nav">
                    <button
                        type="button"
                        aria-label={translate('Previous seven days')}
                        onClick={() => setStart(shift(start, -7))}
                    >
                        <ChevronLeft size={15} />
                    </button>
                    <button
                        type="button"
                        onClick={() => setStart(shift(current, -2))}
                        title={translate('Return to today')}
                        aria-label={translate('Start with today')}
                    >
                        <CalendarDays size={14} />
                        <span aria-live="polite">
                            {formatDay(formatter, start)} –{' '}
                            {formatDay(formatter, end)}
                        </span>
                    </button>
                    <button
                        type="button"
                        aria-label={translate('Next seven days')}
                        onClick={() => setStart(shift(start, 7))}
                    >
                        <ChevronRight size={15} />
                    </button>
                </div>
            </div>
            <div
                className="dbx-grid"
                style={{ '--n': SPAN } as React.CSSProperties}
            >
                <div className="dbx-days" aria-hidden="true">
                    {dates.map((d) => (
                        <time
                            key={d}
                            dateTime={d}
                            data-now={d === current}
                            data-weekend={[0, 6].includes(
                                new Date(d + 'T12:00Z').getUTCDay(),
                            )}
                        >
                            <span>{formatter.weekday(d)}</span>
                            {d.slice(-2)}
                        </time>
                    ))}
                </div>
                <div
                    className="dbx-lanes"
                    style={{
                        minHeight: Math.max(3, rows.length) * 2.15 + 'rem',
                    }}
                >
                    {dates.map((d) => (
                        <i
                            key={d}
                            data-now={d === current}
                            data-weekend={[0, 6].includes(
                                new Date(d + 'T12:00Z').getUTCDay(),
                            )}
                        />
                    ))}
                    {todayCol >= 0 && (
                        <b
                            className="dbx-today"
                            style={{
                                insetInlineStart:
                                    ((todayCol + 0.5) / SPAN) * 100 + '%',
                            }}
                            aria-hidden="true"
                        >
                            {translate('Today')}
                        </b>
                    )}
                    {rows.map((t, r) => {
                        const a = col(
                            t.starts && t.starts < t.due ? t.starts : t.due,
                        );
                        const z = col(t.due);
                        const left = a / SPAN;
                        const wide = (z - a + 1) / SPAN;
                        const flip = left + wide > 0.62;
                        const info = [
                            t.title,
                            t.assigneeName ?? translate('Unassigned'),
                            translate(t.status),
                            translate('due :date', {
                                date: formatDay(formatter, t.due),
                            }),
                            formatter.number(t.points) + ' ' + translate('pts'),
                        ].join(' · ');

                        return (
                            <button
                                key={t.id}
                                type="button"
                                className="dbx-bar"
                                data-flip={flip}
                                title={info}
                                aria-label={translate('Edit :task', {
                                    task: info,
                                })}
                                onClick={() => edit(t)}
                                style={
                                    {
                                        top: `calc(${((r + 0.5) / rows.length) * 100}% - 0.825rem)`,
                                        insetInlineStart: left * 100 + '%',
                                        width: wide * 100 + '%',
                                        '--sw': tones[t.status],
                                    } as React.CSSProperties
                                }
                            >
                                <span
                                    className="dbx-fill"
                                    data-done={t.status === 'Done'}
                                    data-late={
                                        t.status !== 'Done' && t.due < current
                                    }
                                >
                                    {t.points}
                                </span>
                                <span className="dbx-name">{t.title}</span>
                            </button>
                        );
                    })}
                    {!rows.length && (
                        <div className="dbx-blank">
                            <p>{translate('No tasks due in this range.')}</p>
                            {next && (
                                <button
                                    type="button"
                                    className="vz-link"
                                    onClick={() =>
                                        setStart(shift(next.due, -2))
                                    }
                                >
                                    {translate('Next: :task', {
                                        task: next.title,
                                    })}{' '}
                                    · {formatDay(formatter, next.due)}
                                </button>
                            )}
                            {!next && prev && (
                                <button
                                    type="button"
                                    className="vz-link"
                                    onClick={() =>
                                        setStart(shift(prev.due, -SPAN + 3))
                                    }
                                >
                                    {translate('Latest: :task', {
                                        task: prev.title,
                                    })}{' '}
                                    · {formatDay(formatter, prev.due)}
                                </button>
                            )}
                            {!next && !prev && (
                                <Link href={board}>
                                    {translate('View sprint board')}
                                </Link>
                            )}
                        </div>
                    )}
                </div>
            </div>
            <div className="vz-head">
                <Legend
                    items={[
                        { label: translate('Planned'), color: 'var(--quiet)' },
                        {
                            label: translate('In progress'),
                            color: 'var(--chart-1)',
                        },
                        { label: translate('Review'), color: 'var(--chart-2)' },
                        { label: translate('Done'), color: 'var(--success)' },
                    ]}
                />
                <Link href={board} className="vz-link">
                    <Kanban size={14} aria-hidden="true" />
                    {translate('Sprint board')}
                </Link>
            </div>
        </section>
    );
}
