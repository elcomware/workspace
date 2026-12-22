import { useFormat, type Formatter } from '@/lib/format';
import {
    ArrowLeft,
    Check,
    Circle,
    CircleAlert,
    CircleCheck,
    ClipboardCheck,
    Clock,
    Pencil,
    Plus,
    UserRound,
} from 'lucide-react';
import { useState } from 'react';
import { DataTable } from '@/components/v11/DataTable';
import { field } from '@/lib/form';
import { HelpTip } from '@/components/v11/HelpTip';
import {
    today,
    type Ctx,
    type OnboardingPlan as Plan,
    type OnboardingTask as Task,
} from './people-model';
import { actionIcons } from '@/components/v11/actionIcons';

type Props = { c: Ctx; employee: number | null };
const progress = (plan: Plan) =>
    plan.tasks.filter((t) => t.status === 'Done').length;
const overdue = (t: Task) => t.status !== 'Done' && t.due < today();
const date = (formatter: Formatter, value: string) => formatter.date(value);
const open = (c: Ctx, employee: number | null = null) =>
    c.go('onboarding', employee ?? '');
const assigned = (c: Ctx, plan: Plan) =>
    plan.tasks.filter(
        (t) => t.status !== 'Done' && t.assignee === c.currentMemberId,
    ).length;
const hasFullPlanAccess = (c: Ctx, plan: Plan) =>
    c.hr ||
    plan.owner === c.currentMemberId ||
    (c.currentEmployeeId !== null &&
        (plan.employee === c.currentEmployeeId ||
            c.staff.find((m) => m.id === plan.employee)?.manager ===
                c.currentEmployeeId));
const stateName = (plan: Plan) =>
    plan.tasks.length > 0 && plan.tasks.every((t) => t.status === 'Done')
        ? 'Complete'
        : plan.tasks.some((t) => t.status === 'Blocked')
          ? 'Blocked'
          : plan.tasks.some(overdue)
            ? 'Overdue'
            : plan.starts > today()
              ? 'Preparing'
              : 'In progress';

export function OwnerPicker({
    c,
    employee,
    owner,
}: {
    c: Ctx;
    employee: number | null;
    owner?: number;
}) {
    const seat = c.staff.find((e) => e.id === employee)?.member_id ?? null;
    const fallback = c.members.find((m) => m.id !== seat)?.id ?? '';
    return (
        <label>
            Onboarding owner
            <select name="owner" required defaultValue={owner ?? fallback}>
                <option value="">Choose an owner</option>
                {c.members
                    .filter((m) => m.id !== seat)
                    .map((m) => (
                        <option key={m.id} value={m.id}>
                            {m.name}
                        </option>
                    ))}
            </select>
        </label>
    );
}

function Bar({ plan }: { plan: Plan }) {
    const done = progress(plan);
    return (
        <div className="ob-progress">
            <progress
                value={done}
                max={plan.tasks.length}
                aria-label="Milestones complete"
            />
            <span>
                {done} / {plan.tasks.length}
            </span>
        </div>
    );
}

export function OnboardingSummary({
    c,
    employee,
}: {
    c: Ctx;
    employee: number;
}) {
    const plan = c.onboarding.find((r) => r.employee === employee);
    if (!plan && !c.hr) return null;
    return (
        <section
            className="suite-card ob-summary"
            aria-label="Onboarding summary"
        >
            <div className="suite-head">
                <div className="suite-row">
                    <ClipboardCheck size={19} />
                    <h3>Onboarding</h3>
                    {plan && (
                        <span className="suite-pill">
                            {hasFullPlanAccess(c, plan)
                                ? stateName(plan)
                                : 'Your assignments'}
                        </span>
                    )}
                </div>
                {plan && <strong>Owner · {c.member(plan.owner)}</strong>}
                {plan && <Bar plan={plan} />}
                <button className="suite-btn" onClick={() => open(c, employee)}>
                    {plan ? 'View onboarding' : 'Start onboarding'}
                </button>
            </div>
        </section>
    );
}

