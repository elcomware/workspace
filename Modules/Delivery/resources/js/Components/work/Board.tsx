import { useFormat } from '@/lib/format';
import { useState } from 'react';
import { usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    ChevronRight,
    Ellipsis,
    Plus,
    CalendarDays,
} from 'lucide-react';
import { Button } from '@/components/design-system/Button';
import { Panel } from '@/components/design-system/Panel';
import { PersonAvatar } from '@/components/design-system/PersonAvatar';
import { useBoardCards } from '@/components/design-system/BoardCards';
import { InlineText, saveWithUndo } from '@/components/design-system/Controls';
import { date, lanes, isLate } from '../delivery/desk-model';
import { groups, type ViewProps, type Row } from './model';
import type { Lane } from '../delivery/types';
import './board.css';

export function Board(p: ViewProps) {
    const formatter = useFormat();
    const { project, today, query } = p;
    const [search, find] = useState(query.get('find') || '');
    const [local, show] = useState<Row[] | null>(null);
    const [fold, toggle] = useState<string[]>([]);
    const [menu, choose] = useState('');
    const [adding, add] = useState('');
    const tasks = local ?? p.rows;
    const sprint = p.all.filter((t) => t.sprint === project.sprint);
    const total = sprint.reduce((n, t) => n + t.points, 0);
    const done = sprint.reduce(
        (n, t) => n + (t.status === 'Done' ? t.points : 0),
        0,
    );
    const filters: Record<string, (t: Row) => boolean> = {
        All: () => true,
        Blocked: (t) => !!t.blocked,
        Overdue: (t) => isLate(t, today),
        Unassigned: (t) => !t.assignee,
        'In review': (t) => t.status === 'Review',
    };
    const quick = query.get('quick') || 'All';
    const visible = tasks.filter(
        (t) =>
            (filters[quick] ?? filters.All)(t) &&
            t.title.toLowerCase().includes(search.toLowerCase()),
    );
    const cards = useBoardCards(
        'project-' + project.id,
        String((usePage().props.auth as { user?: { id: number } })?.user?.id),
        visible,
    );
    const sections = query.get('group')
        ? groups({ ...p, rows: visible })
        : [['', visible] as [string, Row[]]];
    function move(id: string, lane: Lane, before?: string) {
        const task = tasks.find((t) => t.id === id);
        if (!task || local || !p.edit || id === before) return;
        const old = p.all.filter((t) => t.status === task.status);
        const previous = old[old.indexOf(task) + 1]?.id;
        const next = tasks.filter((t) => t !== task);
        next.splice(
            before ? next.findIndex((t) => t.id === before) : next.length,
            0,
            { ...task, status: lane },
        );
        const apply = async (status: Lane, target?: string) => {
            try {
                return await p.send('/work/' + project.id, {
                    task: id,
                    patch: { lane: status },
                    before: target || null,
                });
            } finally {
                show(null);
            }
        };
        show(next);
        void saveWithUndo(
            'Task moved',
            () => apply(lane, before),
            () => apply(task.status, previous),
        );
    }
    return (
        <>
            <Panel className="kb-sprint">
                <div className="v-line">
                    <strong>{project.sprint || 'No active sprint'}</strong>
                    <progress max={total || 1} value={done} />
                    <small>
                        {done} of {total} points delivered
                    </small>
                    <span>{project.sprintGoal}</span>
                    {p.edit && (
                        <Button
                            size="sm"
                            onClick={() => p.set('layout', 'sprint')}
                        >
                            Plan sprint
                        </Button>
                    )}
                </div>
            </Panel>
            <div className="kb-filters">
                <input
                    type="search"
                    aria-label="Find a task"
                    placeholder="Find a task"
                    value={search}
                    onChange={(e) => find(e.target.value)}
                    onBlur={() => {
                        if (search !== (query.get('find') || ''))
                            p.set('find', search);
                    }}
                />
                {Object.entries(filters).map(([k, test]) => (
                    <Button
                        key={k}
                        variant="ghost"
                        size="sm"
                        aria-pressed={k === quick}
                        onClick={() => p.set('quick', k === 'All' ? '' : k)}
                    >
                        {k} <small>{tasks.filter(test).length}</small>
                    </Button>
                ))}
                <div className="v-line">
                    {p.members
                        .filter((m) => p.all.some((t) => t.assignee === m.id))
                        .map((m) => (
                            <button
                                key={m.id}
                                aria-label={'Filter by ' + m.name}
                                aria-pressed={query.get('owner') === m.id}
                                onClick={() =>
                                    p.set(
                                        'owner',
                                        query.get('owner') === m.id ? '' : m.id,
                                    )
                                }
                            >
                                <PersonAvatar id={m.id} name={m.name} />
                            </button>
                        ))}
                </div>
                {cards.switcher}
            </div>
            {sections.length === 0 && <p>No tasks match these filters.</p>}
            {sections.map(([heading, items]) => (
                <div className="wk-stack" key={heading}>
                    {heading && <strong>{heading}</strong>}
                    <div
                        className="kb-grid"
                        style={{
                            gridTemplateColumns: lanes
                                .map((l) =>
                                    fold.includes(l)
                                        ? '38px'
                                        : 'minmax(133px,1fr)',
                                )
                                .join(' '),
                        }}
                    >
                        {lanes.map((lane, index) => {
                            const list = items.filter((t) => t.status === lane);
                            const limit = p.info.limits[project.lanes[lane]];
                            const key = heading + lane;
                            if (fold.includes(lane))
                                return (
                                    <Button
                                        key={lane}
                                        className="kb-fold"
                                        onClick={() =>
                                            toggle(
                                                fold.filter((f) => f !== lane),
                                            )
                                        }
                                    >
                                        {lane} · {list.length}
                                    </Button>
                                );
                            return (
                                <section
                                    className="kb-lane"
                                    key={lane}
                                    onDragOver={(e) => e.preventDefault()}
                                    onDrop={(e) => {
                                        e.preventDefault();
                                        move(
                                            e.dataTransfer.getData(
                                                'application/task',
                                            ),
                                            lane,
                                        );
                                    }}
                                >
                                    <div className="kb-heading">
                                        <button
                                            onClick={() =>
                                                toggle([...fold, lane])
                                            }
                                            title={'Collapse ' + lane}
                                        >
                                            {lane}
                                        </button>
                                        <small
                                            className={
                                                limit && list.length > limit
                                                    ? 'kb-warning'
                                                    : ''
                                            }
                                        >
                                            {list.length}
                                            {limit ? ' / ' + limit : ''}
                                        </small>
                                        {p.edit && (
                                            <Button
                                                size="sm"
                                                variant="icon"
                                                aria-label={lane + ' options'}
                                                onClick={() =>
                                                    choose(
                                                        menu === key ? '' : key,
                                                    )
                                                }
                                            >
                                                <Ellipsis size={15} />
                                            </Button>
                                        )}
                                    </div>
                                    {menu === key && (
                                        <label>
                                            Work in progress limit
                                            <InlineText
                                                label={lane + ' limit'}
                                                type="number"
                                                value={String(limit ?? '')}
                                                placeholder="No limit"
                                                onChange={(v) =>
                                                    saveWithUndo(
                                                        'Limit changed',
                                                        () =>
                                                            p.save({
                                                                lane,
                                                                limit: v,
                                                            }),
                                                        () =>
                                                            p.save({
                                                                lane,
                                                                limit,
                                                            }),
                                                    )
                                                }
                                            />
                                        </label>
                                    )}
                                    {limit && list.length > limit ? (
                                        <small className="kb-warning">
                                            Over capacity
                                        </small>
                                    ) : null}
                                    {list.map((t, i) => (
                                        <Panel
                                            className="kb-task"
                                            key={t.id}
                                            draggable={p.edit}
                                            onDragStart={(e) =>
                                                e.dataTransfer.setData(
                                                    'application/task',
                                                    t.id,
                                                )
                                            }
                                            onDrop={(e) => {
                                                e.preventDefault();
                                                e.stopPropagation();
                                                const rect =
                                                    e.currentTarget.getBoundingClientRect();
                                                move(
                                                    e.dataTransfer.getData(
                                                        'application/task',
                                                    ),
                                                    lane,
                                                    e.clientY >
                                                        rect.top +
                                                            rect.height / 2
                                                        ? list[i + 1]?.id
                                                        : t.id,
                                                );
                                            }}
                                        >
                                            <div className="kb-title">
                                                <button
                                                    title={
                                                        p.edit
                                                            ? 'Move with Alt + arrow keys'
                                                            : t.title
                                                    }
                                                    aria-keyshortcuts="Alt+ArrowUp Alt+ArrowDown Alt+ArrowLeft Alt+ArrowRight"
                                                    onKeyDown={(e) => {
                                                        if (
                                                            !p.edit ||
                                                            !e.altKey ||
                                                            !e.key.startsWith(
                                                                'Arrow',
                                                            )
                                                        )
                                                            return;
                                                        e.preventDefault();
                                                        if (
                                                            e.key ===
                                                                'ArrowUp' &&
                                                            i
                                                        )
                                                            move(
                                                                t.id,
                                                                lane,
                                                                list[i - 1].id,
                                                            );
                                                        if (
                                                            e.key ===
                                                                'ArrowDown' &&
                                                            i < list.length - 1
                                                        )
                                                            move(
                                                                t.id,
                                                                lane,
                                                                list[i + 2]?.id,
                                                            );
                                                        if (
                                                            e.key ===
                                                                'ArrowLeft' &&
                                                            index
                                                        )
                                                            move(
                                                                t.id,
                                                                lanes[
                                                                    index - 1
                                                                ],
                                                            );
                                                        if (
                                                            e.key ===
                                                                'ArrowRight' &&
                                                            lanes[index + 1]
                                                        )
                                                            move(
                                                                t.id,
                                                                lanes[
                                                                    index + 1
                                                                ],
                                                            );
                                                    }}
                                                    onClick={() => p.open(t.id)}
                                                >
                                                    {t.title}
                                                </button>
                                                {cards.toggle(t.id, t.title)}
                                            </div>
                                            {t.blocked && (
                                                <small className="kb-warning">
                                                    <AlertTriangle size={13} />{' '}
                                                    Blocked
                                                </small>
                                            )}
                                            {cards.isOpen(t.id) && (
                                                <div>
                                                    <p>
                                                        {t.description ||
                                                            'No description yet'}
                                                    </p>
                                                    {!!t.checklist?.length && (
                                                        <small>
                                                            {
                                                                t.checklist.filter(
                                                                    (x) =>
                                                                        x.done,
                                                                ).length
                                                            }{' '}
                                                            of{' '}
                                                            {t.checklist.length}{' '}
                                                            steps complete
                                                        </small>
                                                    )}
                                                    {t.blocked && (
                                                        <p>{t.blocked}</p>
                                                    )}
                                                </div>
                                            )}
                                            <div className="kb-foot">
                                                <i
                                                    data-level={t.priority}
                                                    title={
                                                        t.priority + ' priority'
                                                    }
                                                />
                                                {t.points}{' '}
                                                {t.points === 1 ? 'pt' : 'pts'}{' '}
                                                {t.due && (
                                                    <span
                                                        className={
                                                            isLate(t, today)
                                                                ? 'kb-warning'
                                                                : ''
                                                        }
                                                        title={date(
                                                            formatter,
                                                            t.due,
                                                        )}
                                                    >
                                                        <CalendarDays
                                                            size={12}
                                                        />
                                                        {date(
                                                            formatter,
                                                            t.due,
                                                        ).replace(
                                                            /\s\d{4}$/,
                                                            '',
                                                        )}
                                                    </span>
                                                )}
                                                <PersonAvatar
                                                    id={t.assignee}
                                                    name={p.person(t.assignee)}
                                                    size={22}
                                                />
                                            </div>
                                        </Panel>
                                    ))}
                                    {p.edit &&
                                        (adding === key ? (
                                            <form
                                                onSubmit={async (e) => {
                                                    e.preventDefault();
                                                    const title = new FormData(
                                                        e.currentTarget,
                                                    ).get('title');
                                                    if (
                                                        await p.post(
                                                            '/desk/projects/' +
                                                                project.id +
                                                                '/tasks',
                                                            {
                                                                title,
                                                                lane,
                                                                priority:
                                                                    'Medium',
                                                                points: 1,
                                                                sprint: project.sprint,
                                                                assignee_id:
                                                                    query.get(
                                                                        'owner',
                                                                    ),
                                                            },
                                                        )
                                                    )
                                                        add('');
                                                }}
                                            >
                                                <input
                                                    name="title"
                                                    aria-label={
                                                        'Title in ' + lane
                                                    }
                                                    required
                                                    autoFocus
                                                    onKeyDown={(e) => {
                                                        if (e.key === 'Escape')
                                                            add('');
                                                    }}
                                                />
                                                <Button type="submit" size="sm">
                                                    <ChevronRight size={14} />
                                                    Add
                                                </Button>
                                            </form>
                                        ) : (
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                onClick={() => add(key)}
                                            >
                                                <Plus size={14} />
                                                Add task
                                            </Button>
                                        ))}
                                </section>
                            );
                        })}
                    </div>
                </div>
            ))}
        </>
    );
}
