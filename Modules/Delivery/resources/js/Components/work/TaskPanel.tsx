import { useFormat } from '@/lib/format';
import { Button } from '@/components/design-system/Button';
import { NewTask } from './NewTask';
import { useState, useEffect, useRef } from 'react';
import {
    Combobox,
    InlineText,
    saveWithUndo,
} from '@/components/design-system/Controls';
import { DateField } from '@/components/design-system/DateField';
import { date } from '../delivery/desk-model';
import type { Row, ViewProps } from './model';
import { changeField, TaskOwner, TaskPriority, TaskStatus } from './TaskFields';
import { TaskActivity } from './TaskActivity';

export function TaskPanel(p: ViewProps & { task?: Row }) {
    const t = p.task;
    const panel = useRef<HTMLDivElement>(null);
    useEffect(() => {
        if (window.innerWidth < 1100)
            panel.current?.scrollIntoView({ block: 'start' });
    }, []);
    return (
        <aside className="wk-card wk-stack wk-panel" ref={panel}>
            <header className="wk-tools">
                <strong>{t ? 'Task details' : 'New task'}</strong>
                <Button onClick={() => p.open('')}>Close</Button>
            </header>
            {t ? (
                <>
                    <div className="wk-stack">
                        <InlineText
                            className="wk-title"
                            required
                            label="Task title"
                            disabled={!p.edit}
                            value={t.title}
                            onChange={(v) => changeField(p, t, 'title', v)}
                        />
                        <div className="wk-tools">
                            <TaskStatus p={p} t={t} />
                            <TaskOwner p={p} t={t} />
                            <TaskPriority p={p} t={t} />
                            <div className="wk-tools">
                                <InlineText
                                    required
                                    label="Points"
                                    type="number"
                                    disabled={!p.edit}
                                    value={String(t.points)}
                                    onChange={(v) =>
                                        changeField(p, t, 'points', v)
                                    }
                                />
                                <small>pts</small>
                            </div>
                        </div>
                    </div>
                    <section className="wk-stack">
                        <h3>Details</h3>
                        <InlineText
                            label="Description"
                            placeholder="Add a description"
                            disabled={!p.edit}
                            multiline
                            value={t.description}
                            onChange={(v) =>
                                changeField(p, t, 'description', v)
                            }
                        />
                        <div className="wk-grid">
                            <div className="v11-field">
                                <span>Sprint</span>
                                <InlineText
                                    label="Sprint"
                                    placeholder="Backlog"
                                    disabled={!p.edit}
                                    value={t.sprint}
                                    onChange={(v) =>
                                        changeField(p, t, 'sprint', v)
                                    }
                                />
                            </div>
                            <div className="v11-field">
                                <span>Blocker</span>
                                <InlineText
                                    label="Blocker"
                                    placeholder="None"
                                    disabled={!p.edit}
                                    value={t.blocked}
                                    onChange={(v) =>
                                        changeField(p, t, 'blocked', v)
                                    }
                                />
                            </div>
                        </div>
                    </section>
                    <Schedule p={p} t={t} />
                    <Dependencies p={p} t={t} />
                    <TaskActivity p={p} t={t} />
                </>
            ) : (
                <NewTask p={p} />
            )}
        </aside>
    );
}
function Schedule({ p, t }: { p: ViewProps; t: Row }) {
    const formatter = useFormat();
    const update = (
        next: Record<string, unknown>,
        prev: Record<string, unknown>,
    ) => {
        const send = (fields: Record<string, unknown>) =>
            p.send('/work/' + p.project.id, { task: t.id, ...fields });
        void saveWithUndo(
            'Task schedule',
            () => send(next),
            () => send(prev),
        );
    };
    const dates = { start: t.start, end: t.end };
    return (
        <section className="wk-stack">
            <div className="wk-tools">
                <h3>Schedule</h3>
                <label>
                    <input
                        type="checkbox"
                        disabled={!p.edit || !!t.done}
                        checked={!!t.fixed || !!t.done}
                        onChange={(e) =>
                            update(
                                { fixed: e.target.checked },
                                { fixed: !!t.fixed },
                            )
                        }
                    />{' '}
                    Fixed dates
                </label>
            </div>
            <div className="wk-grid">
                <div className="v11-field">
                    <span>Start</span>
                    <DateField
                        required
                        label="Start"
                        disabled={!p.edit || !!t.fixed}
                        value={t.start}
                        onChange={(v) =>
                            update(
                                { start: v, end: v > t.end ? v : t.end },
                                dates,
                            )
                        }
                    />
                </div>
                <div className="v11-field">
                    <span>Due</span>
                    <DateField
                        required
                        label="Due"
                        disabled={!p.edit || !!t.fixed}
                        value={t.end}
                        onChange={(v) =>
                            update(
                                { start: v < t.start ? v : t.start, end: v },
                                dates,
                            )
                        }
                    />
                </div>
                <div className="v11-field">
                    <span>Phase</span>
                    <Combobox
                        label="Phase"
                        value={t.phase ?? ''}
                        disabled={!p.edit}
                        options={[
                            { value: '', label: 'No phase' },
                            ...Object.entries(p.info.phases).map(
                                ([value, label]) => ({
                                    value,
                                    label,
                                }),
                            ),
                        ]}
                        onChange={(v) =>
                            update({ phase: v }, { phase: t.phase })
                        }
                    />
                </div>
            </div>
            <small>
                Forecast {date(formatter, t.forecastStart)} –{' '}
                {date(formatter, t.forecastEnd, true)} ·{' '}
                {t.slack ? t.slack + ' days float' : 'Critical path'}
            </small>
        </section>
    );
}
function Dependencies({ p, t }: { p: ViewProps; t: Row }) {
    const endpoint = '/tasks/' + t.id + '/dependencies';
    const [pred, setPred] = useState('');
    const types = [
        { value: 'FS', label: 'Finish to start' },
        { value: 'SS', label: 'Start together' },
        { value: 'FF', label: 'Finish together' },
        { value: 'SF', label: 'Start to finish' },
    ];
    const link = (from: number, type: string, lag: number) =>
        p.send(endpoint, {
            predecessor_id: from,
            dependency_type: type,
            lag_days: lag,
        });
    const remove = (from: number) =>
        p.send('/work/' + p.project.id, { task: t.id, unlink: from });
    const successors = p.all.filter((task) => task.after.includes(t.id));
    const candidates = p.all
        .filter((x) => x.id !== t.id && !t.after.includes(x.id))
        .map((x) => ({ value: x.id, label: x.title }));
    return (
        <section className="wk-stack">
            <h3>Dependencies · {t.links.length + successors.length}</h3>
            {successors.length > 0 && (
                <div className="wk-stack">
                    <small>Successors</small>
                    {successors.map((task) => (
                        <button
                            className="wk-link"
                            key={task.id}
                            onClick={() => p.open(task.id)}
                        >
                            {task.title}
                        </button>
                    ))}
                </div>
            )}
            <small>Predecessors</small>
            {t.links.map(({ from, type, lag }) => {
                const revert = () => link(from, type, lag);
                return (
                    <div className="wk-tools" key={from}>
                        <button
                            className="wk-link"
                            onClick={() => p.open(String(from))}
                        >
                            {p.all.find((x) => x.id === String(from))?.title}
                        </button>
                        <Combobox
                            label="Dependency type"
                            value={type}
                            disabled={!p.edit}
                            options={types}
                            onChange={(v) =>
                                saveWithUndo(
                                    'Dependency type',
                                    () => link(from, v, lag),
                                    revert,
                                )
                            }
                        />
                        <InlineText
                            required
                            type="number"
                            label="Lag days"
                            disabled={!p.edit}
                            value={String(lag)}
                            onChange={(v) =>
                                saveWithUndo(
                                    'Lag',
                                    () => link(from, type, Number(v)),
                                    revert,
                                )
                            }
                        />{' '}
                        days
                        {p.edit && (
                            <Button
                                onClick={() =>
                                    saveWithUndo(
                                        'Removed dependency',
                                        () => remove(from),
                                        revert,
                                    )
                                }
                            >
                                Unlink
                            </Button>
                        )}
                    </div>
                );
            })}
            {p.edit && candidates.length > 0 && (
                <form
                    className="wk-tools"
                    onSubmit={(e) => {
                        e.preventDefault();
                        const f = new FormData(e.currentTarget);
                        const type = f.get('type');
                        if (!pred || typeof type !== 'string') return;
                        const id = Number(pred);
                        void saveWithUndo(
                            'Added dependency',
                            () => link(id, type, Number(f.get('lag'))),
                            () => remove(id),
                        );
                        setPred('');
                    }}
                >
                    <Combobox
                        label="Predecessor"
                        placeholder="Find task"
                        value={pred}
                        onChange={setPred}
                        options={candidates}
                    />
                    <Combobox
                        label="Link type"
                        name="type"
                        options={types}
                        defaultValue="FS"
                    />
                    <label className="wk-tools">
                        <input
                            type="number"
                            aria-label="Lag days"
                            name="lag"
                            defaultValue={0}
                            required
                        />{' '}
                        days
                    </label>
                    <Button type="submit" disabled={!pred}>
                        Link
                    </Button>
                </form>
            )}
        </section>
    );
}
