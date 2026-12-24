import { useFormat, type Formatter } from '@/lib/format';
import { useT } from '@/lib/i18n';
import {
    ArrowLeft,
    ArrowRight,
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
import { Button } from '@/components/design-system/Button';
import { Panel } from '@/components/design-system/Panel';
import { DataTable } from '@/components/design-system/DataTable';
import { field } from '@/lib/form';
import { HelpTip } from '@/components/design-system/HelpTip';
import {
    today,
    type Ctx,
    type OnboardingPlan as Plan,
    type OnboardingTask as Task,
} from './people-model';
import { actionIcons } from '@/components/design-system/actionIcons';
import '@Modules/People/resources/css/onboarding.css';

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
    const { t } = useT();
    const seat = c.staff.find((e) => e.id === employee)?.member_id ?? null;
    const fallback = c.members.find((m) => m.id !== seat)?.id ?? '';
    return (
        <label>
            {t('Onboarding owner')}
            <select name="owner" required defaultValue={owner ?? fallback}>
                <option value="">{t('Choose an owner')}</option>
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
    const { t } = useT();
    const done = progress(plan);
    return (
        <div className="ob-progress">
            <progress
                value={done}
                max={plan.tasks.length}
                aria-label={t('Milestones complete')}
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
    const { t } = useT();
    const plan = c.onboarding.find((r) => r.employee === employee);
    if (!plan && !c.hr) return null;
    return (
        <section
            className="suite-card ob-summary"
            aria-label={t('Onboarding summary')}
        >
            <div className="suite-head">
                <div className="suite-row">
                    <ClipboardCheck size={19} />
                    <h3>{t('Onboarding')}</h3>
                    {plan && (
                        <span className="suite-pill">
                            {hasFullPlanAccess(c, plan)
                                ? t(stateName(plan))
                                : t('Your assignments')}
                        </span>
                    )}
                </div>
                {plan && (
                    <strong>
                        {t('Owner: :name', { name: c.member(plan.owner) })}
                    </strong>
                )}
                {plan && <Bar plan={plan} />}
                <button className="suite-btn" onClick={() => open(c, employee)}>
                    {t(plan ? 'View onboarding' : 'Start onboarding')}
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
    const { t } = useT();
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
                <h2>{t(plan ? 'Edit onboarding' : 'Start onboarding')}</h2>
                <HelpTip label={t('Onboarding responsibilities')}>
                    {t(
                        'The owner coordinates six milestones. Changing the start moves unfinished milestones, not contract dates.',
                    )}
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
                            t(
                                'Choose a different member to oversee onboarding.',
                            ),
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
                        {t('Employee')}
                        <select
                            required
                            value={selected ?? ''}
                            onChange={(e) =>
                                choose(Number(e.target.value) || null)
                            }
                        >
                            <option value="">{t('Select a colleague')}</option>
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
                    {t('Onboarding start')}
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
                        {t('Transfer unfinished tasks from the previous owner')}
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
                        {t(plan ? 'Save plan' : 'Create plan')}
                    </button>
                    <button
                        type="button"
                        className="suite-btn"
                        disabled={busy}
                        onClick={cancel}
                    >
                        {t('Cancel')}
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
    const { t } = useT();
    const [status, setStatus] = useState<Task['status']>(
        task?.status ?? 'To do',
    );
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const starter =
        c.staff.find((e) => e.id === plan.employee)?.member_id ?? null;
    return (
        <form
            aria-label={t('Milestone details')}
            className="suite-form ob-edit"
            onSubmit={(event) => {
                event.preventDefault();
                if (busy) return;
                const f = new FormData(event.currentTarget);
                const note = field(f, 'note').trim();
                const title = manage ? field(f, 'title').trim() : task!.title;
                if (!title) return setError(t('Enter a milestone title.'));
                if (status === 'Blocked' && !note)
                    return setError(
                        t('Tell the owner what is blocking this task.'),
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
                        {t('Milestone')}
                        <input
                            name="title"
                            maxLength={140}
                            required
                            defaultValue={task?.title}
                        />
                    </label>
                    <label>
                        {t('Assigned to')}
                        <select
                            name="assignee"
                            required
                            defaultValue={task?.assignee ?? plan.owner}
                        >
                            {c.members.map((m) => (
                                <option key={m.id} value={m.id}>
                                    {m.name}
                                    {m.id === starter
                                        ? ` · ${t('New starter')}`
                                        : ''}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label>
                        {t('Due date')}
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
                {t('Milestone status')}
                <select
                    value={status}
                    onChange={(e) =>
                        setStatus(e.target.value as Task['status'])
                    }
                >
                    {Object.keys(states).map((k) => (
                        <option key={k} value={k}>
                            {t(k)}
                        </option>
                    ))}
                </select>
            </label>
            <label className="wide">
                {t(
                    status === 'Blocked'
                        ? 'Shared update (required)'
                        : 'Shared update',
                )}
                <textarea
                    name="note"
                    rows={2}
                    maxLength={1000}
                    required={status === 'Blocked'}
                    defaultValue={task?.note}
                    placeholder={
                        status === 'Blocked'
                            ? t('What support is needed?')
                            : t(
                                  'Visible to the colleague, manager, owner, assignee and People team',
                              )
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
                    {t('Save milestone')}
                </button>
                <button
                    className="suite-btn"
                    type="button"
                    disabled={busy}
                    onClick={cancel}
                >
                    {t('Cancel')}
                </button>
            </div>
        </form>
    );
}

function PlanDetail({ c, plan }: { c: Ctx; plan: Plan }) {
    const formatter = useFormat();
    const { t: translate } = useT();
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
                                {translate(
                                    partial
                                        ? 'Your assignments'
                                        : stateName(plan),
                                )}
                            </span>
                        </div>
                        <p className="suite-muted">
                            {colleague?.role} · {colleague?.location}
                        </p>
                    </div>
                    <div className="suite-row hr-actions">
                        <button className="suite-btn" onClick={() => open(c)}>
                            <ArrowLeft size={16} />
                            {translate('All plans')}
                        </button>
                        <button
                            className="suite-btn"
                            onClick={() => c.go('people', plan.employee)}
                        >
                            <UserRound size={16} />
                            {translate('Employee profile')}
                        </button>
                        {c.hr && (
                            <button
                                className="suite-btn"
                                onClick={() => setEdit('plan')}
                            >
                                <Pencil size={15} />
                                {translate('Edit plan')}
                            </button>
                        )}
                    </div>
                </div>
                <div className="ob-details">
                    <div>
                        <small>{translate('Onboarding owner')}</small>
                        <strong>{c.member(plan.owner)}</strong>
                    </div>
                    <div>
                        <small>{translate('Line manager')}</small>
                        <strong>{c.person(colleague?.manager)}</strong>
                    </div>
                    <div>
                        <small>{translate('Starts')}</small>
                        <strong>{date(formatter, plan.starts)}</strong>
                    </div>
                    <div>
                        <small>
                            {translate(
                                partial ? 'Your progress' : 'Overall progress',
                            )}
                        </small>
                        <Bar plan={plan} />
                    </div>
                </div>
            </section>
            <section
                className="suite-card ob-steps"
                aria-label={translate('Onboarding milestones')}
            >
                <div className="suite-head">
                    <div className="suite-row">
                        <h3>
                            {translate(
                                partial ? 'Your milestones' : 'Milestones',
                            )}
                        </h3>
                        <HelpTip label={translate('About milestones')}>
                            {translate(
                                'Assignees report progress or blockers. Shared updates are visible to the employee and manager. Finish every milestone to complete the plan.',
                            )}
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
                                {translate('Assigned to me')}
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
                                {translate('Add milestone')}
                            </button>
                        )}
                    </div>
                </div>
                {edit === 'new' && manage && (
                    <MilestoneForm c={c} plan={plan} manage cancel={close} />
                )}
                {!tasks.length && (
                    <p>{translate('No milestones assigned to you.')}</p>
                )}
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
                                                ? ` · ${translate(
                                                      'Completed by :name on :date',
                                                      {
                                                          name: c.member(
                                                              t.completedBy,
                                                          ),
                                                          date: date(
                                                              formatter,
                                                              t.completedOn,
                                                          ),
                                                      },
                                                  )}`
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
                                        {overdue(t)
                                            ? `${translate('Overdue')} · `
                                            : ''}
                                        {date(formatter, t.due)}
                                    </span>
                                    <span
                                        className="ob-state"
                                        data-state={t.status}
                                    >
                                        <Icon size={15} />
                                        {translate(t.status)}
                                    </span>
                                    {canUpdate && (
                                        <button
                                            className="suite-btn"
                                            aria-label={translate(
                                                'Update :title',
                                                { title: t.title },
                                            )}
                                            aria-expanded={edit === key}
                                            onClick={() =>
                                                setEdit(edit === key ? '' : key)
                                            }
                                        >
                                            <Pencil size={14} />
                                            {translate(
                                                edit === key
                                                    ? 'Close'
                                                    : 'Update',
                                            )}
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
    const { t, tc } = useT();
    const plans = c.onboarding;
    const [create, setCreate] = useState(false);
    const plan = plans.find((r) => r.employee === employee);
    if (plan) return <PlanDetail c={c} plan={plan} />;
    if (
        (employee && !c.staff.some((m) => m.id === employee)) ||
        (employee && !c.hr)
    )
        return (
            <Panel title={t('Onboarding plan unavailable')}>
                <Button onClick={() => open(c)}>{t('All plans')}</Button>
            </Panel>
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
    const attention = plans
        .flatMap((r) => {
            const tasks = r.tasks.filter(
                (task) => task.status === 'Blocked' || overdue(task),
            );
            if (!tasks.length) return [];
            return [
                {
                    employee: r.employee,
                    blocked: tasks.filter((task) => task.status === 'Blocked')
                        .length,
                    late: tasks.filter(overdue).length,
                    first: tasks.reduce(
                        (date, task) => (task.due < date ? task.due : date),
                        tasks[0].due,
                    ),
                },
            ];
        })
        .sort(
            (a, b) => a.first.localeCompare(b.first) || a.employee - b.employee,
        );
    const metrics = [
        {
            label: t('Plans you own'),
            count: plans.filter(
                (r) =>
                    r.owner === c.currentMemberId &&
                    stateName(r) !== 'Complete',
            ).length,
            Icon: UserRound,
        },
        {
            label: t('Your open tasks'),
            count: plans.reduce((n, r) => n + assigned(c, r), 0),
            Icon: ClipboardCheck,
        },
        {
            label: t('Blocked tasks'),
            count: all.filter((task) => task.status === 'Blocked').length,
            Icon: CircleAlert,
        },
        {
            label: t('Overdue tasks'),
            count: all.filter(overdue).length,
            Icon: Clock,
        },
    ];
    return (
        <div className="ob-workspace">
            <header className="suite-head">
                <div className="suite-row">
                    <h2>{t('Onboarding')}</h2>
                    <HelpTip label={t('About onboarding')}>
                        {c.hr
                            ? t(
                                  'Accepted offers start onboarding automatically. Start a plan here for someone already in the directory.',
                              )
                            : t(
                                  'You see plans you manage and tasks assigned to you. Other employment details stay private.',
                              )}
                    </HelpTip>
                </div>
                {c.hr &&
                    c.staff.some(
                        (m) => !plans.some((r) => r.employee === m.id),
                    ) && (
                        <Button
                            variant="primary"
                            onClick={() => setCreate(true)}
                        >
                            <Plus size={16} aria-hidden="true" />
                            {t('Start onboarding')}
                        </Button>
                    )}
            </header>
            {plans.length > 0 && (
                <div className="ob-workspace-top">
                    <div
                        className="suite-stats ob-metrics"
                        role="group"
                        aria-label={t('Onboarding overview')}
                    >
                        {metrics.map(({ label, count, Icon }) => (
                            <div key={label}>
                                <span className="v-icon-tile is-sm">
                                    <Icon size={16} aria-hidden="true" />
                                </span>
                                <dl>
                                    <dt>{label}</dt>
                                    <dd>{formatter.number(count)}</dd>
                                </dl>
                            </div>
                        ))}
                    </div>
                    <Panel
                        className="ob-attention"
                        title={t('Needs your attention')}
                    >
                        {attention.length === 0 ? (
                            <p className="suite-muted">
                                {t('No blocked or overdue milestones.')}
                            </p>
                        ) : (
                            <ul className="ob-attention-list">
                                {attention.map((r) => (
                                    <li key={r.employee}>
                                        <Button
                                            className="ob-attention-open"
                                            variant="ghost"
                                            onClick={() => open(c, r.employee)}
                                        >
                                            <span>
                                                <strong>
                                                    {c.person(r.employee)}
                                                </strong>
                                                <span className="ob-attention-status">
                                                    {r.blocked > 0 && (
                                                        <span>
                                                            {tc(
                                                                ':count blocked task|:count blocked tasks',
                                                                r.blocked,
                                                            )}
                                                        </span>
                                                    )}
                                                    {r.late > 0 && (
                                                        <span>
                                                            {tc(
                                                                ':count overdue task|:count overdue tasks',
                                                                r.late,
                                                            )}
                                                        </span>
                                                    )}
                                                </span>
                                            </span>
                                            <ArrowRight
                                                size={16}
                                                aria-hidden="true"
                                            />
                                        </Button>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Panel>
                </div>
            )}
            <DataTable
                title={t('Onboarding plans')}
                rows={rows}
                empty={
                    c.hr
                        ? t(
                              'Start a plan for an existing colleague or convert an accepted offer.',
                          )
                        : t('No onboarding assignments yet.')
                }
                columns={[
                    {
                        key: 'employee',
                        label: t('Employee'),
                        value: (r) => c.person(r.employee),
                        render: (r) => (
                            <button
                                className="hr-link"
                                type="button"
                                onClick={() => open(c, r.employee)}
                            >
                                {c.person(r.employee)}
                            </button>
                        ),
                    },
                    {
                        key: 'owner',
                        label: t('Owner'),
                        filter: true,
                        value: (r) => c.member(r.owner),
                    },
                    {
                        key: 'start',
                        label: t('Start date'),
                        value: (r) => r.starts,
                        render: (r) => date(formatter, r.starts),
                    },
                    {
                        key: 'progress',
                        label: t('Progress'),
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
                        label: t('Status'),
                        filter: true,
                        value: (r) =>
                            t(r.full ? stateName(r) : 'Assigned tasks'),
                    },
                    {
                        key: 'mine',
                        label: t('My open tasks'),
                        value: (r) => assigned(c, r),
                    },
                ]}
                actions={(r) => [
                    {
                        icon: actionIcons.review,
                        label: t('View onboarding'),
                        run: () => open(c, r.employee),
                    },
                    {
                        icon: actionIcons.profile,
                        label: t('Employee profile'),
                        run: () => c.go('people', r.employee),
                    },
                ]}
            />
        </div>
    );
}
