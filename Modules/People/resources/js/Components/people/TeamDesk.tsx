import { useFormat, type Formatter } from '@/lib/format';
import { useT } from '@/lib/i18n';
import {
    ChartNoAxesColumn,
    CircleAlert,
    Columns3,
    ListChecks,
    Search,
    UsersRound,
} from 'lucide-react';
import { useState } from 'react';
import { DataTable } from '@/components/design-system/DataTable';
import { TabList } from '@/components/design-system/TabList';
import { Monogram } from './OrgChart';
import { today, type Ctx, type TeamTask } from './people-model';
import { actionIcons } from '@/components/design-system/actionIcons';

type TeamView = 'Assignments' | 'Workload';
const matches = (value: string, term: string) =>
    value
        .normalize('NFKD')
        .replace(/\p{Diacritic}/gu, '')
        .toLowerCase()
        .includes(term);
const dueDate = (formatter: Formatter, date: string) =>
    date ? formatter.date(date) : 'Unscheduled';

export function TeamDesk({ c }: { c: Ctx }) {
    const formatter = useFormat();
    const { t } = useT();
    const translate = t;
    const taskStatus = (value: string) =>
        value === 'Review'
            ? t('Team task: In review')
            : ['To do', 'In progress', 'Blocked', 'Done'].includes(value)
              ? t(value)
              : value;
    const views = [
        ['Assignments', t('Assignments'), ListChecks],
        ['Workload', t('Workload'), ChartNoAxesColumn],
    ] as const;
    const assign = c.canAssignTasks;
    const initial = Number(c.open) || null;
    const [view, setView] = useState<TeamView>('Assignments');
    const [choice, choose] = useState<number | null>(
        c.members.some((m) => m.id === initial) ? initial : null,
    );
    const [status, filter] = useState('Open');
    const [query, search] = useState('');
    const [saving, savingNow] = useState(false);
    const open = c.tasks.filter((t) => t.status !== 'Done');
    const active = assign
        ? c.members
        : c.members.filter((m) => m.id === c.currentMemberId);
    const list = active
        .map((m) => {
            const registered = c.staff.find((e) => e.member_id === m.id);
            const tasks = open.filter((t) => t.assignee === m.id);
            return {
                ...m,
                employee: registered?.id ?? null,
                role: registered?.role ?? 'Team member',
                unit: registered?.unit ?? 'Unassigned',
                count: tasks.length,
                points: tasks.reduce((sum, t) => sum + t.points, 0),
                blocked: 0,
                late: tasks.filter((t) => t.due && t.due < today()).length,
                projects: new Set(tasks.map((t) => t.projectId)).size,
            };
        })
        .sort((a, b) => b.points - a.points || a.name.localeCompare(b.name));
    const selected = list.find((m) => m.id === choice);
    const scope = c.tasks.filter(
        (t) => !selected || selected.id === t.assignee,
    );
    const statuses = scope.filter((t) => t.status !== 'Done');
    const shown = scope
        .filter(
            (t) =>
                status === 'All' ||
                (status === 'Done'
                    ? t.status === 'Done'
                    : t.status !== 'Done' &&
                      (status === 'Open' ||
                          (status === 'Blocked'
                              ? false
                              : !!t.due && t.due < today()))),
        )
        .sort((a, b) => a.due.localeCompare(b.due));
    const peak = Math.max(1, ...list.map((m) => m.points));
    const term = query
        .trim()
        .normalize('NFKD')
        .replace(/\p{Diacritic}/gu, '')
        .toLowerCase();
    const roster = list.filter((m) =>
        matches(m.name + ' ' + m.role + ' ' + m.unit, term),
    );
    const pick = (key: number | null) => {
        choose(key);
        filter('Open');
        setView('Assignments');
    };
    const profile = (member: number | null) => {
        const employee = c.staff.find((e) => e.member_id === member)?.id;
        c.go('people', employee ?? '');
    };
    const assignTo = (task: TeamTask, value: string) => {
        if (!assign || saving || Number(value) === task.assignee) return;
        savingNow(true);
        c.post('/tasks/' + task.id + '/assignee', { member_id: value }, () =>
            savingNow(false),
        );
    };
    const bar = (amount: number) => (
        <span className="td-scale" aria-hidden="true">
            <i style={{ width: (100 * amount) / peak + '%' }} />
        </span>
    );
    const countChip = (label: string, value: number) => (
        <span>
            <b>{value}</b> {label}
        </span>
    );
    return (
        <div className="suite team-desk">
            <div className="suite-head">
                {!assign && (
                    <button
                        className="suite-btn"
                        onClick={() => c.go('people')}
                    >
                        <UsersRound size={16} />
                        {t('People directory')}
                    </button>
                )}
                {assign && (
                    <button className="suite-btn" onClick={() => c.go('board')}>
                        <Columns3 size={16} />
                        {t('Sprint board')}
                    </button>
                )}
            </div>
            <div className={assign ? 'ew-tab-frame' : undefined}>
                {assign && (
                    <TabList
                        id="team-views"
                        label={t('Team view')}
                        attached
                        items={views.map(([id, label, icon]) => ({
                            id,
                            label,
                            icon,
                            panelId: 'team-views-panel',
                        }))}
                        value={view}
                        onChange={setView}
                    />
                )}
                <div
                    id={assign ? 'team-views-panel' : undefined}
                    role={assign ? 'tabpanel' : undefined}
                    aria-labelledby={
                        assign ? 'team-views-tab-' + view : undefined
                    }
                    className={
                        assign ? 'ew-tab-panel td-view-panel' : 'td-view-panel'
                    }
                >
                    {view === 'Workload' ? (
                        <>
                            <div className="suite-head">
                                <h2>Open work across sprints</h2>
                                <div className="td-summary">
                                    {countChip('people', list.length)}
                                    {countChip(
                                        t('open tasks label'),
                                        open.length,
                                    )}
                                    {countChip(t('blocked tasks label'), 0)}
                                </div>
                            </div>
                            <DataTable
                                title="Workload by person"
                                help="Open points estimate the effort still needed. The longest bar is the highest open workload in the current team."
                                rows={list}
                                pageSize={5}
                                columns={[
                                    {
                                        key: 'name',
                                        label: 'Person',
                                        value: (r) => r.name,
                                        render: (r) => (
                                            <button
                                                className="td-text"
                                                onClick={() => pick(r.id)}
                                            >
                                                {r.name}
                                            </button>
                                        ),
                                    },
                                    {
                                        key: 'unit',
                                        label: 'Department',
                                        value: (r) => r.unit,
                                        filter: true,
                                    },
                                    {
                                        key: 'projects',
                                        label: 'Projects',
                                        value: (r) => r.projects,
                                        align: 'right',
                                    },
                                    {
                                        key: 'open',
                                        label: 'Open',
                                        value: (r) => r.count,
                                        align: 'right',
                                    },
                                    {
                                        key: 'points',
                                        label: 'Open points',
                                        value: (r) => r.points,
                                        render: (r) => (
                                            <span className="td-graph">
                                                {bar(r.points)}
                                                <strong>{r.points}</strong>
                                            </span>
                                        ),
                                    },
                                    {
                                        key: 'blocked',
                                        label: 'Blocked',
                                        value: (r) => r.blocked,
                                        align: 'right',
                                    },
                                    {
                                        key: 'late',
                                        label: 'Overdue',
                                        value: (r) => r.late,
                                        align: 'right',
                                    },
                                ]}
                                actions={(r) => [
                                    {
                                        icon: actionIcons.open,
                                        label: 'View assignments',
                                        run: () => pick(r.id),
                                    },
                                    {
                                        icon: actionIcons.profile,
                                        label: 'Open profile',
                                        run: () => profile(r.id),
                                    },
                                    {
                                        icon: actionIcons.open,
                                        label: t('View reporting line'),
                                        run: () =>
                                            c.go(
                                                'organisation',
                                                r.employee ?? '',
                                            ),
                                    },
                                ]}
                            />
                        </>
                    ) : (
                        <div className="td-layout">
                            <aside
                                className="team-roster"
                                aria-label="Team members"
                            >
                                <label className="org-search">
                                    <Search size={15} />
                                    <input
                                        aria-label="Find a team member"
                                        type="search"
                                        placeholder="Find team members"
                                        value={query}
                                        onChange={(e) => search(e.target.value)}
                                    />
                                </label>
                                <div className="td-options">
                                    <button
                                        className="td-option"
                                        aria-pressed={!selected}
                                        onClick={() => {
                                            pick(null);
                                            search('');
                                        }}
                                    >
                                        <UsersRound size={19} />
                                        <strong>{t('Whole team')} </strong>
                                        <small>{list.length}</small>
                                    </button>
                                    {roster.map((m) => (
                                        <button
                                            key={m.id}
                                            className="td-option"
                                            aria-label={
                                                'Show assignments for ' + m.name
                                            }
                                            aria-pressed={m.id === choice}
                                            onClick={() => pick(m.id)}
                                        >
                                            <Monogram name={m.name} />
                                            <span>
                                                <strong>{m.name}</strong>
                                                <small>{m.role}</small>
                                                {bar(m.points)}
                                            </span>
                                            <span
                                                title={
                                                    m.points + ' open points'
                                                }
                                                className="td-total"
                                            >
                                                {m.points}
                                            </span>
                                        </button>
                                    ))}
                                    {!roster.length && (
                                        <p>
                                            {t(
                                                'No matches. Try another name.',
                                            )}{' '}
                                        </p>
                                    )}
                                </div>
                                <small className="td-key">
                                    {t('Open points · highest first')}
                                </small>
                            </aside>
                            <section
                                className="td-panel"
                                aria-label={t('Assignment details')}
                            >
                                <div className="suite-head">
                                    <h2>{t('Assignments')} </h2>
                                    <div className="suite-row td-filters">
                                        <select
                                            aria-label={t('Filter by member')}
                                            className="td-mobile"
                                            value={selected?.id ?? ''}
                                            onChange={(e) =>
                                                pick(
                                                    Number(e.target.value) ||
                                                        null,
                                                )
                                            }
                                        >
                                            <option value="">
                                                {t('Whole team')}{' '}
                                            </option>
                                            {list.map((m) => (
                                                <option key={m.id} value={m.id}>
                                                    {m.name}
                                                </option>
                                            ))}
                                        </select>
                                        <select
                                            aria-label={t('Filter assignments')}
                                            value={status}
                                            onChange={(e) =>
                                                filter(e.target.value)
                                            }
                                        >
                                            {[
                                                'Open',
                                                'Blocked',
                                                'Overdue',
                                                'Done',
                                                'All',
                                            ].map((key) => (
                                                <option key={key} value={key}>
                                                    {key === 'Open'
                                                        ? t('Open assignments')
                                                        : t(key)}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                </div>
                                <div className="td-summary" aria-live="polite">
                                    {selected ? (
                                        <button
                                            className="td-text"
                                            onClick={() => profile(selected.id)}
                                        >
                                            {selected.name}
                                        </button>
                                    ) : (
                                        <strong>{t('Whole team')} </strong>
                                    )}
                                    {countChip(
                                        t('open tasks label'),
                                        statuses.length,
                                    )}
                                    {countChip(
                                        'pts',
                                        statuses.reduce(
                                            (n, t) => n + t.points,
                                            0,
                                        ),
                                    )}
                                    {countChip(t('blocked tasks label'), 0)}
                                </div>
                                <DataTable
                                    key={(selected?.id ?? '') + status}
                                    title={t('Tasks')}
                                    pageSize={5}
                                    rows={shown}
                                    empty={t(
                                        'No matching assignments. Choose another member or status.',
                                    )}
                                    columns={[
                                        {
                                            key: 'task',
                                            label: t('Task'),
                                            value: (t) => t.title,
                                            render: (t) => (
                                                <div className="td-task">
                                                    <button
                                                        className="td-text"
                                                        onClick={() =>
                                                            c.go(
                                                                'board',
                                                                t.projectId,
                                                            )
                                                        }
                                                    >
                                                        {t.title}
                                                    </button>
                                                    <small>
                                                        {t.project} · {t.points}{' '}
                                                        pts
                                                    </small>
                                                </div>
                                            ),
                                        },
                                        {
                                            key: 'status',
                                            label: t('Status'),
                                            value: (t) => t.status,
                                            filter: true,
                                            facetLabel: taskStatus,
                                            render: (task) =>
                                                taskStatus(task.status),
                                        },
                                        {
                                            key: 'due',
                                            label: t('Due'),
                                            value: (t) => t.due,
                                            render: (t) => (
                                                <span
                                                    className={
                                                        t.due &&
                                                        t.due < today() &&
                                                        t.status !== 'Done'
                                                            ? 'td-blocked'
                                                            : ''
                                                    }
                                                >
                                                    {t.due < today() &&
                                                        t.due &&
                                                        t.status !== 'Done' && (
                                                            <CircleAlert
                                                                size={13}
                                                            />
                                                        )}
                                                    {dueDate(formatter, t.due)}
                                                </span>
                                            ),
                                        },
                                        {
                                            key: 'owner',
                                            label: t('Assigned to'),
                                            value: (t) => c.member(t.assignee),
                                            filter: true,
                                            render: (t) => (
                                                <select
                                                    className="td-owner"
                                                    aria-label={translate(
                                                        'Assign :task',
                                                        { task: t.title },
                                                    )}
                                                    value={t.assignee ?? ''}
                                                    disabled={saving || !assign}
                                                    onChange={(e) =>
                                                        assignTo(
                                                            t,
                                                            e.target.value,
                                                        )
                                                    }
                                                >
                                                    {t.assignee === null && (
                                                        <option value="">
                                                            {translate(
                                                                'Unassigned',
                                                            )}
                                                        </option>
                                                    )}
                                                    {c.members.map((m) => (
                                                        <option
                                                            key={m.id}
                                                            value={m.id}
                                                        >
                                                            {m.name}
                                                        </option>
                                                    ))}
                                                </select>
                                            ),
                                        },
                                    ]}
                                    actions={(t) => [
                                        {
                                            icon: actionIcons.board,
                                            label: 'Open sprint board',
                                            run: () =>
                                                c.go('board', t.projectId),
                                        },
                                        {
                                            icon: actionIcons.project,
                                            label: 'Open project',
                                            run: () =>
                                                c.go('projects', t.projectId),
                                        },
                                        {
                                            icon: actionIcons.profile,
                                            label: 'View assignee profile',
                                            run: () => profile(t.assignee),
                                        },
                                    ]}
                                />
                            </section>
                        </div>
                    )}
                </div>
            </div>
        </div>
    );
}
