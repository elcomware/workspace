import { msg, useT, type Translate } from '@/lib/i18n';
import { Combobox } from '@/components/design-system/Controls';
import { DateField } from '@/components/design-system/DateField';
import { Button } from '@/components/design-system/Button';
import { useFormat, type Formatter } from '@/lib/format';
import { Head, router, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    CalendarClock,
    ClipboardCheck,
    AlertCircle,
    CircleCheck,
    Check,
    Download,
    FileText,
    Paperclip,
    Plus,
} from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { DataTable } from '@/components/design-system/DataTable';
import { HelpTip } from '@/components/design-system/HelpTip';
import { actionIcons } from '@/components/design-system/actionIcons';
import { RosterPreview } from './RosterPreview';
import '@Modules/Performance/resources/css/performance.css';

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

const names = [msg('Self'), msg('Peer'), msg('Manager')];
const finalPhases = [msg('Released'), msg('Acknowledged')];
const moderation = msg('Moderation');
const defaultRatingKeys = [
    msg('Needs support'),
    msg('Developing'),
    msg('Meets expectations'),
    msg('Exceeds expectations'),
    msg('Exceptional'),
];
const closed = (r: Cycle) => finalPhases.includes(r.phase);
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
// A missing/ineligible reporting line is a configuration gap, not a
// reason to silently assign an arbitrary colleague.
function suggestedManager(employee: Staff | undefined, staff: Staff[]): number {
    const id = employee?.manager_id;
    return id && id !== employee?.id && staff.some((person) => person.id === id)
        ? id
        : 0;
}

const newGoal = (): Draft => ({
    key: 'g' + ++draftSeq,
    goalId: null,
    title: '',
    result: '',
    weight: 100,
});
const firstError = (t: Translate, errors: Record<string, string>) =>
    Object.values(errors)[0] ?? t('Something went wrong.');

