import { Button } from '@/components/design-system/Button';
import { Panel as SharedPanel } from '@/components/design-system/Panel';
import { InlineText, saveWithUndo } from '@/components/design-system/Controls';
import { useState } from 'react';
import { Chart, StackBar } from '@/components/design-system/charts';
import type { ViewProps } from './model';
export function Sprint(p: ViewProps) {
    const name = p.project.sprint;
    const current = p.info.sprints[name];
    const names = Object.keys(p.info.sprints);
    const [planning, setPlanning] = useState(!current);
    const capacity = current?.capacity ?? (p.info.weekly ?? 0) * 2;
    const points = p.all
        .filter((t) => name && t.sprint === name)
        .reduce((n, t) => n + t.points, 0);
    function change(key: string, next: string, old: string | number) {
        const send = (v: string | number) =>
            p.send('/work/' + p.project.id, {
                iteration: current.id,
                [key]: v,
            });
        void saveWithUndo(
            'Sprint ' + key,
            () => send(next),
            () => send(old),
        );
    }
    return (
        <div className="wk-grid wk-sprint">
            <SharedPanel className="wk-card wk-stack">
                <div className="wk-tools">
                    <h3>{name || 'Sprint planning'}</h3>
                    {p.edit && current && (
                        <Button onClick={() => setPlanning(!planning)}>
                            {planning ? 'Cancel' : 'Plan next sprint'}
                        </Button>
                    )}
                </div>
                {planning && p.edit ? (
                    <form
                        className="v11-fields"
                        onSubmit={async (e) => {
                            e.preventDefault();
                            const f = new FormData(e.currentTarget);
                            if (
                                await p.save({
                                    ...Object.fromEntries(f),
                                    tasks: f.getAll('tasks'),
                                })
                            )
                                setPlanning(false);
                        }}
                    >
                        <label className="v11-field">
                            Name
                            <input name="name" required />
                        </label>
                        <label className="v11-field">
                            Goal
                            <input name="goal" required />
                        </label>
                        <label className="v11-field">
                            Capacity in points
                            <input
                                type="number"
                                name="capacity"
                                min={0}
                                required
                                defaultValue={capacity}
                            />
                        </label>
                        <fieldset className="wk-stack">
                            <legend>Commit tasks</legend>
                            {p.all
                                .filter((t) => t.status !== 'Done')
                                .map((t) => (
                                    <label key={t.id}>
                                        <input
                                            name="tasks"
                                            value={t.id}
                                            type="checkbox"
                                        />{' '}
                                        {t.title} · {t.points} pts
                                    </label>
                                ))}
                        </fieldset>
                        <Button variant="primary" type="submit">
                            Activate sprint
                        </Button>
                    </form>
                ) : current ? (
                    <div className="v11-fields">
                        <div className="v11-field">
                            <span>Goal</span>
                            <InlineText
                                disabled={!p.edit}
                                required
                                label="Goal"
                                value={p.project.sprintGoal}
                                onChange={(v) =>
                                    change('goal', v, p.project.sprintGoal)
                                }
                            />
                        </div>
                        <div className="v11-field">
                            <span>Capacity in points</span>
                            <InlineText
                                disabled={!p.edit}
                                required
                                type="number"
                                label="Capacity"
                                value={String(capacity)}
                                onChange={(v) =>
                                    change('capacity', v, capacity)
                                }
                            />
                        </div>
                        <StackBar
                            label="Sprint commitment"
                            parts={[
                                {
                                    label: 'Committed',
                                    value: Math.min(points, capacity),
                                    color: 'var(--chart-1)',
                                },
                                {
                                    label: 'Available',
                                    value: Math.max(0, capacity - points),
                                    color: 'var(--quiet)',
                                    tone: 'muted',
                                },
                                {
                                    label: 'Over capacity',
                                    value: Math.max(0, points - capacity),
                                    color: 'var(--danger)',
                                },
                            ]}
                        />
                        {current.capacity === undefined && (
                            <small>
                                Estimated from two weeks of charter capacity.
                                Set the points above to override.
                            </small>
                        )}
                        <div className="v11-field">
                            <span>Retrospective</span>
                            <InlineText
                                disabled={!p.edit}
                                multiline
                                label="Retrospective"
                                value={current.notes ?? ''}
                                onChange={(v) =>
                                    change('notes', v, current.notes ?? '')
                                }
                            />
                        </div>
                    </div>
                ) : (
                    <p>No active sprint.</p>
                )}
            </SharedPanel>
            <SharedPanel className="wk-card wk-stack">
                <h3>Velocity · completed points</h3>
                {names.length ? (
                    <Chart
                        kind="bars"
                        label="Sprint velocity"
                        categories={names}
                        ticks={names}
                        unit="pts"
                        series={[
                            {
                                tone: 1,
                                name: 'Delivered',
                                values: names.map((n) =>
                                    p.all
                                        .filter(
                                            (t) =>
                                                t.sprint === n &&
                                                t.status === 'Done',
                                        )
                                        .reduce((s, t) => s + t.points, 0),
                                ),
                            },
                        ]}
                    />
                ) : (
                    <p>No sprints yet.</p>
                )}
                {names
                    .filter((n) => p.info.sprints[n]?.notes && n !== name)
                    .map((n) => (
                        <p key={n}>
                            <strong>{n}</strong> {p.info.sprints[n].notes}
                        </p>
                    ))}
            </SharedPanel>
        </div>
    );
}
