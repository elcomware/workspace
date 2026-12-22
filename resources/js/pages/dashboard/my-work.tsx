import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { Link } from '@inertiajs/react';
import {
    CalendarDays,
    ChevronRight,
    Folder,
    Plus,
    UserRound,
} from 'lucide-react';
import { useState } from 'react';
import { moveTask, TaskEditor, type TaskModal } from './task-editor';
import { initials, work, type Lane, type WorkPanel, type Task } from './types';

const lanes: Lane[] = ['Backlog', 'To do', 'In progress', 'Review', 'Done'];
const priorities = ['Low', 'Medium', 'High'];
const taskTones = ['', '', 'dl-blue', 'dl-warm', 'dl-green'];

function Person({ name }: { name?: string }) {
    const { t } = useT();
    return (
        <span className="dl-inline">
            <span className="dl-avatar" aria-hidden="true">
                {name ? initials(name) : <UserRound size={15} />}
            </span>
            <span>{name ?? t('Unassigned')}</span>
        </span>
    );
}

function Progress({ tasks }: { tasks: Task[] }) {
    const { t } = useT();
    const formatter = useFormat();
    const done = tasks.filter((t) => t.status === 'Done').length;

    return (
        <div className="dl-progress">
            <div aria-hidden="true">
                <i
                    style={{
                        width:
                            (tasks.length ? (100 * done) / tasks.length : 0) +
                            '%',
                    }}
                />
            </div>
            <small>
                {t(':done of :total done', {
                    done: formatter.number(done),
                    total: formatter.number(tasks.length),
                })}
            </small>
        </div>
    );
}

function Empty({
    title,
    children,
}: {
    title: string;
    children?: React.ReactNode;
}) {
    return (
        <div className="dl-empty">
            <Folder size={25} />
            <h3>{title}</h3>
            {children}
        </div>
    );
}

export function StatusControl({
    panel,
    task,
}: {
    panel: WorkPanel;
    task: Task;
}) {
    const [saving, setSaving] = useState(false);
    const { t } = useT();
    const available = new Set(
        panel.portfolio.projects
            .find((p) => p.id === task.projectId)
            ?.lanes.map((l) => l.status),
    );

    return (
        <select
            className={
                'dl-task-status ' + taskTones[lanes.indexOf(task.status)]
            }
            aria-label={t('Status of :task', { task: task.title })}
            value={task.status}
            disabled={saving}
            onChange={async (e) => {
                setSaving(true);
                await moveTask(panel, task, e.target.value);
                setSaving(false);
            }}
        >
            {lanes.map((s) => (
                <option
                    key={s}
                    value={s}
                    disabled={s !== task.status && !available.has(s)}
                >
                    {t(s)}
                </option>
            ))}
        </select>
    );
}

const isLate = (t: Task, today: string) =>
    t.status !== 'Done' && !!t.due && t.due < today;

function TaskDate({ task, today }: { task: Task; today: string }) {
    const formatter = useFormat();
    const { t } = useT();
    return (
        <span
            className={
                'dl-inline dl-meta ' + (isLate(task, today) ? 'dl-late' : '')
            }
        >
            <CalendarDays size={14} />
            <span>
                {isLate(task, today) && <strong>{t('Overdue')} </strong>}
                {task.due
                    ? formatter.dateShort(task.due.slice(0, 10))
                    : t('No due date')}
            </span>
        </span>
    );
}

function TaskList({
    panel,
    tasks,
    show,
}: {
    panel: WorkPanel;
    tasks: Task[];
    show: (m: TaskModal) => void;
}) {
    const { t } = useT();
    return (
        <div className="dl-panel">
            {tasks.map((t) => {
                const p = panel.portfolio.projects.find(
                    (p) => p.id === t.projectId,
                );
                if (!p) return null;

                return (
                    <div key={t.id} className="dl-task-row">
                        <div className="dl-stack-sm">
                            <button
                                className="dl-task-link"
                                onClick={() => show({ project: p, task: t })}
                            >
                                {t.title}
                            </button>
                            <Link
                                className="dl-link"
                                href={work(
                                    panel.organization.slug,
                                    'delivery',
                                    'board',
                                    { project: p.id },
                                )}
                            >
                                {p.name}
                                <ChevronRight size={14} />
                            </Link>
                        </div>
                        <TaskDate task={t} today={panel.today} />
                        <StatusControl panel={panel} task={t} />
                    </div>
                );
            })}
            {!tasks.length && (
                <Empty title={t('No tasks here yet')}>
                    <p>{t('Try a different filter or create a task.')}</p>
                </Empty>
            )}
        </div>
    );
}