function PlanForm({
    c,
    employee,
    plan,
    cancel,
}: Props & { plan?: Plan; cancel: () => void }) {
    const [selected, choose] = useState<number | null>(employee);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const available = c.staff.filter(
        (m) => !c.onboarding.some((r) => r.employee === m.id),
    );
    const starter = c.staff.find((m) => m.id === selected);
    const starts =
        plan?.starts ??
        c.contracts.find((x) => x.employee === selected)?.starts ??
        today();
    return (
        <section className="suite-card ob-form">
            <div className="suite-row">
                <h2>{plan ? 'Edit onboarding' : 'Start onboarding'}</h2>
                <HelpTip label="Onboarding responsibilities">
                    The owner coordinates the whole plan. A new plan includes
                    six milestones from preparation to the first-month check-in.
                    You can adjust each assignment and date. Changing this start
                    date moves unfinished milestones by the same number of days.
                    Contract dates stay unchanged.
                </HelpTip>
            </div>
            <form
                className="suite-form"
                onSubmit={(event) => {
                    event.preventDefault();
                    if (!starter || busy) return;
                    const f = new FormData(event.currentTarget);
                    const owner = field(f, 'owner');
                    const start = field(f, 'starts');
                    if (!owner || Number(owner) === starter.member_id)
                        return setError(
                            'Choose a different member to oversee onboarding.',
                        );
                    setBusy(true);
                    const done = (ok: boolean, message: string) => {
                        setBusy(false);
                        setError(ok ? '' : message);
                        if (ok && plan) cancel();
                    };
                    if (plan)
                        c.post(
                            '/onboarding/' + plan.id,
                            {
                                owner_id: owner,
                                starts: start,
                                transfer: f.has('transfer'),
                            },
                            done,
                        );
                    else
                        c.post(
                            '/onboarding',
                            {
                                employee_id: starter.id,
                                owner_id: owner,
                                starts: start,
                            },
                            done,
                        );
                }}
            >
                {employee ? (
                    <strong className="wide">
                        {starter?.name} · {starter?.role}
                    </strong>
                ) : (
                    <label className="wide">
                        Employee
                        <select
                            required
                            value={selected ?? ''}
                            onChange={(e) =>
                                choose(Number(e.target.value) || null)
                            }
                        >
                            <option value="">Select a colleague</option>
                            {available.map((m) => (
                                <option key={m.id} value={m.id}>
                                    {m.name} · {m.role}
                                </option>
                            ))}
                        </select>
                    </label>
                )}
                <OwnerPicker
                    key={selected}
                    c={c}
                    employee={selected}
                    owner={plan?.owner}
                />
                <label>
                    Onboarding start
                    <input
                        key={selected}
                        type="date"
                        required
                        name="starts"
                        min="1900-01-01"
                        max="9998-12-31"
                        defaultValue={starts}
                    />
                </label>
                {plan && (
                    <label className="wide">
                        <input type="checkbox" name="transfer" defaultChecked />
                        Transfer the previous owner’s unfinished tasks if the
                        owner changes
                    </label>
                )}
                {error && (
                    <p role="alert" className="wide">
                        {error}
                    </p>
                )}
                <div className="suite-row wide">
                    <button
                        className="suite-btn primary"
                        disabled={busy || !starter}
                    >
                        {plan ? 'Save plan' : 'Create plan'}
                    </button>
                    <button
                        type="button"
                        className="suite-btn"
                        disabled={busy}
                        onClick={cancel}
                    >
                        Cancel
                    </button>
                </div>
            </form>
        </section>
    );
}