function letterBlocks(
    t: Translate,
    formatter: Formatter,
    c: Cycle,
    d: Decision,
    currency: string,
) {
    return [
        t('Dear :name,', { name: c.employeeName }),
        d.message,
        t('Annual review · :year', { year: c.year }) +
            '\n' +
            t('Final rating · :level of 5 — :rating', {
                level: d.level,
                rating: c.labels[d.level - 1],
            }),
        { heading: t('Next steps') },
        d.next,
        { heading: t('Leave and recognition') },
        t(
            ':days days of annual leave. Please agree leave dates with your manager and record your request in People.',
            { days: formatter.number(d.leave, 1) },
        ),
        d.bonus
            ? t(
                  'Recommended recognition payment · :amount. This amount is subject to payroll and finance approval.',
                  { amount: money(formatter, d.bonus, currency) },
              )
            : t('No additional payment is proposed for this cycle.'),
        t(
            'Please acknowledge receipt in the review workspace. Contact the People team if the supporting evidence is incomplete.',
        ),
    ];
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
    const { t } = useT();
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
    const [manager, setManager] = useState<number>(() =>
        suggestedManager(employee, staff),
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
                t('Add colleagues in People before opening a review.'),
            );
        }

        const weights = names.map((n) => +f(n));
        const labels = props.defaultLabels.map((_, i) => f('label' + i));

        if (
            reviews.some((c) => c.employee === employee.id && c.year === year)
        ) {
            return setWarning(
                t(
                    'There is already an annual cycle for this colleague and year.',
                ),
            );
        }

        if (
            !f('name') ||
            labels.some((v) => !v) ||
            new Set(labels).size !== 5 ||
            !manager ||
            !f('peer') ||
            new Set([employee.id, manager, +f('peer')]).size !== 3
        ) {
            return setWarning(
                t(
                    'Enter a cycle name, three different participants and five distinct labels.',
                ),
            );
        }

        if (
            total(weights) !== 100 ||
            total(objectives.map((g) => g.weight)) !== 100
        ) {
            return setWarning(
                t(
                    'Reviewer weights and objective weights must each total 100%.',
                ),
            );
        }

        if (objectives.some((o) => !o.result.trim() || !o.title.trim())) {
            return setWarning(
                t('Each objective needs a title and success criteria.'),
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
                onError: (errors) => setWarning(firstError(t, errors)),
                onFinish: () => setBusy(false),
            },
        );
    }

    return (
        <form className="suite suite-card" onSubmit={save}>
            <div className="suite-head">
                <h3>{t('Set up an annual review')}</h3>
                <Button type="button" onClick={onBack}>
                    {t('Cancel')}
                </Button>
            </div>
            <div className="suite-form">
                <label>
                    {t('Colleague')}
                    <Combobox
                        label={t('Colleague')}
                        placeholder={t('Choose')}
                        options={staff.map((m) => ({
                            value: m.id,
                            label: m.name + ' · ' + m.unit,
                        }))}
                        value={employee?.id ?? ''}
                        onChange={(value) => {
                            const selected = staff.find((o) => o.id === +value);
                            if (!selected) return;
                            setEmployee(selected);
                            setManager(suggestedManager(selected, staff));
                        }}
                    />
                </label>
                <label>
                    {t('Cycle name')}
                    <input
                        required
                        name="name"
                        defaultValue={t('Annual performance review')}
                        maxLength={120}
                    />
                </label>
                <label>
                    {t('Review year')}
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
                    {t('Feedback due')}
                    <DateField
                        key={year}
                        label={t('Feedback due')}
                        name="deadline"
                        required
                        defaultValue={year + '-12-31'}
                        emptyLabel={t('Select date')}
                    />
                </label>
                <label>
                    <span className="suite-row">
                        {t('Manager')}
                        <HelpTip
                            label={t('Manager')}
                            ariaLabel={t('Help with :setting settings', {
                                setting: t('Manager'),
                            })}
                        >
                            {t(
                                'The recorded manager is suggested. If none is available, choose a reviewer explicitly.',
                            )}
                        </HelpTip>
                    </span>
                    <Combobox
                        label={t('Manager')}
                        name="manager"
                        placeholder={t('Choose')}
                        options={staff
                            .filter((m) => m.id !== employee?.id)
                            .map((m) => ({ value: m.id, label: m.name }))}
                        value={manager || ''}
                        required
                        onChange={(value) => setManager(+value)}
                    />
                </label>
                <label>
                    {t('Peer reviewer')}
                    <Combobox
                        key={`${employee?.id}:${manager}`}
                        label={t('Peer reviewer')}
                        placeholder={t('Choose')}
                        required
                        name="peer"
                        options={peers.map((m) => ({
                            value: m.id,
                            label: m.name,
                        }))}
                        defaultValue=""
                    />
                </label>
            </div>
            <div className="suite-head rev-heading">
                <div className="suite-row">
                    <h3>{t('Objectives and evidence')}</h3>
                    <HelpTip label={t('Objectives and evidence')}>
                        {t(
                            'Choose an annual priority or write a personal objective. Adding or removing an objective resets the weights to equal shares. Adjust them to total 100% before opening the cycle.',
                        )}
                    </HelpTip>
                </div>
                <button
                    type="button"
                    disabled={objectives.length >= 12}
                    onClick={() => balance([...objectives, newGoal()])}
                    className="suite-btn"
                >
                    <Plus size={14} /> {t('Add objective')}
                </button>
            </div>

            {objectives.map((o, i) => (
                <section key={o.key} className="suite-form suite-card">
                    <div className="wide suite-head">
                        <strong>
                            {t('Objective :number', { number: i + 1 })}
                        </strong>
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
                                {t('Remove objective')}
                            </button>
                        )}
                    </div>
                    <label className="wide">
                        {t('Link to annual plan')}
                        <Combobox
                            label={t('Link to annual plan')}
                            placeholder={t('Choose')}
                            options={[
                                { value: '', label: t('Personal objective') },
                                ...available.map((g) => ({
                                    value: g.id,
                                    label:
                                        g.unit +
                                        ' · ' +
                                        g.objective +
                                        ' · ' +
                                        g.plan,
                                })),
                            ]}
                            value={o.goalId ?? ''}
                            onChange={(value) => {
                                const g = available.find(
                                    (t) => t.id === +value,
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
                        />
                    </label>
                    <label>
                        {t('Objective title')}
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
                        {t('Objective weight (%)')}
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
                        {t('Expected result and evidence')}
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
                <h3>{t('Reviewer weights')}</h3>
                <HelpTip label={t('Reviewer weights')}>
                    {t(
                        'The three reviewers score each objective from 1 to 5. Their weighted scores inform the final decision, which requires human approval.',
                    )}
                </HelpTip>
            </div>
            <div className="rev-grid">
                {names.map((n, i) => (
                    <label key={n}>
                        {t(n)} (%)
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
                <summary>{t('Customise the five rating labels')}</summary>
                <div className="rev-grid">
                    {props.defaultLabels.map((l, i) => (
                        <label key={i}>
                            {t('Level :number', { number: i + 1 })}
                            <input
                                name={'label' + i}
                                maxLength={100}
                                defaultValue={
                                    defaultRatingKeys.includes(l) ? t(l) : l
                                }
                            />
                        </label>
                    ))}
                </div>
            </details>
            <p className="suite-muted">
                {t('Opening the review locks the weights and criteria.')}
            </p>
            {warning && (
                <p role="alert" className="str-warning">
                    {warning}
                </p>
            )}
            <div className="suite-row">
                <Button type="submit" variant="primary" disabled={busy}>
                    {t('Open review cycle')}
                </Button>
            </div>
        </form>
    );
}

export default function PerformanceIndex(props: Props) {
    const { t } = useT();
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
    const roster = hr && query.get('roster') === '1';
    const [edit, setEdit] = useState(false);
    const [evidenceReset, setEvidenceReset] = useState(0);
    const [warning, warn] = useState('');
    const [busy, setBusy] = useState(false);
    const [message, setMessage] = useState('');
    const r = cycles.find((c) => c.id === openId);
    const open = (key: number | null) => {
        setEdit(false);
        warn('');
        setMessage('');
        setQuery({ open: key ? String(key) : null, setup: null, roster: null });
    };
    const head = (
        <Head title={`${t('Annual reviews')} — ${organization.name}`} />
    );

    if (roster) {
        return (
            <div className="suite str-review">
                {head}
                <RosterPreview
                    key={base}
                    base={base}
                    today={today}
                    onBack={() => open(null)}
                />
            </div>
        );
    }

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
                        <h3>{t('Annual reviews')}</h3>
                        <Button
                            onClick={() =>
                                router.get(base + '/questionnaires/assignments')
                            }
                        >
                            {t('My questionnaires')}
                        </Button>
                    </div>
                    {hr && (
                        <div className="suite-row">
                            <Button
                                onClick={() =>
                                    router.get(base + '/questionnaires/manage')
                                }
                            >
                                {t('Questionnaire cycles')}
                            </Button>
                            <Button
                                onClick={() => router.get(base + '/templates')}
                            >
                                {t('Review templates')}
                            </Button>
                            <Button
                                onClick={() =>
                                    setQuery({
                                        roster: '1',
                                        setup: null,
                                        open: null,
                                    })
                                }
                            >
                                {t('Preview roster')}
                            </Button>
                            <Button
                                variant="primary"
                                onClick={() =>
                                    setQuery({
                                        setup: '',
                                        open: null,
                                        roster: null,
                                    })
                                }
                            >
                                <Plus size={16} /> {t('New annual review')}
                            </Button>
                        </div>
                    )}
                </div>
                <div className="rev-overview">
                    <div className="suite-stats">
                        <div>
                            <small>
                                <CalendarClock size={16} />
                                {t('Awaiting my feedback')}
                            </small>
                            <strong>
                                {formatter.number(
                                    cycles.filter((c) => c.role === c.phase)
                                        .length,
                                )}
                            </strong>
                        </div>
                        <div>
                            <small>
                                <ClipboardCheck size={16} />
                                {t('Active cycles')}
                            </small>
                            <strong>
                                {cycles.filter((c) => !closed(c)).length}
                            </strong>
                        </div>
                        <div>
                            <small>
                                <AlertCircle size={16} />
                                {t('Past due')}
                            </small>
                            <strong>
                                {
                                    cycles.filter(
                                        (c) => !closed(c) && c.deadline < today,
                                    ).length
                                }
                            </strong>
                        </div>
                        <div>
                            <small>
                                <CircleCheck size={16} />
                                {t('Results released')}
                            </small>
                            <strong>{cycles.filter(closed).length}</strong>
                        </div>
                    </div>
                    <section className="suite-card">
                        <div className="suite-row">
                            <h3>{t('Assessment process')}</h3>
                            <HelpTip label={t('Assessment process')}>
                                {t(
                                    'People staff may enter feedback on behalf of a reviewer. Each response names the recorder. Managers see their assigned reviews. Peers see only shared evidence and their own feedback.',
                                )}
                            </HelpTip>
                        </div>
                        <ol className="rev-steps">
                            {reviewSteps.map((name, i) => (
                                <li key={name}>
                                    <span>{i + 1}</span>
                                    {t(name)}
                                </li>
                            ))}
                        </ol>
                    </section>
                </div>
                <DataTable
                    rows={cycles}
                    title={
                        hr ? t('All review cycles') : t('My review assignments')
                    }
                    empty={
                        hr
                            ? t(
                                  'Open a review to assign objectives and invite reviewers.',
                              )
                            : t('You have no review assignments yet.')
                    }
                    columns={[
                        {
                            key: 'person',
                            label: t('Colleague'),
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
                            label: t('Year'),
                            value: (c) => c.year,
                            filter: true,
                        },
                        {
                            key: 'unit',
                            label: t('Unit'),
                            value: (c) => c.unit,
                            filter: true,
                        },
                        {
                            key: 'deadline',
                            phone: 'meta',
                            label: t('Due date'),
                            value: (c) => c.deadline,
                            render: (c) => formatter.date(c.deadline),
                        },
                        {
                            key: 'step',
                            phone: 'meta',
                            label: t('Stage'),
                            value: (c) => c.phase,
                            facetLabel: (phase) => t(phase),
                            filter: true,
                            render: (c) => (
                                <span className="suite-pill">{t(c.phase)}</span>
                            ),
                        },
                        {
                            key: 'role',
                            phone: 'meta',
                            label: t('My role'),
                            value: (c) => c.role || 'Moderator',
                            facetLabel: (role) => t(role),
                            render: (c) => t(c.role || 'Moderator'),
                            filter: true,
                        },
                        {
                            key: 'result',
                            label: t('Outcome'),
                            value: (c) =>
                                c.decisions.at(-1)
                                    ? c.labels[c.decisions.at(-1)!.level - 1]
                                    : '—',
                        },
                    ]}
                    actions={(c) => [
                        {
                            icon: actionIcons.review,
                            label: t('Open review'),
                            run: () => open(c.id),
                        },
                    ]}
                />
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
            onError: (errors) => warn(firstError(t, errors)),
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
            return warn(t('Describe what this evidence demonstrates.'));
        }

        if (file instanceof File && file.name) {
            if (
                !file.size ||
                file.size > 72 * 1024 ||
                !/(\.(pdf|png|jpe?g|txt))$/i.test(file.name)
            ) {
                return warn(
                    t(
                        'Use a PDF, JPG, PNG or text file up to 72 KB, or record its reference instead.',
                    ),
                );
            }
        } else {
            data.delete('attachment');
        }

        data.set(
            'shared',
            role === 'Peer' || get('shared') === 'on' ? '1' : '0',
        );
        post('evidence', data, t('Evidence attached'), () => {
            form.reset();
            setEvidenceReset((count) => count + 1);
        });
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
            return warn(t('Explain each rating using the agreed evidence.'));
        }

        if (!r.evidence.length) {
            return warn(t('Attach evidence before submitting feedback.'));
        }

        post('assessments', { answers }, t('Feedback recorded'));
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
                t(
                    'Document the decision, evidence, development steps and letter.',
                ),
            );
        }

        post('decisions', decision, t('Result released to the employee'));
    }

    function prepareLetter(c: Cycle, d: Decision) {
        // Hand the letter to Documents, as the prototype's prepareDocument does.
        const token = 'handoff-' + crypto.randomUUID();
        sessionStorage.setItem(
            'ew-document-handoff',
            JSON.stringify({
                token,
                input: {
                    title: t(':year annual review outcome', { year: c.year }),
                    recipient: c.employeeName,
                    kind: 'Letter',
                    reference: 'REV-' + c.id,
                    body: letterBlocks(
                        t,
                        formatter,
                        c,
                        d,
                        organization.currency,
                    )
                        .map((block) =>
                            typeof block === 'string'
                                ? block
                                : '## ' + block.heading,
                        )
                        .join('\n\n'),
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
                <Button onClick={() => open(null)}>
                    <ArrowLeft size={15} /> {t('All reviews')}
                </Button>
                <span role="status" className="suite-muted">
                    {message}
                </span>
            </div>
            <header className="suite-card str-banner">
                <div className="suite-head">
                    <h2>
                        {r.employeeName} · {r.year}
                    </h2>
                    <span className="suite-pill">{t(r.phase)}</span>
                </div>
                <p>
                    {r.name} ·{' '}
                    {t('Feedback due :date', {
                        date: formatter.date(r.deadline),
                    })}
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
                            {t(name)}
                        </li>
                    ))}
                </ol>
                <p className="suite-muted">
                    {t(
                        'Manager · :manager · Peer · :peer · Weights · :weights',
                        {
                            manager: r.managerName,
                            peer: r.peerName,
                            weights: names
                                .map(
                                    (n, i) =>
                                        t(n) +
                                        ' ' +
                                        formatter.percent(r.weights[i] / 100),
                                )
                                .join(' / '),
                        },
                    )}
                </p>
            </header>
            {outcome && !edit && (
                <section className="suite-card">
                    <div className="suite-head">
                        <h3>
                            {t('Annual result · :rating', {
                                rating: r.labels[outcome.level - 1],
                            })}
                        </h3>
                        <div className="suite-row">
                            <Button onClick={() => prepareLetter(r, outcome)}>
                                <FileText size={15} />{' '}
                                {t('Prepare outcome letter')}
                            </Button>
                            {hr && (
                                <Button
                                    onClick={() => {
                                        warn('');
                                        setEdit(true);
                                    }}
                                >
                                    {t('Revise with evidence')}
                                </Button>
                            )}
                        </div>
                    </div>
                    <p>{outcome.reason}</p>
                    <div className="rev-outcome rev-letter">
                        {letterBlocks(
                            t,
                            formatter,
                            r,
                            outcome,
                            organization.currency,
                        ).map((block, index) =>
                            typeof block === 'string' ? (
                                <p key={index}>{block}</p>
                            ) : (
                                <h4 key={index}>{block.heading}</h4>
                            ),
                        )}
                    </div>
                    {r.acknowledged ? (
                        <p>
                            {t('Acknowledged on :date', {
                                date: showDate(formatter, r.acknowledged),
                            })}
                        </p>
                    ) : role === 'Self' || hr ? (
                        <Button
                            variant="primary"
                            disabled={busy}
                            onClick={() =>
                                post('acknowledge', {}, t('Receipt recorded'))
                            }
                        >
                            {role === 'Self'
                                ? t('Acknowledge receipt')
                                : t('Record employee acknowledgement')}
                        </Button>
                    ) : null}
                    {hr && r.decisions.length > 0 && (
                        <details>
                            <summary>
                                {t('Decision history (:count)', {
                                    count: r.decisions.length,
                                })}
                            </summary>
                            {r.decisions.map((d) => (
                                <blockquote key={d.id}>
                                    {showDate(formatter, d.at)} · {d.by} ·{' '}
                                    {r.labels[d.level - 1]}
                                    <p>{d.reason}</p>
                                    <p>
                                        {t('Evidence · :reference', {
                                            reference: d.reference,
                                        })}
                                    </p>
                                    <p>
                                        {money(
                                            formatter,
                                            d.bonus,
                                            organization.currency,
                                        )}{' '}
                                        ·{' '}
                                        {t(':count days', {
                                            count: formatter.number(d.leave, 1),
                                        })}
                                    </p>
                                </blockquote>
                            ))}
                        </details>
                    )}
                </section>
            )}
            <section className="suite-card">
                <h3>{t('Objectives and evidence')}</h3>
                {r.goals.map((g) => {
                    const indicator =
                        g.indicator && g.indicator.year === r.year
                            ? g.indicator
                            : null;

                    return (
                        <div className="suite rev-heading" key={g.id}>
                            <div className="suite-head">
                                <strong>{g.title}</strong>
                                <span>{formatter.percent(g.weight / 100)}</span>
                            </div>
                            <p>{g.result}</p>
                            {indicator && (
                                <p className="suite-muted">
                                    {t('Unit indicator · :measure', {
                                        measure: indicator.measure,
                                    })}{' '}
                                    ·{' '}
                                    {indicator.actual === null
                                        ? t('Not reported')
                                        : formatter.number(
                                              indicator.actual,
                                              1,
                                          )}{' '}
                                    /{' '}
                                    {formatter.number(
                                        indicator.target,
                                        String(indicator.target).split('.')[1]
                                            ?.length ?? 0,
                                    )}{' '}
                                    {indicator.symbol}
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
                                                ? t('Shared with peer')
                                                : t('Team review only')}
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
                    <form
                        className="suite-form rev-heading"
                        key={r.id}
                        onSubmit={attach}
                    >
                        <label className="wide">
                            {t('Attach evidence to')}
                            <Combobox
                                key={r.id + ':' + evidenceReset}
                                label={t('Attach evidence to')}
                                name="objective"
                                required
                                options={r.goals.map((g) => ({
                                    value: g.id,
                                    label: g.title,
                                }))}
                                defaultValue={r.goals[0]?.id ?? ''}
                                placeholder={t('Choose')}
                            />
                        </label>
                        <label className="wide">
                            {t('Evidence note')}
                            <textarea required name="note" maxLength={1500} />
                        </label>
                        <label>
                            {t('File or project reference')}
                            <input name="reference" maxLength={400} />
                        </label>
                        <label>
                            {t('Attachment · 72 KB maximum')}
                            <input
                                type="file"
                                name="attachment"
                                accept=".pdf,.png,.jpg,.jpeg,.txt"
                            />
                        </label>
                        <div className="suite-row wide">
                            {role !== 'Peer' && (
                                <label className="vc-check-field">
                                    <input
                                        type="checkbox"
                                        name="shared"
                                        defaultChecked
                                    />
                                    <span>
                                        {t('Share this evidence with the peer')}
                                    </span>
                                </label>
                            )}
                            <Button type="submit" disabled={busy}>
                                <Paperclip size={14} /> {t('Attach evidence')}
                            </Button>
                        </div>
                    </form>
                )}
                {active && warningBox}
            </section>
            {r.ratings.length > 0 && (
                <section className="suite-card">
                    <div className="suite-head">
                        <h3>{t('Submitted feedback')}</h3>
                        {weighted !== null && (
                            <span className="suite-pill">
                                {t('Weighted result · :score / 5', {
                                    score: formatter.number(weighted, 2),
                                })}
                            </span>
                        )}
                    </div>
                    {r.ratings.map((rating) => (
                        <details key={rating.id}>
                            <summary>
                                {t(rating.id)} ·{' '}
                                {formatter.number(rating.score, 2)} / 5
                            </summary>
                            <p>
                                {t('Recorded by :name on :date', {
                                    name: rating.by,
                                    date: showDate(formatter, rating.at),
                                })}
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
                        {t(
                            'Each score is the weighted average of the objectives. The combined result uses the three reviewer weights.',
                        )}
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
                        {t('Assessment · :phase · :name', {
                            phase: t(r.phase),
                            name: assignedName,
                        })}
                    </h3>
                    {mine !== props.me && (
                        <p className="suite-muted">
                            {t('Recording feedback on behalf of :name.', {
                                name: assignedName,
                            })}
                        </p>
                    )}
                    {r.goals.map((g) => (
                        <div className="suite-form" key={g.id}>
                            <label>
                                {g.title} · {t('Rating')}
                                <Combobox
                                    label={t('Rating')}
                                    name={String(g.id)}
                                    required
                                    defaultValue=""
                                    placeholder={t('Choose a level')}
                                    options={r.labels.map((l, i) => ({
                                        value: i + 1,
                                        label: i + 1 + ' · ' + l,
                                    }))}
                                />
                            </label>
                            <label>
                                {t('Supporting observations')}
                                <textarea
                                    required
                                    name={'note-' + g.id}
                                    maxLength={1600}
                                />
                            </label>
                        </div>
                    ))}
                    {!r.evidence.length && (
                        <p>
                            {t('Attach evidence for review before submitting.')}
                        </p>
                    )}
                    <div className="suite-row">
                        <Button
                            type="submit"
                            variant="primary"
                            disabled={!r.evidence.length || busy}
                        >
                            {t('Submit assessment')}
                        </Button>
                        <small>{t('Submitted feedback is locked.')}</small>
                    </div>
                </form>
            ) : active ? (
                <p className="suite-card">
                    {t('Waiting for :phase assessment from :name.', {
                        phase: t(r.phase),
                        name: assignedName,
                    })}
                </p>
            ) : null}
            {weighted !== null && hr && (r.phase === moderation || edit) && (
                <form className="suite-card suite-form" onSubmit={release}>
                    <h3 className="wide">
                        {edit
                            ? t('Review a previous decision')
                            : t('Moderation and annual decision')}
                    </h3>
                    <p className="wide">
                        {t(
                            'Weighted result :score / 5 · nearest level :rating.',
                            {
                                score: formatter.number(weighted, 2),
                                rating: r.labels[level - 1],
                            },
                        )}{' '}
                        {t(
                            'Select a final level after checking the evidence. Changes preserve the earlier decision.',
                        )}
                    </p>
                    <label>
                        {t('Final level')}
                        <Combobox
                            label={t('Final level')}
                            name="level"
                            required
                            defaultValue={outcome?.level ?? ''}
                            placeholder={t('Select an outcome')}
                            options={r.labels.map((l, i) => ({
                                value: i + 1,
                                label: i + 1 + ' · ' + l,
                            }))}
                        />
                    </label>
                    <label>
                        {t('Decision evidence')}
                        <input
                            required
                            name="reference"
                            placeholder={t(
                                'Audit reference, work sample or review note',
                            )}
                            maxLength={400}
                        />
                    </label>
                    <label className="wide">
                        {t('Reasons for this decision')}
                        <textarea required name="reason" maxLength={1600} />
                    </label>
                    <label>
                        {t('Recommended bonus (:currency)', {
                            currency:
                                organization.currency === 'XOF'
                                    ? 'FCFA'
                                    : organization.currency,
                        })}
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
                        {t('Annual leave (days)')}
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
                        {t('Development steps and support')}
                        <textarea
                            required
                            name="next"
                            maxLength={2000}
                            defaultValue={outcome?.next}
                        />
                    </label>
                    <label className="wide">
                        {t('Message for the employee')}
                        <textarea
                            required
                            name="message"
                            maxLength={1800}
                            defaultValue={
                                outcome?.message ??
                                t(
                                    'Thank you for reviewing the year with your colleagues. We have considered the agreed objectives and supporting evidence.',
                                )
                            }
                        />
                    </label>
                    {warningBox}
                    <div className="wide suite-row">
                        <Button type="submit" variant="primary" disabled={busy}>
                            {t('Release result')}
                        </Button>
                        {edit && (
                            <Button
                                type="button"

                                onClick={() => setEdit(false)}
                            >
                                {t('Cancel')}
                            </Button>
                        )}
                        <span className="suite-muted">
                            {t(
                                'Available in the employee’s workspace. No email is sent.',
                            )}
                        </span>
                    </div>
                </form>
            )}
            {r.phase === moderation && !hr && (
                <p>{t('Awaiting a final decision from the People team.')}</p>
            )}
        </div>
    );
}