/** The prototype's Delivery "My work" view: the member's assignments across projects. */
export function MyWork({ panel, focus }: { panel: WorkPanel; focus?: number }) {
    const { me, portfolio, today } = panel;
    const { t } = useT();
    const [scope, setScope] = useState('Open');
    const [projectId, setProjectId] = useState('');
    const focused = portfolio.tasks.find(
        (t) => t.id === focus && t.assigneeMemberId === me.memberId,
    );
    const [modal, setModal] = useState<TaskModal | undefined>(() => {
        const project =
            focused &&
            portfolio.projects.find((p) => p.id === focused.projectId);

        return focused && project ? { project, task: focused } : undefined;
    });
    const owned = portfolio.tasks.filter(
        (t) =>
            me.memberId !== null &&
            t.assigneeMemberId === me.memberId &&
            (!projectId || t.projectId === Number(projectId)),
    );
    const open = owned.filter((t) => t.status !== 'Done');
    const urgency = (t: Task) =>
        t.status === 'Done'
            ? 5
            : isLate(t, today)
              ? 1
              : t.status === 'Review'
                ? 2
                : !t.assigneeMemberId
                  ? 3
                  : 4;
    const byUrgency = (a: Task, b: Task) =>
        urgency(a) - urgency(b) ||
        (a.due || '9999').localeCompare(b.due || '9999') ||
        priorities.indexOf(b.priority) - priorities.indexOf(a.priority);
    const queues = [
        { name: 'Open', tasks: open },
        { name: 'Blocked', tasks: [] as Task[] },
        { name: 'Overdue', tasks: open.filter((t) => isLate(t, today)) },
        { name: 'Done', tasks: owned.filter((t) => t.status === 'Done') },
    ];
    const tasks = [
        ...(queues.find((q) => q.name === scope)?.tasks ?? open),
    ].sort(byUrgency);
    const current = portfolio.projects.find((p) => p.id === Number(projectId));

    return (
        <div className="dl">
            <div className="dl-head dl-work-head">
                <div className="dl-stack-sm">
                    <div className="dl-owner">
                        <Person name={me.name} />
                        <Progress tasks={owned} />
                    </div>
                </div>
                <div className="dl-toolbar">
                    <div
                        className="dl-switch"
                        role="group"
                        aria-label={t('Assignment filters')}
                    >
                        {queues.map((q) => (
                            <button
                                aria-pressed={scope === q.name}
                                key={q.name}
                                onClick={() => setScope(q.name)}
                            >
                                {t(q.name === 'Open' ? 'Open status' : q.name)}
                                <span>{q.tasks.length}</span>
                            </button>
                        ))}
                    </div>
                    <select
                        aria-label={t('Project')}
                        value={projectId}
                        onChange={(e) => setProjectId(e.target.value)}
                    >
                        <option value="">{t('All projects')}</option>
                        {portfolio.projects.map((p) => (
                            <option key={p.id} value={p.id}>
                                {p.name}
                            </option>
                        ))}
                    </select>
                </div>
                <Link
                    className="dl-btn"
                    href={
                        '/work/' +
                        panel.organization.slug +
                        '/strategy/contributions'
                    }
                >
                    {t('My objectives')}
                </Link>
                {current ? (
                    <button
                        className="dl-btn dl-main"
                        onClick={() => setModal({ project: current })}
                    >
                        <Plus size={17} />
                        {t('New task')}
                    </button>
                ) : (
                    <Link
                        className="dl-btn"
                        href={work(panel.organization.slug, 'delivery')}
                    >
                        <Folder size={16} />
                        {t('Browse projects')}
                    </Link>
                )}
            </div>
            <TaskList panel={panel} tasks={tasks} show={setModal} />
            {modal && (
                <TaskEditor
                    panel={panel}
                    modal={modal}
                    close={() => setModal(undefined)}
                />
            )}
        </div>
    );
}