const states = {
    'To do': Circle,
    'In progress': Clock,
    Blocked: CircleAlert,
    Done: CircleCheck,
};
function MilestoneForm({
    c,
    plan,
    task,
    manage,
    cancel,
}: {
    c: Ctx;
    plan: Plan;
    task?: Task;
    manage: boolean;
    cancel: () => void;
}) {
    const [status, setStatus] = useState<Task['status']>(
        task?.status ?? 'To do',
    );
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const starter =
        c.staff.find((e) => e.id === plan.employee)?.member_id ?? null;
    return (
        <form
            aria-label="Milestone details"
            className="suite-form ob-edit"
            onSubmit={(event) => {
                event.preventDefault();
                if (busy) return;
                const f = new FormData(event.currentTarget);
                const note = field(f, 'note').trim();
                const title = manage ? field(f, 'title').trim() : task!.title;
                if (!title) return setError('Enter a milestone title.');
                if (status === 'Blocked' && !note)
                    return setError(
                        'Tell the owner what is blocking this task.',
                    );
                setBusy(true);
                c.post(
                    '/onboarding/' +
                        plan.id +
                        '/tasks' +
                        (task ? '/' + task.id : ''),
                    {
                        title: manage ? title : null,
                        assignee: manage ? f.get('assignee') : null,
                        due: manage ? f.get('due') : null,
                        status,
                        note,
                    },
                    (ok, message) => {
                        setBusy(false);
                        if (ok) cancel();
                        else setError(message);
                    },
                );
            }}
        >
            {manage && (
                <>
                    <label className="wide">
                        Milestone
                        <input
                            name="title"
                            maxLength={140}
                            required
                            defaultValue={task?.title}
                        />
                    </label>
                    <label>
                        Assigned to
                        <select
                            name="assignee"
                            required
                            defaultValue={task?.assignee ?? plan.owner}
                        >
                            {c.members.map((m) => (
                                <option key={m.id} value={m.id}>
                                    {m.name}
                                    {m.id === starter ? ' · New starter' : ''}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label>
                        Due date
                        <input
                            type="date"
                            name="due"
                            min="1900-01-01"
                            max="9999-12-31"
                            required
                            defaultValue={task?.due ?? plan.starts}
                        />
                    </label>
                </>
            )}
            <label>
                Milestone status
                <select
                    value={status}
                    onChange={(e) =>
                        setStatus(e.target.value as Task['status'])
                    }
                >
                    {Object.keys(states).map((k) => (
                        <option key={k}>{k}</option>
                    ))}
                </select>
            </label>
            <label className="wide">
                Shared update{status === 'Blocked' ? ' · Required' : ''}
                <textarea
                    name="note"
                    rows={2}
                    maxLength={1000}
                    required={status === 'Blocked'}
                    defaultValue={task?.note}
                    placeholder={
                        status === 'Blocked'
                            ? 'What support is needed?'
                            : 'Visible to the colleague, manager, owner, assignee and People team'
                    }
                />
            </label>
            {error && (
                <p role="alert" className="wide">
                    {error}
                </p>
            )}
            <div className="suite-row wide">
                <button className="suite-btn primary" disabled={busy}>
                    <Check size={16} />
                    Save milestone
                </button>
                <button
                    className="suite-btn"
                    type="button"
                    disabled={busy}
                    onClick={cancel}
                >
                    Cancel
                </button>
            </div>
        </form>
    );
}

function PlanDetail({ c, plan }: { c: Ctx; plan: Plan }) {
    const formatter = useFormat();
    const colleague = c.staff.find((m) => m.id === plan.employee);
    const manage = c.hr || plan.owner === c.currentMemberId;
    const partial = !hasFullPlanAccess(c, plan);
    const [edit, setEdit] = useState<string>('');
    const [mine, setMine] = useState(false);
    const close = () => setEdit('');
    const tasks = plan.tasks
        .filter((t) => !mine || t.assignee === c.currentMemberId)
        .sort((a, b) => a.due.localeCompare(b.due));
    if (edit === 'plan')
        return (
            <PlanForm
                c={c}
                plan={plan}
                employee={plan.employee}
                cancel={close}
            />
        );
    return (
        <>
            <section className="suite-card ob-info">
                <div className="suite-head">
                    <div>
                        <div className="suite-row">
                            <h2>{colleague?.name}</h2>
                            <span className="suite-pill">
                                {partial ? 'Your assignments' : stateName(plan)}
                            </span>
                        </div>
                        <p className="suite-muted">
                            {colleague?.role} · {colleague?.location}
                        </p>
                    </div>
                    <div className="suite-row hr-actions">
                        <button className="suite-btn" onClick={() => open(c)}>
                            <ArrowLeft size={16} />
                            All plans
                        </button>
                        <button
                            className="suite-btn"
                            onClick={() => c.go('people', plan.employee)}
                        >
                            <UserRound size={16} />
                            Employee profile
                        </button>
                        {c.hr && (
                            <button
                                className="suite-btn"
                                onClick={() => setEdit('plan')}
                            >
                                <Pencil size={15} />
                                Edit plan
                            </button>
                        )}
                    </div>
                </div>
                <div className="ob-details">
                    <div>
                        <small>Onboarding owner</small>
                        <strong>{c.member(plan.owner)}</strong>
                    </div>
                    <div>
                        <small>Line manager</small>
                        <strong>{c.person(colleague?.manager)}</strong>
                    </div>
                    <div>
                        <small>Starts</small>
                        <strong>{date(formatter, plan.starts)}</strong>
                    </div>
                    <div>
                        <small>
                            {partial ? 'Your progress' : 'Overall progress'}
                        </small>
                        <Bar plan={plan} />
                    </div>
                </div>
            </section>
            <section
                className="suite-card ob-steps"
                aria-label="Onboarding milestones"
            >
                <div className="suite-head">
                    <div className="suite-row">
                        <h3>{partial ? 'Your milestones' : 'Milestones'}</h3>
                        <HelpTip label="About milestones">
                            The owner coordinates onboarding. Each assignee can
                            report progress, explain a blocker or mark their
                            task done. Shared updates are visible to the
                            employee and their manager. All milestones must be
                            done to complete the plan.
                        </HelpTip>
                    </div>
                    <div className="suite-row">
                        {!partial && (
                            <button
                                className="suite-btn"
                                aria-pressed={mine}
                                onClick={() => {
                                    close();
                                    setMine(!mine);
                                }}
                            >
                                Assigned to me
                            </button>
                        )}
                        {manage && plan.tasks.length < 60 && (
                            <button
                                className="suite-btn primary"
                                onClick={() => {
                                    setMine(false);
                                    setEdit('new');
                                }}
                            >
                                <Plus size={16} />
                                Add milestone
                            </button>
                        )}
                    </div>
                </div>
                {edit === 'new' && manage && (
                    <MilestoneForm c={c} plan={plan} manage cancel={close} />
                )}
                {!tasks.length && <p>No milestones assigned to you.</p>}
                <ol>
                    {tasks.map((t) => {
                        const Icon = states[t.status];
                        const canUpdate =
                            manage || t.assignee === c.currentMemberId;
                        const key = String(t.id);
                        return (
                            <li key={t.id}>
                                <div className="ob-item">
                                    <div className="ob-name">
                                        <strong>{t.title}</strong>
                                        <small>
                                            {c.member(t.assignee)}
                                            {t.status === 'Done'
                                                ? ' · Completed by ' +
                                                  c.member(t.completedBy) +
                                                  ' on ' +
                                                  date(formatter, t.completedOn)
                                                : ''}
                                        </small>
                                        {t.note && (
                                            <p className="hr-preserve">
                                                {t.note}
                                            </p>
                                        )}
                                    </div>
                                    <span
                                        className={overdue(t) ? 'ob-late' : ''}
                                    >
                                        {overdue(t) ? 'Overdue · ' : ''}
                                        {date(formatter, t.due)}
                                    </span>
                                    <span
                                        className="ob-state"
                                        data-state={t.status}
                                    >
                                        <Icon size={15} />
                                        {t.status}
                                    </span>
                                    {canUpdate && (
                                        <button
                                            className="suite-btn"
                                            aria-label={'Update ' + t.title}
                                            aria-expanded={edit === key}
                                            onClick={() =>
                                                setEdit(edit === key ? '' : key)
                                            }
                                        >
                                            <Pencil size={14} />
                                            {edit === key ? 'Close' : 'Update'}
                                        </button>
                                    )}
                                </div>
                                {canUpdate && edit === key && (
                                    <MilestoneForm
                                        c={c}
                                        plan={plan}
                                        task={t}
                                        manage={manage}
                                        cancel={close}
                                    />
                                )}
                            </li>
                        );
                    })}
                </ol>
            </section>
        </>
    );
}

export function Onboarding({ c, employee }: Props) {
    const formatter = useFormat();
    const plans = c.onboarding;
    const [create, setCreate] = useState(false);
    const plan = plans.find((r) => r.employee === employee);
    if (plan) return <PlanDetail c={c} plan={plan} />;
    if (
        (employee && !c.staff.some((m) => m.id === employee)) ||
        (employee && !c.hr)
    )
        return (
            <section className="suite-card">
                <h2>Onboarding plan unavailable</h2>
                <div>
                    <button className="suite-btn" onClick={() => open(c)}>
                        All plans
                    </button>
                </div>
            </section>
        );
    if (c.hr && (create || employee))
        return (
            <PlanForm
                c={c}
                employee={employee}
                cancel={() =>
                    employee ? c.go('people', employee) : setCreate(false)
                }
            />
        );
    const all = plans.flatMap((r) => r.tasks);
    const rows = plans.map((r) => ({
        ...r,
        full: hasFullPlanAccess(c, r),
    }));
    return (
        <>
            <div className="suite-head">
                <div className="suite-row">
                    <h2>Onboarding</h2>
                    <HelpTip label="About onboarding">
                        {c.hr
                            ? 'Accepted offers generate plans automatically. Use Start onboarding for a colleague who already has a profile.'
                            : 'You can see your plan, those you manage and milestones assigned to you. Other people’s private employment details stay with the People team.'}
                    </HelpTip>
                </div>
                {c.hr &&
                    c.staff.some(
                        (m) => !plans.some((r) => r.employee === m.id),
                    ) && (
                        <button
                            className="suite-btn primary"
                            onClick={() => setCreate(true)}
                        >
                            <Plus size={16} />
                            Start onboarding
                        </button>
                    )}
            </div>
            {plans.length > 0 && (
                <div className="suite-stats">
                    <div>
                        <small>Plans you own</small>
                        <strong>
                            {
                                plans.filter(
                                    (r) =>
                                        r.owner === c.currentMemberId &&
                                        stateName(r) !== 'Complete',
                                ).length
                            }
                        </strong>
                    </div>
                    <div>
                        <small>Your open tasks</small>
                        <strong>
                            {plans.reduce((n, r) => n + assigned(c, r), 0)}
                        </strong>
                    </div>
                    <div>
                        <small>Blocked tasks</small>
                        <strong>
                            {all.filter((t) => t.status === 'Blocked').length}
                        </strong>
                    </div>
                    <div>
                        <small>Overdue tasks</small>
                        <strong>{all.filter(overdue).length}</strong>
                    </div>
                </div>
            )}
            <DataTable
                title="Onboarding plans"
                rows={rows}
                empty={
                    c.hr
                        ? 'Start a plan for an existing colleague or convert an accepted offer.'
                        : 'No onboarding assignments yet.'
                }
                columns={[
                    {
                        key: 'employee',
                        label: 'Employee',
                        value: (r) => c.person(r.employee),
                        render: (r) => (
                            <button
                                className="hr-link"
                                onClick={() => open(c, r.employee)}
                            >
                                {c.person(r.employee)}
                            </button>
                        ),
                    },
                    {
                        key: 'owner',
                        label: 'Owner',
                        filter: true,
                        value: (r) => c.member(r.owner),
                    },
                    {
                        key: 'start',
                        label: 'Start date',
                        value: (r) => r.starts,
                        render: (r) => date(formatter, r.starts),
                    },
                    {
                        key: 'progress',
                        label: 'Progress',
                        value: (r) =>
                            r.tasks.length
                                ? Math.round(
                                      (progress(r) * 100) / r.tasks.length,
                                  )
                                : 0,
                        render: (r) => <Bar plan={r} />,
                    },
                    {
                        key: 'status',
                        label: 'Status',
                        filter: true,
                        value: (r) =>
                            r.full ? stateName(r) : 'Assigned tasks',
                    },
                    {
                        key: 'mine',
                        label: 'My open tasks',
                        value: (r) => assigned(c, r),
                    },
                ]}
                actions={(r) => [
                    {
                        icon: actionIcons.review,
                        label: 'View onboarding',
                        run: () => open(c, r.employee),
                    },
                    {
                        icon: actionIcons.profile,
                        label: 'Employee profile',
                        run: () => c.go('people', r.employee),
                    },
                ]}
            />
        </>
    );
}
