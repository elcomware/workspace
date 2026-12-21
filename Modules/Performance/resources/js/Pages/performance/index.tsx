import { useFormat, type Formatter } from '@/lib/format';
import { Head, router, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    Check,
    Download,
    FileText,
    Paperclip,
    Plus,
} from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { DataTable } from '@/components/v11/DataTable';
import { HelpTip } from '@/components/v11/HelpTip';
import { actionIcons } from '@/components/v11/actionIcons';

// Port of the prototype's office Reviews screen (src/office/Reviews.tsx):
// annual reviews with objectives, evidence, three weighted reviewers,
// moderation, a released result and the employee's acknowledgement.

type Staff = {
    id: number;
    name: string;
    unit: string;
    manager_id: number | null;
};
type Target = {
    id: number;
    year: number;
    unit: string;
    objective: string;
    plan: string;
    measure: string;
    target: number;
    symbol: string;
    actual: number | null;
};
type Objective = {
    id: number;
    goalId: number | null;
    title: string;
    result: string;
    weight: number;
    indicator: {
        measure: string;
        target: number;
        symbol: string;
        actual: number | null;
        year: number;
    } | null;
};
type Evidence = {
    id: number;
    objective: number;
    by: string;
    at: string;
    note: string;
    ref: string;
    shared: boolean;
    file: string | null;
};
type Answer = { id: number; score: number; note: string };
type Rating = {
    id: string;
    by: string;
    at: string;
    score: number;
    answers: Answer[];
};
type Decision = {
    id: number;
    by: string;
    at: string;
    reason: string;
    reference: string;
    level: number;
    bonus: number;
    leave: number;
    next: string;
    message: string;
};
type Cycle = {
    id: number;
    name: string;
    employee: number;
    employeeName: string;
    unit: string;
    manager: number;
    managerName: string;
    peer: number | null;
    peerName: string;
    year: number;
    deadline: string;
    weights: number[];
    labels: string[];
    phase: string;
    role: string;
    acknowledged: string;
    leaveDefault: number | null;
    goals: Objective[];
    evidence: Evidence[];
    ratings: Rating[];
    weighted: number | null;
    decisions: Decision[];
};
type Props = {
    organization: { id: number; name: string; slug: string; currency: string };
    canManage: boolean;
    me: number | null;
    today: string;
    steps: string[];
    defaultLabels: string[];
    staff: Staff[];
    targets: Target[];
    reviews: Cycle[];
};
type Draft = {
    key: string;
    goalId: number | null;
    title: string;
    result: string;
    weight: number;
};

const names = ['Self', 'Peer', 'Manager'];
const closed = (r: Cycle) => ['Released', 'Acknowledged'].includes(r.phase);
const showDate = (formatter: Formatter, date: string) => formatter.date(date);
const money = (formatter: Formatter, n: number, currency: string) =>
    formatter.money(n, currency);
const total = (values: number[]) => values.reduce((s, v) => s + v, 0);
const formData = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    const data = new FormData(event.currentTarget);

    return (key: string) =>
        (typeof data.get(key) === 'string'
            ? (data.get(key) as string)
            : ''
        ).trim();
};
let draftSeq = 0;
const newGoal = (): Draft => ({
    key: 'g' + ++draftSeq,
    goalId: null,
    title: '',
    result: '',
    weight: 100,
});
const firstError = (errors: Record<string, string>) =>
    Object.values(errors)[0] ?? 'Something went wrong.';

function letter(formatter: Formatter, c: Cycle, d: Decision, currency: string) {
    return [
        'Dear ' + c.employeeName + ',',
        d.message,
        'Annual review · ' +
            c.year +
            '\nFinal rating · ' +
            d.level +
            ' of 5 — ' +
            c.labels[d.level - 1],
        '## Next steps',
        d.next,
        '## Leave and recognition',
        d.leave +
            ' days of annual leave. Please agree leave dates with your manager and record your request in People.',
        d.bonus
            ? 'Recommended recognition payment · ' +
              money(formatter, d.bonus, currency) +
              '. This amount is subject to payroll and finance approval.'
            : 'No additional payment is proposed for this cycle.',
        'Please acknowledge receipt in the review workspace. Contact the People team if the supporting evidence is incomplete.',
    ].join('\n\n');
}

function useQuery() {
    const { url } = usePage();
    const params = new URLSearchParams(
        url.includes('?') ? url.slice(url.indexOf('?') + 1) : '',
    );
    const set = (next: Record<string, string | null>) => {
        const target = new URL(window.location.href);

        for (const [k, v] of Object.entries(next)) {
            if (v === null) {
                target.searchParams.delete(k);
            } else {
                target.searchParams.set(k, v);
            }
        }

        router.replace({
            url: target.pathname + target.search + target.hash,
            preserveScroll: false,
            preserveState: true,
        });
    };

    return [params, set] as const;
}

type SetupProps = {
    props: Props;
    pick: number | null;
    onBack: () => void;
};
function Setup({ props, pick, onBack }: SetupProps) {
    const { staff, targets, organization, me, reviews, today } = props;
    const yearNow = +today.slice(0, 4);
    const [employee, setEmployee] = useState<Staff | undefined>(
        staff.find((e) => e.id === pick) ??
            staff.find((e) => e.id !== me) ??
            staff[0],
    );
    const [year, setYear] = useState(yearNow);
    const [warning, setWarning] = useState('');
    const [busy, setBusy] = useState(false);
    const [objectives, setObjectives] = useState<Draft[]>(() => [newGoal()]);
    const available = targets.filter((g) => g.year === year);
    const [manager, setManager] = useState<number>(
        employee?.manager_id ??
            staff.find((e) => e.id !== employee?.id)?.id ??
            0,
    );
    const peers = staff.filter(
        (e) => e.id !== employee?.id && e.id !== manager,
    );
    const patch = (key: string, change: Partial<Draft>) =>
        setObjectives((old) =>
            old.map((g) => (g.key === key ? { ...g, ...change } : g)),
        );
    const balance = (objs: Draft[]) =>
        setObjectives(
            objs.map((g, i) => ({
                ...g,
                weight:
                    Math.floor(100 / objs.length) +
                    (i === 0 ? 100 % objs.length : 0),
            })),
        );

    function save(event: FormEvent<HTMLFormElement>) {
        const f = formData(event);

        if (!employee) {
            return setWarning(
                'Add colleagues in People before opening a review.',
            );
        }

        const weights = names.map((n) => +f(n));
        const labels = props.defaultLabels.map((_, i) => f('label' + i));

        if (
            reviews.some((c) => c.employee === employee.id && c.year === year)
        ) {
            return setWarning(
                'There is already an annual cycle for this colleague and year.',
            );
        }

        if (
            !f('name') ||
            labels.some((v) => !v) ||
            new Set(labels).size !== 5 ||
            new Set([employee.id, manager, +f('peer')]).size !== 3
        ) {
            return setWarning(
                'Enter a cycle name, three different participants and five distinct labels.',
            );
        }

        if (
            total(weights) !== 100 ||
            total(objectives.map((g) => g.weight)) !== 100
        ) {
            return setWarning(
                'Reviewer weights and objective weights must each total 100%.',
            );
        }

        if (objectives.some((o) => !o.result.trim() || !o.title.trim())) {
            return setWarning(
                'Each objective needs a title and success criteria.',
            );
        }

        setBusy(true);
        router.post(
            `/work/${organization.slug}/performance/reviews`,
            {
                employee_id: employee.id,
                manager_id: manager,
                peer_id: +f('peer'),
                name: f('name'),
                year,
                deadline: f('deadline'),
                weights,
                labels,
                objectives: objectives.map((o) => ({
                    indicator_id: o.goalId,
                    title: o.title,
                    result: o.result,
                    weight: o.weight,
                })),
            },
            {
                onError: (errors) => setWarning(firstError(errors)),
                onFinish: () => setBusy(false),
            },
        );
    }

    return (
        <form className="suite suite-card" onSubmit={save}>
            <div className="suite-head">
                <h3>Set up an annual review</h3>
                <button type="button" className="suite-btn" onClick={onBack}>
                    Cancel
                </button>
            </div>
            <div className="suite-form">
                <label>
                    Colleague
                    <select
                        value={employee?.id ?? ''}
                        onChange={(e) => {
                            const selected = staff.find(
                                (o) => o.id === +e.target.value,
                            )!;
                            setEmployee(selected);
                            setManager(
                                selected.manager_id ??
                                    staff.find((o) => o.id !== selected.id)
                                        ?.id ??
                                    0,
                            );
                        }}
                    >
                        {staff.map((m) => (
                            <option key={m.id} value={m.id}>
                                {m.name} · {m.unit}
                            </option>
                        ))}
                    </select>
                </label>
                <label>
                    Cycle name
                    <input
                        required
                        name="name"
                        defaultValue="Annual performance review"
                        maxLength={120}
                    />
                </label>
                <label>
                    Review year
                    <input
                        type="number"
                        required
                        min="1900"
                        max="2200"
                        value={year || ''}
                        onChange={(e) => {
                            setYear(+e.target.value);
                            setObjectives((old) =>
                                old.map((g) => ({ ...g, goalId: null })),
                            );
                        }}
                    />
                </label>
                <label>
                    Feedback due
                    <input
                        key={year}
                        type="date"
                        name="deadline"
                        required
                        defaultValue={year + '-12-31'}
                    />
                </label>
                <label>
                    Manager
                    <select
                        value={manager}
                        required
                        onChange={(e) => setManager(+e.target.value)}
                    >
                        {staff
                            .filter((m) => m.id !== employee?.id)
                            .map((m) => (
                                <option key={m.id} value={m.id}>
                                    {m.name}
                                </option>
                            ))}
                    </select>
                </label>
                <label>
                    Peer reviewer
                    <select
                        key={String(employee?.id) + manager}
                        required
                        name="peer"
                    >
                        {peers.map((m) => (
                            <option key={m.id} value={m.id}>
                                {m.name}
                            </option>
                        ))}
                    </select>
                </label>
            </div>
            <div className="suite-head rev-heading">
                <div className="suite-row">
                    <h3>Objectives and evidence</h3>
                    <HelpTip label="Objectives and evidence">
                        Choose an annual priority or write a personal objective.
                        Adding or removing an objective resets the weights to
                        equal shares. Adjust them to total 100% before opening
                        the cycle.
                    </HelpTip>
                </div>
                <button
                    type="button"
                    disabled={objectives.length >= 12}
                    onClick={() => balance([...objectives, newGoal()])}
                    className="suite-btn"
                >
                    <Plus size={14} /> Add objective
                </button>
            </div>

            {objectives.map((o, i) => (
                <section key={o.key} className="suite-form suite-card">
                    <div className="wide suite-head">
                        <strong>Objective {i + 1}</strong>
                        {objectives.length > 1 && (
                            <button
                                className="str-link"
                                type="button"
                                onClick={() =>
                                    balance(
                                        objectives.filter(
                                            (g) => g.key !== o.key,
                                        ),
                                    )
                                }
                            >
                                Remove objective
                            </button>
                        )}
                    </div>
                    <label className="wide">
                        Link to annual plan
                        <select
                            value={o.goalId ?? ''}
                            onChange={(e) => {
                                const g = available.find(
                                    (t) => t.id === +e.target.value,
                                );
                                patch(o.key, {
                                    goalId: g?.id ?? null,
                                    title: g?.objective ?? '',
                                    result: g
                                        ? g.measure +
                                          ' · ' +
                                          g.target +
                                          ' ' +
                                          g.symbol
                                        : '',
                                });
                            }}
                        >
                            <option value="">Personal objective</option>
                            {available.map((g) => (
                                <option key={g.id} value={g.id}>
                                    {g.unit} · {g.objective} · {g.plan}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label>
                        Objective title
                        <input
                            required
                            maxLength={200}
                            value={o.title}
                            onChange={(e) =>
                                patch(o.key, { title: e.target.value })
                            }
                        />
                    </label>
                    <label>
                        Objective weight (%)
                        <input
                            type="number"
                            required
                            min="1"
                            max="100"
                            value={o.weight || ''}
                            onChange={(e) =>
                                patch(o.key, { weight: +e.target.value })
                            }
                        />
                    </label>
                    <label className="wide">
                        Expected result and evidence
                        <textarea
                            required
                            maxLength={1600}
                            value={o.result}
                            onChange={(e) =>
                                patch(o.key, { result: e.target.value })
                            }
                        />
                    </label>
                </section>
            ))}
            <div className="suite-row rev-heading">
                <h3>Reviewer weights</h3>
                <HelpTip label="Reviewer weights">
                    The three reviewers score each objective from 1 to 5. Their
                    weighted scores inform the final decision, which requires
                    human approval.
                </HelpTip>
            </div>
            <div className="rev-grid">
                {names.map((n, i) => (
                    <label key={n}>
                        {n} (%)
                        <input
                            name={n}
                            type="number"
                            required
                            min="1"
                            max="98"
                            defaultValue={[20, 20, 60][i]}
                        />
                    </label>
                ))}
            </div>
            <details>
                <summary>Customise the five rating labels</summary>
                <div className="rev-grid">
                    {props.defaultLabels.map((l, i) => (
                        <label key={i}>
                            Level {i + 1}
                            <input
                                name={'label' + i}
                                maxLength={100}
                                defaultValue={l}
                            />
                        </label>
                    ))}
                </div>
            </details>
            <p className="suite-muted">
                Opening the review locks the weights and criteria.
            </p>
            {warning && (
                <p role="alert" className="str-warning">
                    {warning}
                </p>
            )}
            <div className="suite-row">
                <button className="suite-btn primary" disabled={busy}>
                    Open review cycle
                </button>
            </div>
        </form>
    );
}

export default function PerformanceIndex(props: Props) {
    const formatter = useFormat();
    const {
        reviews: cycles,
        canManage: hr,
        organization,
        today,
        steps,
    } = props;
    const reviewSteps = steps;
    const base = `/work/${organization.slug}/performance`;
    const [query, setQuery] = useQuery();
    const openId = Number(query.get('open')) || 0;
    const setupFor = query.get('setup');
    const setup = hr && setupFor !== null;
    const [edit, setEdit] = useState(false);
    const [warning, warn] = useState('');
    const [busy, setBusy] = useState(false);
    const [message, setMessage] = useState('');
    const r = cycles.find((c) => c.id === openId);
    const open = (key: number | null) => {
        setEdit(false);
        warn('');
        setMessage('');
        setQuery({ open: key ? String(key) : null, setup: null });
    };
    const head = <Head title={`Annual reviews — ${organization.name}`} />;

    if (setup) {
        return (
            <div className="suite str-review">
                {head}
                <Setup
                    props={props}
                    pick={Number(setupFor) || null}
                    onBack={() => open(null)}
                />
            </div>
        );
    }

    if (!r) {
        return (
            <div className="suite str-review">
                {head}
                <div className="suite-head">
                    <div>
                        <h3>Annual reviews</h3>
                    </div>
                    {hr && (
                        <button
                            className="suite-btn primary"
                            onClick={() => setQuery({ setup: '', open: null })}
                        >
                            <Plus size={16} /> New annual review
                        </button>
                    )}
                </div>
                <div className="suite-stats">
                    <div>
                        <small>Awaiting my feedback</small>
                        <strong>
                            {cycles.filter((c) => c.role === c.phase).length}
                        </strong>
                    </div>
                    <div>
                        <small>Active cycles</small>
                        <strong>
                            {cycles.filter((c) => !closed(c)).length}
                        </strong>
                    </div>
                    <div>
                        <small>Past due</small>
                        <strong>
                            {
                                cycles.filter(
                                    (c) => !closed(c) && c.deadline < today,
                                ).length
                            }
                        </strong>
                    </div>
                    <div>
                        <small>Results released</small>
                        <strong>{cycles.filter(closed).length}</strong>
                    </div>
                </div>
                <DataTable
                    rows={cycles}
                    title={hr ? 'All review cycles' : 'My review assignments'}
                    empty={
                        hr
                            ? 'Open a review to assign objectives and invite reviewers.'
                            : 'You have no review assignments yet.'
                    }
                    columns={[
                        {
                            key: 'person',
                            label: 'Colleague',
                            value: (c) => c.employeeName,
                            render: (c) => (
                                <button
                                    className="str-link"
                                    onClick={() => open(c.id)}
                                >
                                    {c.employeeName}
                                </button>
                            ),
                        },
                        {
                            key: 'year',
                            label: 'Year',
                            value: (c) => c.year,
                            filter: true,
                        },
                        {
                            key: 'unit',
                            label: 'Unit',
                            value: (c) => c.unit,
                            filter: true,
                        },
                        {
                            key: 'deadline',
                            label: 'Due date',
                            value: (c) => c.deadline,
                        },
                        {
                            key: 'step',
                            label: 'Stage',
                            value: (c) => c.phase,
                            filter: true,
                            render: (c) => (
                                <span className="suite-pill">{c.phase}</span>
                            ),
                        },
                        {
                            key: 'role',
                            label: 'My role',
                            value: (c) => c.role || 'Moderator',
                            filter: true,
                        },
                        {
                            key: 'result',
                            label: 'Outcome',
                            value: (c) =>
                                c.decisions.at(-1)
                                    ? c.labels[c.decisions.at(-1)!.level - 1]
                                    : '—',
                        },
                    ]}
                    actions={(c) => [
                        {
                            icon: actionIcons.review,
                            label: 'Open review',
                            run: () => open(c.id),
                        },
                    ]}
                />
                <section className="suite-card">
                    <div className="suite-row">
                        <h3>Assessment process</h3>
                        <HelpTip label="Assessment process">
                            People staff may enter feedback on behalf of a
                            reviewer. Each response names the recorder. Managers
                            see their assigned reviews. Peers see only shared
                            evidence and their own feedback.
                        </HelpTip>
                    </div>
                    <ol className="rev-steps">
                        {reviewSteps.map((name, i) => (
                            <li key={name}>
                                <span>{i + 1}</span>
                                {name}
                            </li>
                        ))}
                    </ol>
                </section>
            </div>
        );
    }

    const role = r.role;
    const active = names.includes(r.phase);
    const canRate = active && (hr || role === r.phase);
    const weighted = r.weighted;
    const level = weighted === null ? 0 : Math.round(weighted);
    const outcome = r.decisions.at(-1);
    const assignedName =
        r.phase === 'Self'
            ? r.employeeName
            : r.phase === 'Peer'
              ? r.peerName
              : r.managerName;
    const mine =
        r.phase === 'Self'
            ? r.employee
            : r.phase === 'Peer'
              ? r.peer
              : r.manager;
    const post = (
        path: string,
        data: Record<string, unknown> | FormData,
        status: string,
        after?: () => void,
    ) => {
        setBusy(true);
        router.post(`${base}/reviews/${r.id}/${path}`, data as never, {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                warn('');
                setEdit(false);
                setMessage(status);
                after?.();
            },
            onError: (errors) => warn(firstError(errors)),
            onFinish: () => setBusy(false),
        });
    };
    const warningBox = warning && (
        <p role="alert" className="str-warning">
            {warning}
        </p>
    );

    function attach(ev: FormEvent<HTMLFormElement>) {
        const form = ev.currentTarget;
        const get = formData(ev);
        const data = new FormData(form);
        const file = data.get('attachment');

        if (!get('note')) {
            return warn('Describe what this evidence demonstrates.');
        }

        if (file instanceof File && file.name) {
            if (
                !file.size ||
                file.size > 72 * 1024 ||
                !/(\.(pdf|png|jpe?g|txt))$/i.test(file.name)
            ) {
                return warn(
                    'Use a PDF, JPG, PNG or text file up to 72 KB, or record its reference instead.',
                );
            }
        } else {
            data.delete('attachment');
        }

        data.set(
            'shared',
            role === 'Peer' || get('shared') === 'on' ? '1' : '0',
        );
        post('evidence', data, 'Evidence attached', () => form.reset());
    }

    function rate(ev: FormEvent<HTMLFormElement>) {
        const get = formData(ev);

        if (!r || !canRate) {
            return;
        }

        const answers = Object.fromEntries(
            r.goals.map((g) => [
                g.id,
                { score: +get(String(g.id)), note: get('note-' + g.id) },
            ]),
        );

        if (Object.values(answers).some((a) => !a.note)) {
            return warn('Explain each rating using the agreed evidence.');
        }

        if (!r.evidence.length) {
            return warn('Attach evidence before submitting feedback.');
        }

        post('assessments', { answers }, 'Feedback recorded');
    }

    function release(ev: FormEvent<HTMLFormElement>) {
        const f = formData(ev);

        if (!hr || !weighted || !r) {
            return;
        }

        const decision = {
            level: +f('level'),
            reason: f('reason'),
            reference: f('reference'),
            bonus: +f('bonus'),
            leave: +f('leave'),
            next: f('next'),
            message: f('message'),
        };

        if (
            !decision.reason ||
            !decision.next ||
            !decision.reference ||
            !decision.message
        ) {
            return warn(
                'Document the decision, evidence, development steps and letter.',
            );
        }

        post('decisions', decision, 'Result released to the employee');
    }

    function prepareLetter(c: Cycle, d: Decision) {
        // Hand the letter to Documents, as the prototype's prepareDocument does.
        const token = 'handoff-' + crypto.randomUUID();
        sessionStorage.setItem(
            'ew-document-handoff',
            JSON.stringify({
                token,
                input: {
                    title: c.year + ' annual review outcome',
                    recipient: c.employeeName,
                    kind: 'Letter',
                    reference: 'REV-' + c.id,
                    body: letter(formatter, c, d, organization.currency),
                },
            }),
        );
        router.visit(
            `/work/${organization.slug}/documents?handoff=${encodeURIComponent(token)}`,
        );
    }

    return (
        <div className="suite str-review">
            {head}
            <div className="suite-head">
                <button className="suite-btn" onClick={() => open(null)}>
                    <ArrowLeft size={15} /> All reviews
                </button>
                <span role="status" className="suite-muted">
                    {message}
                </span>
            </div>
            <header className="suite-card str-banner">
                <div className="suite-head">
                    <h2>
                        {r.employeeName} · {r.year}
                    </h2>
                    <span className="suite-pill">{r.phase}</span>
                </div>
                <p>
                    {r.name} · Feedback due {r.deadline}
                </p>
                <ol className="rev-steps">
                    {reviewSteps.map((name, i) => (
                        <li
                            key={name}
                            aria-current={r.phase === name ? 'step' : undefined}
                        >
                            <span>
                                {i < reviewSteps.indexOf(r.phase) ? (
                                    <Check size={13} />
                                ) : (
                                    i + 1
                                )}
                            </span>
                            {name}
                        </li>
                    ))}
                </ol>
                <p className="suite-muted">
                    Manager · {r.managerName}　 Peer · {r.peerName}　 Weights ·{' '}
                    {names
                        .map((n, i) => n + ' ' + r.weights[i] + '%')
                        .join(' / ')}
                </p>
            </header>
            {outcome && !edit && (
                <section className="suite-card">
                    <div className="suite-head">
                        <h3>Annual result · {r.labels[outcome.level - 1]}</h3>
                        <div className="suite-row">
                            <button
                                className="suite-btn"
                                onClick={() => prepareLetter(r, outcome)}
                            >
                                <FileText size={15} /> Prepare outcome letter
                            </button>
                            {hr && (
                                <button
                                    className="suite-btn"
                                    onClick={() => {
                                        warn('');
                                        setEdit(true);
                                    }}
                                >
                                    Revise with evidence
                                </button>
                            )}
                        </div>
                    </div>
                    <p>{outcome.reason}</p>
                    <p className="rev-outcome">
                        {letter(formatter, r, outcome, organization.currency)}
                    </p>
                    {r.acknowledged ? (
                        <p>
                            Acknowledged on{' '}
                            {showDate(formatter, r.acknowledged)}
                        </p>
                    ) : role === 'Self' || hr ? (
                        <button
                            className="suite-btn primary"
                            disabled={busy}
                            onClick={() =>
                                post('acknowledge', {}, 'Receipt recorded')
                            }
                        >
                            {role === 'Self'
                                ? 'Acknowledge receipt'
                                : 'Record employee acknowledgement'}
                        </button>
                    ) : null}
                    {hr && r.decisions.length > 0 && (
                        <details>
                            <summary>
                                Decision history ({r.decisions.length})
                            </summary>
                            {r.decisions.map((d) => (
                                <blockquote key={d.id}>
                                    {showDate(formatter, d.at)} · {d.by} ·{' '}
                                    {r.labels[d.level - 1]}
                                    <p>{d.reason}</p>
                                    <p>Evidence · {d.reference}</p>
                                    <p>
                                        {money(
                                            formatter,
                                            d.bonus,
                                            organization.currency,
                                        )}{' '}
                                        · {d.leave} days
                                    </p>
                                </blockquote>
                            ))}
                        </details>
                    )}
                </section>
            )}
            <section className="suite-card">
                <h3>Objectives and evidence</h3>
                {r.goals.map((g) => {
                    const indicator =
                        g.indicator && g.indicator.year === r.year
                            ? g.indicator
                            : null;

                    return (
                        <div className="suite rev-heading" key={g.id}>
                            <div className="suite-head">
                                <strong>{g.title}</strong>
                                <span>{g.weight}%</span>
                            </div>
                            <p>{g.result}</p>
                            {indicator && (
                                <p className="suite-muted">
                                    Unit indicator · {indicator.measure} ·{' '}
                                    {indicator.actual === null
                                        ? 'Not reported'
                                        : formatter.number(
                                              indicator.actual,
                                              1,
                                          )}{' '}
                                    / {indicator.target} {indicator.symbol}
                                </p>
                            )}
                            {r.evidence
                                .filter((e) => e.objective === g.id)
                                .map((e) => (
                                    <blockquote key={e.id}>
                                        <small>
                                            {e.by} · {showDate(formatter, e.at)}{' '}
                                            ·{' '}
                                            {e.shared
                                                ? 'Shared with peer'
                                                : 'Team review only'}
                                        </small>
                                        <p>{e.note}</p>
                                        {e.ref && <p>{e.ref}</p>}
                                        {e.file && (
                                            <a
                                                className="suite-btn"
                                                href={`${base}/reviews/${r.id}/evidence/${e.id}`}
                                                download={e.file}
                                            >
                                                <Download size={14} /> {e.file}
                                            </a>
                                        )}
                                    </blockquote>
                                ))}
                        </div>
                    );
                })}
                {active && (
                    <form className="suite-form rev-heading" onSubmit={attach}>
                        <label className="wide">
                            Attach evidence to
                            <select name="objective">
                                {r.goals.map((g) => (
                                    <option key={g.id} value={g.id}>
                                        {g.title}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label className="wide">
                            Evidence note
                            <textarea required name="note" maxLength={1500} />
                        </label>
                        <label>
                            File or project reference
                            <input name="reference" maxLength={400} />
                        </label>
                        <label>
                            Attachment · 72 KB maximum
                            <input
                                type="file"
                                name="attachment"
                                accept=".pdf,.png,.jpg,.jpeg,.txt"
                            />
                        </label>
                        <div className="suite-row wide">
                            {role !== 'Peer' && (
                                <label>
                                    <input
                                        style={{ width: 'auto' }}
                                        type="checkbox"
                                        name="shared"
                                        defaultChecked
                                    />{' '}
                                    Share this evidence with the peer
                                </label>
                            )}
                            <button className="suite-btn" disabled={busy}>
                                <Paperclip size={14} /> Attach evidence
                            </button>
                        </div>
                    </form>
                )}
                {active && warningBox}
            </section>
            {r.ratings.length > 0 && (
                <section className="suite-card">
                    <div className="suite-head">
                        <h3>Submitted feedback</h3>
                        {weighted !== null && (
                            <span className="suite-pill">
                                Weighted result ·{' '}
                                {formatter.number(weighted, 2)} / 5
                            </span>
                        )}
                    </div>
                    {r.ratings.map((rating) => (
                        <details key={rating.id}>
                            <summary>
                                {rating.id} ·{' '}
                                {formatter.number(rating.score, 2)} / 5
                            </summary>
                            <p>
                                Recorded by {rating.by} on{' '}
                                {showDate(formatter, rating.at)}
                            </p>
                            {rating.answers.map((a) => (
                                <blockquote key={a.id}>
                                    <strong>
                                        {
                                            r.goals.find((g) => g.id === a.id)
                                                ?.title
                                        }{' '}
                                        · {a.score} / 5
                                    </strong>
                                    <p>{a.note}</p>
                                </blockquote>
                            ))}
                        </details>
                    ))}
                    <p className="suite-muted">
                        Each score is the weighted average of the objectives.
                        The combined result uses the three reviewer weights.
                    </p>
                </section>
            )}
            {canRate ? (
                <form
                    className="suite-card suite"
                    key={r.id + r.phase}
                    onSubmit={rate}
                >
                    <h3>
                        {r.phase} assessment · {assignedName}
                    </h3>
                    {mine !== props.me && (
                        <p className="suite-muted">
                            Recording feedback on behalf of {assignedName}.
                        </p>
                    )}
                    {r.goals.map((g) => (
                        <div className="suite-form" key={g.id}>
                            <label>
                                {g.title} · Rating
                                <select
                                    name={String(g.id)}
                                    required
                                    defaultValue=""
                                >
                                    <option value="" disabled>
                                        Choose a level
                                    </option>
                                    {r.labels.map((l, i) => (
                                        <option key={i} value={i + 1}>
                                            {i + 1} · {l}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <label>
                                Supporting observations
                                <textarea
                                    required
                                    name={'note-' + g.id}
                                    maxLength={1600}
                                />
                            </label>
                        </div>
                    ))}
                    {!r.evidence.length && (
                        <p>Attach evidence for review before submitting.</p>
                    )}
                    <div className="suite-row">
                        <button
                            className="suite-btn primary"
                            disabled={!r.evidence.length || busy}
                        >
                            Submit {r.phase.toLowerCase()} assessment
                        </button>
                        <small>Submitted feedback is locked.</small>
                    </div>
                </form>
            ) : active ? (
                <p className="suite-card">
                    Waiting for the {r.phase.toLowerCase()} assessment from{' '}
                    {assignedName}.
                </p>
            ) : null}
            {weighted !== null && hr && (r.phase === 'Moderation' || edit) && (
                <form className="suite-card suite-form" onSubmit={release}>
                    <h3 className="wide">
                        {edit
                            ? 'Review a previous decision'
                            : 'Moderation and annual decision'}
                    </h3>
                    <p className="wide">
                        Weighted result {formatter.number(weighted, 2)} / 5 ·
                        nearest level {r.labels[level - 1]}. Select a final
                        level after checking the evidence. Changes preserve the
                        earlier decision.
                    </p>
                    <label>
                        Final level
                        <select
                            required
                            name="level"
                            defaultValue={outcome?.level ?? ''}
                        >
                            <option value="" disabled>
                                Select an outcome
                            </option>
                            {r.labels.map((l, i) => (
                                <option key={i} value={i + 1}>
                                    {i + 1} · {l}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label>
                        Decision evidence
                        <input
                            required
                            name="reference"
                            placeholder="Audit reference, work sample or review note"
                            maxLength={400}
                        />
                    </label>
                    <label className="wide">
                        Reasons for this decision
                        <textarea required name="reason" maxLength={1600} />
                    </label>
                    <label>
                        Recommended bonus (
                        {organization.currency === 'XOF'
                            ? 'FCFA'
                            : organization.currency}
                        )
                        <input
                            name="bonus"
                            type="number"
                            min="0"
                            max="1000000000000"
                            defaultValue={outcome?.bonus ?? 0}
                            required
                        />
                    </label>
                    <label>
                        Annual leave (days)
                        <input
                            name="leave"
                            type="number"
                            min="0"
                            step="0.5"
                            max="366"
                            required
                            defaultValue={
                                outcome?.leave ?? r.leaveDefault ?? undefined
                            }
                        />
                    </label>
                    <label className="wide">
                        Development steps and support
                        <textarea
                            required
                            name="next"
                            maxLength={2000}
                            defaultValue={outcome?.next}
                        />
                    </label>
                    <label className="wide">
                        Message for the employee
                        <textarea
                            required
                            name="message"
                            maxLength={1800}
                            defaultValue={
                                outcome?.message ??
                                'Thank you for reviewing the year with your colleagues. We have considered the agreed objectives and supporting evidence.'
                            }
                        />
                    </label>
                    {warningBox}
                    <div className="wide suite-row">
                        <button className="suite-btn primary" disabled={busy}>
                            Release result
                        </button>
                        {edit && (
                            <button
                                type="button"
                                className="suite-btn"
                                onClick={() => setEdit(false)}
                            >
                                Cancel
                            </button>
                        )}
                        <span className="suite-muted">
                            Available in the employee’s workspace. No email is
                            sent.
                        </span>
                    </div>
                </form>
            )}
            {r.phase === 'Moderation' && !hr && (
                <p>Awaiting a final decision from the People team.</p>
            )}
        </div>
    );
}
