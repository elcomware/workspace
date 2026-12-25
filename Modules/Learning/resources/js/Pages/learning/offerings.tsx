import { Head, Link, router, useForm } from '@inertiajs/react';
import { useId, useState, useEffect } from 'react';
import {
    ArrowLeft,
    ArrowRight,
    CalendarDays,
    GraduationCap,
    ExternalLink,
    Users,
    UserPlus,
    BookOpen,
    Clock3,
    ClipboardCheck,
    ClipboardList,
    Video,
} from 'lucide-react';
import {
    DataTable,
    type DataAction,
} from '@/components/design-system/DataTable';
import { TabList } from '@/components/design-system/TabList';
import { PersonAvatar } from '@/components/design-system/PersonAvatar';
import { Button } from '@/components/design-system/Button';
import { Panel } from '@/components/design-system/Panel';
import { Combobox } from '@/components/design-system/Controls';
import { DateField } from '@/components/design-system/DateField';
import { NativeModalFrame } from '@/components/design-system/NativeModalFrame';
import { useT, msg } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import {
    PaidOfferingPolicy,
    type PaidPolicy,
} from '../../Components/PaidOfferingPolicy';
import type { Organization } from '../../Components/types';
import '@Modules/Learning/resources/css/learning.css';

type Offering = {
    id: number;
    title: string;
    locale: string;
    mode: 'cohort' | 'self_paced';
    state: 'draft' | 'open' | 'closed';
    capacity: number | null;
    starts_at: string | null;
    ends_at: string | null;
    confirmed?: number;
    public_key: string;
};
type Registration = {
    id: number;
    user_id: number;
    completed: number;
    attendance_recorded: number;
    attendance_attended: number;
    name: string;
    email: string;
    state: 'requested' | 'approved' | 'rejected';
    created_at: string;
    grant_id: number | null;
    access_state:
        | 'active'
        | 'suspended'
        | 'revoked'
        | 'expired'
        | 'not_started'
        | null;
    grant_state: 'active' | 'suspended' | 'revoked' | null;
    starts_at: string | null;
    ends_at: string | null;
};
type Page<T> = {
    rows: T[];
    total: number;
    page: number;
    lastPage: number;
    perPage?: number;
};
type Creation = {
    root: number;
    releaseId: number;
    revision: number;
    locales: string[];
    courses: { id: number; titles: Record<string, string> }[];
};
const status = {
    draft: msg('Draft'),
    open: msg('Open'),
    closed: msg('Closed'),
    requested: msg('Awaiting approval'),
    approved: msg('Approved'),
    rejected: msg('Rejected'),
    active: msg('Active'),
    suspended: msg('Suspended'),
    revoked: msg('Revoked'),
    expired: msg('Expired'),
    not_started: msg('Not started'),
};
type Decision = {
    url: string;
    action: 'approve' | 'reject' | 'suspend' | 'resume' | 'revoke' | 'close';
    name: string;
};
const decisionLabels = {
    approve: msg('Approve'),
    reject: msg('Reject'),
    suspend: msg('Suspend'),
    resume: msg('Resume'),
    revoke: msg('Revoke'),
    close: msg('Close registration'),
};

function NewOffering({ creation, base }: { creation: Creation; base: string }) {
    const { t } = useT(),
        id = useId();
    const form = useForm({
        release: creation.releaseId,
        node: creation.courses[0]?.id ?? creation.root,
        locale: creation.locales[0],
        mode: 'self_paced',
        capacity: '',
        starts: '',
        ends: '',
    });
    return (
        <Panel
            title={t('Create offering')}
            description={t('Use a reviewed curriculum release.')}
            actions={
                <Link className="learning-link" href={base}>
                    {t('Cancel')}
                </Link>
            }
        >
            <form
                className="learning-form"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post(base);
                }}
            >
                <label>
                    {t('Content language')}
                    <Combobox
                        label={t('Content language')}
                        value={form.data.locale}
                        options={creation.locales.map((locale) => ({
                            value: locale,
                            label: locale.toUpperCase(),
                        }))}
                        onChange={(locale) => form.setData('locale', locale)}
                    />
                </label>
                <label>
                    {t('Programme or course')}
                    <Combobox
                        label={t('Programme or course')}
                        value={form.data.node}
                        options={creation.courses.map((course) => ({
                            value: course.id,
                            label: course.titles[form.data.locale],
                        }))}
                        onChange={(node) => form.setData('node', Number(node))}
                    />
                </label>
                <label>
                    {t('Learning mode')}
                    <Combobox
                        label={t('Learning mode')}
                        value={form.data.mode}
                        options={[
                            {
                                value: 'self_paced',
                                label: t('Self-paced learning'),
                            },
                            { value: 'cohort', label: t('Cohort learning') },
                        ]}
                        onChange={(mode) => form.setData('mode', mode)}
                    />
                </label>
                <label htmlFor={id}>
                    {t('Capacity')}
                    <input
                        id={id}
                        type="number"
                        min={1}
                        max={10000}
                        required={form.data.mode === 'cohort'}
                        value={form.data.capacity}
                        onChange={(e) =>
                            form.setData('capacity', e.target.value)
                        }
                        placeholder={t('Unlimited')}
                    />
                </label>
                <div className="learning-offering-dates">
                    <label>
                        {t('Access starts')}
                        <DateField
                            label={t('Access starts')}
                            required={form.data.mode === 'cohort'}
                            value={form.data.starts}
                            onChange={(starts) =>
                                form.setData('starts', starts)
                            }
                        />
                    </label>
                    <label>
                        {t('Access through')}
                        <DateField
                            label={t('Access through')}
                            required={form.data.mode === 'cohort'}
                            value={form.data.ends}
                            onChange={(ends) => form.setData('ends', ends)}
                        />
                    </label>
                </div>
                <p className="learning-hint">
                    {t(
                        'Dates use UTC. Learners need approval before gaining free access.',
                    )}
                </p>
                {Object.values(form.errors).map((error, i) => (
                    <p role="alert" key={i}>
                        {error}
                    </p>
                ))}
                <div className="learning-actions">
                    <Button
                        type="submit"
                        variant="primary"
                        loading={form.processing}
                    >
                        {t('Create offering')}
                    </Button>
                </div>
            </form>
        </Panel>
    );
}
function DecisionDialog({
    decision,
    close,
}: {
    decision: Decision;
    close: () => void;
}) {
    const { t } = useT(),
        form = useForm({ decision: decision.action, reason: '' });
    return (
        <NativeModalFrame
            className="learning-modal"
            aria-label={t(decisionLabels[decision.action])}
            onRequestClose={close}
        >
            <form
                className="learning-form"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post(decision.url, {
                        preserveScroll: true,
                        onSuccess: close,
                    });
                }}
            >
                <h2>
                    {t(decisionLabels[decision.action])} · {decision.name}
                </h2>
                {decision.action === 'close' && (
                    <p>
                        {t(
                            'New requests stop. Existing learner access remains unchanged.',
                        )}
                    </p>
                )}
                {decision.action !== 'approve' &&
                    decision.action !== 'close' && (
                        <label>
                            {t('Reason')}
                            <textarea
                                data-dialog-initial-focus
                                required
                                rows={4}
                                maxLength={500}
                                value={form.data.reason}
                                onChange={(e) =>
                                    form.setData('reason', e.target.value)
                                }
                            />
                        </label>
                    )}
                {Object.values(form.errors).map((error, i) => (
                    <p role="alert" key={i}>
                        {error}
                    </p>
                ))}
                <div className="learning-actions">
                    <Button onClick={close}>{t('Cancel')}</Button>
                    <Button
                        variant="primary"
                        type="submit"
                        loading={form.processing}
                    >
                        {t(decisionLabels[decision.action])}
                    </Button>
                </div>
            </form>
        </NativeModalFrame>
    );
}
type Facilitator = { id: number; name: string; status: string };
function FacilitatorPanel({
    rows,
    base,
    offering,
}: {
    rows: Facilitator[];
    base: string;
    offering: number;
}) {
    const { t } = useT();
    const [open, setOpen] = useState(false),
        [term, setTerm] = useState(''),
        [members, setMembers] = useState<{ id: number; name: string }[]>([]),
        [loading, setLoading] = useState(false),
        [error, setError] = useState(false),
        [remove, setRemove] = useState<Facilitator | null>(null);
    useEffect(() => {
        if (!open) return;
        const controller = new AbortController();
        setLoading(true);
        setError(false);
        const timer = window.setTimeout(() => {
            fetch(
                base +
                    '/facilitator-candidates?' +
                    new URLSearchParams({ search: term }),
                {
                    credentials: 'same-origin',
                    signal: controller.signal,
                    headers: { Accept: 'application/json' },
                    cache: 'no-store',
                },
            )
                .then((response) => {
                    if (!response.ok) throw new Error('Unable to load');
                    return response.json();
                })
                .then((data: { rows: { id: number; name: string }[] }) => {
                    if (!controller.signal.aborted) {
                        setMembers(data.rows);
                        setLoading(false);
                    }
                })
                .catch(() => {
                    if (!controller.signal.aborted) {
                        setError(true);
                        setLoading(false);
                    }
                });
        }, 200);
        return () => {
            window.clearTimeout(timer);
            controller.abort();
        };
    }, [open, term, base]);
    const change = (membership: number, active: boolean) =>
        router.post(
            base + '/' + offering + '/facilitator',
            { membership, active },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setOpen(false);
                    setRemove(null);
                },
            },
        );
    return (
        <section className="learning-question">
            <div className="learning-toolbar">
                <strong>{t('Facilitators')}</strong>
                <span className="learning-spacer" />
                <Button size="sm" onClick={() => setOpen(true)}>
                    <UserPlus size={15} />
                    {t('Assign facilitator')}
                </Button>
            </div>
            {rows.length === 0 && (
                <small>{t('No facilitators assigned.')}</small>
            )}
            {rows.map((row) => (
                <div className="learning-toolbar" key={row.id}>
                    <span>{row.name}</span>
                    {row.status !== 'active' && <small>{t('Inactive')}</small>}
                    <span className="learning-spacer" />
                    <Button size="sm" onClick={() => setRemove(row)}>
                        {t('Remove')}
                    </Button>
                </div>
            ))}
            {open && (
                <NativeModalFrame
                    className="learning-modal"
                    aria-label={t('Assign facilitator')}
                    onRequestClose={() => setOpen(false)}
                >
                    <h2>{t('Assign facilitator')}</h2>
                    <p>
                        {t(
                            'Facilitators can mark this offering only. Managers retain publishing and reviewed result release.',
                        )}
                    </p>
                    <div className="learning-form">
                        <label>
                            {t('Search team members')}
                            <input
                                aria-label={t('Search team members')}
                                value={term}
                                maxLength={120}
                                onChange={(event) =>
                                    setTerm(event.target.value)
                                }
                            />
                        </label>
                        {loading ? (
                            <p>{t('Loading…')}</p>
                        ) : error ? (
                            <p role="alert">
                                {t('Unable to load team members.')}
                            </p>
                        ) : (
                            members
                                .filter(
                                    (member) =>
                                        !rows.some(
                                            (row) => row.id === member.id,
                                        ),
                                )
                                .map((member) => (
                                    <Button
                                        key={member.id}
                                        onClick={() => change(member.id, true)}
                                    >
                                        {member.name}
                                    </Button>
                                ))
                        )}
                        {!loading &&
                            !error &&
                            members.filter(
                                (member) =>
                                    !rows.some((row) => row.id === member.id),
                            ).length === 0 && (
                                <p>{t('No matching team members.')}</p>
                            )}
                        <div className="learning-actions">
                            <Button onClick={() => setOpen(false)}>
                                {t('Cancel')}
                            </Button>
                        </div>
                    </div>
                </NativeModalFrame>
            )}
            {remove && (
                <NativeModalFrame
                    className="learning-modal"
                    aria-label={t('Remove facilitator')}
                    onRequestClose={() => setRemove(null)}
                >
                    <h2>{t('Remove facilitator')}</h2>
                    <p>
                        {remove.name} ·{' '}
                        {t(
                            'Marking access ends immediately. Previous grades remain.',
                        )}
                    </p>
                    <div className="learning-actions">
                        <Button onClick={() => setRemove(null)}>
                            {t('Cancel')}
                        </Button>
                        <Button
                            variant="danger"
                            onClick={() => change(remove.id, false)}
                        >
                            {t('Remove')}
                        </Button>
                    </div>
                </NativeModalFrame>
            )}
        </section>
    );
}
type CohortSummary = {
    confirmed: number;
    active: number;
    registrationTotal: number;
    held: number;
    remaining: number | null;
    sessionCount: number;
    lessonCount: number;
    recentSessionId: number | null;
    next: {
        id: number;
        titles: Record<string, string>;
        startsAt: string;
        endsAt: string;
        timezone: string;
        mode: string;
        instructorId: number | null;
    } | null;
};
type CompletionPolicy = {
    rule: 'lessons' | 'summative';
    frozen: boolean;
    requiredAssessments: number;
} | null;
function CohortOfferingDetail({
    organization,
    selected,
    summary,
    registrations,
    section,
    registrationSearch,
    registrationStatus,
    facilitators,
    completionPolicy,
    paidPolicy,
    paidSeats,
    setDecision,
}: {
    organization: Organization;
    selected: Offering;
    summary: CohortSummary;
    registrations: Page<Registration>;
    section: 'participants' | 'registration';
    registrationSearch: string;
    registrationStatus: string;
    facilitators: Facilitator[];
    completionPolicy: CompletionPolicy;
    paidPolicy: PaidPolicy | null;
    paidSeats: Record<string, number>;
    setDecision: (decision: Decision) => void;
}) {
    const { t } = useT(),
        f = useFormat(),
        root = '/work/' + organization.slug + '/learning',
        base = root + '/offerings',
        sessionUrl = root + '/sessions?offering=' + selected.id;
    const [copied, setCopied] = useState(false);
    const route = (s: string) =>
        base + '?offering=' + selected.id + '&section=' + s;
    const registrationUrl = '/portal/learning/register/' + selected.public_key;
    const next = summary.next;
    const nextTitle = next
        ? (next.titles[f.locale.split('-')[0]] ??
          next.titles[selected.locale] ??
          Object.values(next.titles)[0])
        : '';
    const metrics = [
        {
            label: t('Active enrolments'),
            value: summary.active,
            icon: Users,
            tone: 'tone-success',
        },
        {
            label: t('Confirmed seats'),
            value:
                summary.confirmed +
                (selected.capacity === null ? '' : ' / ' + selected.capacity),
            icon: GraduationCap,
            tone: 'tone-info',
        },
        {
            label: t('Lessons'),
            value: summary.lessonCount,
            icon: BookOpen,
            tone: 'tone-info',
        },
        {
            label: t('Sessions'),
            value: summary.sessionCount,
            icon: CalendarDays,
            tone: 'tone-warning',
        },
        {
            label: t('Cohort type'),
            value: t(
                selected.mode === 'cohort'
                    ? 'Scheduled'
                    : 'Self-paced learning',
            ),
            icon: Clock3,
            tone: 'tone-warning',
        },
    ];
    const rowActions = (r: Registration) => {
        const actions: DataAction[] = [];
        if (r.grant_id !== null)
            actions.push({
                label: t('Completion record'),
                run: () => router.get(root + '/completions/' + r.grant_id),
            });
        if (r.state === 'requested')
            for (const action of ['approve', 'reject'] as const)
                actions.push({
                    label: t(decisionLabels[action]),
                    run: () =>
                        setDecision({
                            url: base + '/registrations/' + r.id + '/decision',
                            action,
                            name: r.name,
                        }),
                });
        if (r.grant_id !== null && r.grant_state !== 'revoked')
            for (const action of r.grant_state === 'active'
                ? (['suspend', 'revoke'] as const)
                : (['resume', 'revoke'] as const))
                actions.push({
                    label: t(decisionLabels[action]),
                    danger: action === 'revoke',
                    run: () =>
                        setDecision({
                            url: base + '/grants/' + r.grant_id + '/change',
                            action,
                            name: r.name,
                        }),
                });
        return actions;
    };
    return (
        <div className="learning-cohort-workspace">
            <Panel
                title={
                    <span className="learning-card-title">
                        <span className="v-icon-tile tone-info">
                            <GraduationCap size={20} />
                        </span>
                        {selected.title}
                    </span>
                }
                description={
                    t(
                        selected.mode === 'cohort'
                            ? 'Cohort learning'
                            : 'Self-paced learning',
                    ) +
                    ' · ' +
                    selected.locale.toUpperCase()
                }
                actions={
                    <div className="learning-toolbar">
                        <span>
                            {selected.starts_at
                                ? f.date(selected.starts_at)
                                : t('Flexible access')}
                            {selected.ends_at
                                ? ' – ' + f.date(selected.ends_at)
                                : ''}
                        </span>
                        {selected.state === 'draft' ? (
                            <Button
                                size="sm"
                                variant="primary"
                                onClick={() =>
                                    router.post(
                                        base + '/' + selected.id + '/open',
                                    )
                                }
                            >
                                {t('Open registration')}
                            </Button>
                        ) : selected.state === 'open' ? (
                            <Button
                                size="sm"
                                onClick={() =>
                                    setDecision({
                                        url:
                                            base + '/' + selected.id + '/close',
                                        action: 'close',
                                        name: selected.title,
                                    })
                                }
                            >
                                {t('Close registration')}
                            </Button>
                        ) : (
                            <span>{t(status[selected.state])}</span>
                        )}
                    </div>
                }
            >
                <div className="learning-cohort-metrics">
                    {metrics.map(({ label, value, icon: Icon, tone }) => (
                        <div key={label}>
                            <span className={'v-icon-tile is-sm ' + tone}>
                                <Icon size={17} />
                            </span>
                            <div>
                                <small>{label}</small>
                                <strong>{value}</strong>
                            </div>
                        </div>
                    ))}
                </div>
            </Panel>
            <div className="learning-cohort-columns">
                <section>
                    <TabList
                        id="cohort-tabs"
                        label={t('Cohort')}
                        attached
                        value={section}
                        items={
                            [
                                {
                                    id: 'participants',
                                    label: t('Participants'),
                                    icon: Users,
                                    badge: summary.registrationTotal,
                                    href: route('participants'),
                                },
                                {
                                    id: 'sessions',
                                    label: t('Sessions'),
                                    icon: CalendarDays,
                                    badge: summary.sessionCount,
                                    href: sessionUrl,
                                },
                                {
                                    id: 'registration',
                                    label: t('Registration'),
                                    icon: ClipboardCheck,
                                    href: route('registration'),
                                },
                                {
                                    id: 'attendance',
                                    label: t('Attendance'),
                                    icon: ClipboardList,
                                    href:
                                        sessionUrl +
                                        (summary.recentSessionId
                                            ? '&session=' +
                                              summary.recentSessionId +
                                              '&tab=attendance'
                                            : ''),
                                },
                            ] as const
                        }
                    />
                    <div
                        className="learning-session-panel"
                        role="tabpanel"
                        id="cohort-panel"
                    >
                        {section === 'participants' ? (
                            <DataTable
                                id={'learning-cohort-' + selected.id}
                                rows={registrations.rows}
                                exportCurrentPage
                                title={t('Participants')}
                                heading={
                                    <span className="sr-only">
                                        {t('Participants')}
                                    </span>
                                }
                                buildActions={
                                    selected.state === 'open' ? (
                                        <Button
                                            size="sm"
                                            variant="primary"
                                            onClick={() =>
                                                void navigator.clipboard
                                                    .writeText(
                                                        window.location.origin +
                                                            registrationUrl,
                                                    )
                                                    .then(() => setCopied(true))
                                                    .catch(() =>
                                                        setCopied(false),
                                                    )
                                            }
                                        >
                                            {t(
                                                copied
                                                    ? 'Copied'
                                                    : 'Copy registration link',
                                            )}
                                        </Button>
                                    ) : undefined
                                }
                                tools={
                                    <Combobox
                                        label={t('Status')}
                                        value={registrationStatus}
                                        options={[
                                            {
                                                value: 'all',
                                                label: t('All statuses'),
                                            },
                                            ...(
                                                [
                                                    'requested',
                                                    'approved',
                                                    'rejected',
                                                ] as const
                                            ).map((value) => ({
                                                value,
                                                label: t(status[value]),
                                            })),
                                        ]}
                                        onChange={(value) =>
                                            router.get(
                                                base,
                                                {
                                                    offering: selected.id,
                                                    section: 'participants',
                                                    registrationSearch,
                                                    registrationStatus: value,
                                                },
                                                { preserveScroll: true },
                                            )
                                        }
                                    />
                                }
                                columns={[
                                    {
                                        key: 'name',
                                        label: t('Participant'),
                                        value: (r) => r.name,
                                        sortable: false,
                                        phone: 'title',
                                        render: (r) => (
                                            <span className="learning-cohort-person">
                                                <PersonAvatar
                                                    person={{
                                                        id: r.user_id,
                                                        name: r.name,
                                                    }}
                                                    size={28}
                                                />
                                                <span>
                                                    <strong>{r.name}</strong>
                                                    <small>{r.email}</small>
                                                </span>
                                            </span>
                                        ),
                                    },
                                    {
                                        key: 'seat',
                                        label: t('Seat'),
                                        value: (r) => t(status[r.state]),
                                        sortable: false,
                                        phone: 'meta',
                                        render: (r) => (
                                            <span
                                                className="learning-cohort-badge"
                                                data-good={
                                                    r.state === 'approved'
                                                }
                                            >
                                                {t(
                                                    r.state === 'requested'
                                                        ? 'Pending'
                                                        : status[r.state],
                                                )}
                                            </span>
                                        ),
                                    },
                                    {
                                        key: 'access',
                                        label: t('Access'),
                                        value: (r) =>
                                            r.access_state
                                                ? t(status[r.access_state])
                                                : '—',
                                        sortable: false,
                                        phone: 'meta',
                                    },
                                    {
                                        key: 'progress',
                                        label: t('Progress'),
                                        value: (r) =>
                                            r.grant_id === null
                                                ? null
                                                : r.completed +
                                                  ' / ' +
                                                  summary.lessonCount,
                                        sortable: false,
                                        render: (r) =>
                                            r.grant_id === null ? (
                                                '—'
                                            ) : (
                                                <span className="learning-cohort-progress">
                                                    <progress
                                                        value={Number(
                                                            r.completed,
                                                        )}
                                                        max={Math.max(
                                                            1,
                                                            summary.lessonCount,
                                                        )}
                                                    />
                                                    <small>
                                                        {r.completed}/
                                                        {summary.lessonCount}
                                                    </small>
                                                </span>
                                            ),
                                    },
                                    {
                                        key: 'attendance',
                                        label: t('Attendance'),
                                        value: (r) =>
                                            Number(r.attendance_recorded) > 0
                                                ? r.attendance_attended +
                                                  ' / ' +
                                                  r.attendance_recorded
                                                : null,
                                        sortable: false,
                                        render: (r) =>
                                            Number(r.attendance_recorded) > 0
                                                ? r.attendance_attended +
                                                  '/' +
                                                  r.attendance_recorded
                                                : '—',
                                    },
                                ]}
                                actions={rowActions}
                                pageSizes={[10, 20, 50]}
                                maxPageSize={50}
                                serverState={{
                                    total: registrations.total,
                                    page: registrations.page,
                                    perPage: registrations.perPage ?? 10,
                                    search: registrationSearch,
                                }}
                                onQueryChange={(q) =>
                                    router.get(
                                        base,
                                        {
                                            offering: selected.id,
                                            section: 'participants',
                                            registrationSearch: q.search,
                                            registrationStatus,
                                            registrationPage: q.page,
                                            registrationPerPage: q.perPage,
                                        },
                                        {
                                            preserveState: true,
                                            preserveScroll: true,
                                            replace: true,
                                        },
                                    )
                                }
                                empty={t('No registration requests yet.')}
                            />
                        ) : (
                            <div className="learning-form">
                                <section className="learning-question">
                                    <div className="learning-toolbar">
                                        <strong>{t('Completion rules')}</strong>
                                        <span className="learning-spacer" />
                                        {selected.state === 'draft' ? (
                                            <Combobox
                                                label={t('Completion rules')}
                                                value={
                                                    completionPolicy?.rule ??
                                                    'none'
                                                }
                                                options={[
                                                    {
                                                        value: 'none',
                                                        label: t(
                                                            'No completion record',
                                                        ),
                                                    },
                                                    {
                                                        value: 'lessons',
                                                        label: t('All lessons'),
                                                    },
                                                    {
                                                        value: 'summative',
                                                        label: t(
                                                            'All lessons and summative passes',
                                                        ),
                                                    },
                                                ]}
                                                onChange={(rule) =>
                                                    router.post(
                                                        base +
                                                            '/' +
                                                            selected.id +
                                                            '/completion-policy',
                                                        { rule },
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    )
                                                }
                                            />
                                        ) : (
                                            <span>
                                                {t(
                                                    completionPolicy?.rule ===
                                                        'summative'
                                                        ? 'All lessons and summative passes'
                                                        : completionPolicy?.rule ===
                                                            'lessons'
                                                          ? 'All lessons'
                                                          : 'No completion record',
                                                )}
                                            </span>
                                        )}
                                    </div>
                                    {completionPolicy?.frozen && (
                                        <small>
                                            {t('Published rule')} ·{' '}
                                            {
                                                completionPolicy.requiredAssessments
                                            }{' '}
                                            {t('Assessments')}
                                        </small>
                                    )}
                                </section>
                                <PaidOfferingPolicy
                                    key={selected.id}
                                    base={base}
                                    offering={selected.id}
                                    draft={selected.state === 'draft'}
                                    mode={selected.mode}
                                    policy={paidPolicy}
                                    seats={paidSeats}
                                />
                                <FacilitatorPanel
                                    rows={facilitators}
                                    base={base}
                                    offering={selected.id}
                                />
                                {selected.state !== 'draft' && (
                                    <section className="learning-question">
                                        <div className="learning-toolbar">
                                            <a
                                                className="learning-link"
                                                href={registrationUrl}
                                                target="_blank"
                                                rel="noreferrer"
                                            >
                                                {t('Registration page')}{' '}
                                                <ExternalLink size={13} />
                                            </a>
                                            <Button
                                                size="sm"
                                                onClick={() =>
                                                    void navigator.clipboard
                                                        .writeText(
                                                            window.location
                                                                .origin +
                                                                registrationUrl,
                                                        )
                                                        .then(() =>
                                                            setCopied(true),
                                                        )
                                                        .catch(() =>
                                                            setCopied(false),
                                                        )
                                                }
                                            >
                                                {t(
                                                    copied
                                                        ? 'Copied'
                                                        : 'Copy link',
                                                )}
                                            </Button>
                                        </div>
                                    </section>
                                )}
                            </div>
                        )}
                    </div>
                </section>
                <aside className="learning-form">
                    <Panel
                        title={
                            <span className="learning-card-title">
                                <CalendarDays size={17} />
                                {t('Next session')}
                            </span>
                        }
                    >
                        {next ? (
                            <div className="learning-form">
                                <span className="learning-card-title">
                                    <span className="v-icon-tile tone-info is-sm">
                                        <Video size={18} />
                                    </span>
                                    <strong>{nextTitle}</strong>
                                </span>
                                <small>
                                    {new Intl.DateTimeFormat(f.locale, {
                                        timeZone: next.timezone,
                                        dateStyle: 'medium',
                                    }).format(new Date(next.startsAt))}{' '}
                                    ·{' '}
                                    {new Intl.DateTimeFormat(f.locale, {
                                        timeZone: next.timezone,
                                        timeStyle: 'short',
                                    }).format(new Date(next.startsAt))}
                                    –
                                    {new Intl.DateTimeFormat(f.locale, {
                                        timeZone: next.timezone,
                                        timeStyle: 'short',
                                    }).format(new Date(next.endsAt))}{' '}
                                    · {next.timezone}
                                </small>
                                <span className="learning-card-title">
                                    <PersonAvatar
                                        person={{
                                            id: next.instructorId ?? 0,
                                            name:
                                                facilitators.find(
                                                    (i) =>
                                                        i.id ===
                                                        next.instructorId,
                                                )?.name ?? t('Not assigned'),
                                        }}
                                        size={26}
                                    />
                                    {facilitators.find(
                                        (i) => i.id === next.instructorId,
                                    )?.name ?? t('Not assigned')}
                                </span>
                                <Link
                                    className="learning-link"
                                    href={sessionUrl + '&session=' + next.id}
                                >
                                    {t('View session')} <ArrowRight size={14} />
                                </Link>
                            </div>
                        ) : (
                            <Link className="learning-link" href={sessionUrl}>
                                {t('Schedule a session')}{' '}
                                <ArrowRight size={14} />
                            </Link>
                        )}
                    </Panel>
                    <Panel
                        title={
                            <span className="learning-card-title">
                                <Users size={17} />
                                {t('Seat allocation')}
                            </span>
                        }
                    >
                        <div className="learning-cohort-seat-grid">
                            <div>
                                <small>{t('Confirmed seats')}</small>
                                <strong>{summary.confirmed}</strong>
                            </div>
                            <div>
                                <small>{t('Held seats')}</small>
                                <strong>{summary.held}</strong>
                            </div>
                            <div>
                                <small>{t('Remaining')}</small>
                                <strong>{summary.remaining ?? '—'}</strong>
                            </div>
                        </div>
                        {selected.capacity !== null && (
                            <progress
                                className="learning-seat-meter"
                                value={summary.confirmed + summary.held}
                                max={selected.capacity}
                            />
                        )}
                    </Panel>
                    <Panel
                        title={
                            <span className="learning-card-title">
                                <ClipboardCheck size={17} />
                                {t('Registration')}
                            </span>
                        }
                        actions={
                            <Link
                                className="learning-link"
                                href={route('registration')}
                            >
                                {t('Edit')}
                            </Link>
                        }
                    >
                        <div className="learning-toolbar">
                            <small>{t('Registration payment')}</small>
                            <span
                                className="learning-cohort-badge"
                                data-good={!paidPolicy}
                            >
                                {paidPolicy
                                    ? f.money(
                                          paidPolicy.total,
                                          paidPolicy.currency,
                                          paidPolicy.minorUnits,
                                      )
                                    : t('Free registration')}
                            </span>
                        </div>
                        {paidPolicy && (
                            <Link
                                className="learning-link"
                                href={base + '/' + selected.id + '/paid-seats'}
                            >
                                {t('Review paid seats')}
                            </Link>
                        )}
                        {selected.state !== 'draft' && (
                            <a
                                className="learning-link"
                                href={registrationUrl}
                                target="_blank"
                                rel="noreferrer"
                            >
                                {t('Registration page')}{' '}
                                <ExternalLink size={13} />
                            </a>
                        )}
                    </Panel>
                    <Panel
                        title={
                            <span className="learning-card-title">
                                <Clock3 size={17} />
                                {t('Access period')}
                            </span>
                        }
                    >
                        <div className="learning-form">
                            <small>
                                {t('Start date')}:{' '}
                                {selected.starts_at
                                    ? f.dateTime(selected.starts_at)
                                    : t('Flexible access')}
                            </small>
                            <small>
                                {t('Access ends')}:{' '}
                                {selected.ends_at
                                    ? f.dateTime(selected.ends_at)
                                    : '—'}
                            </small>
                        </div>
                    </Panel>
                </aside>
            </div>
        </div>
    );
}
export default function Offerings({
    organization,
    offerings,
    selected,
    registrations,
    creation,
    facilitators,
    completionPolicy,
    paidPolicy,
    paidSeats,
    cohortSummary,
    registrationSearch,
    registrationStatus,
    section,
}: {
    organization: Organization;
    facilitators: Facilitator[];
    paidPolicy: PaidPolicy | null;
    paidSeats: Record<string, number>;
    cohortSummary: CohortSummary | null;
    registrationSearch: string;
    registrationStatus: string;
    section: 'participants' | 'registration';
    completionPolicy: {
        rule: 'lessons' | 'summative';
        frozen: boolean;
        requiredAssessments: number;
    } | null;
    offerings: Page<Offering>;
    selected: Offering | null;
    registrations: Page<Registration>;
    creation: Creation | null;
}) {
    const { t } = useT(),
        base = '/work/' + organization.slug + '/learning/offerings';
    const [decision, setDecision] = useState<Decision | null>(null);
    return (
        <div className="learning-workspace">
            <Head title={t('Offerings & cohorts')} />
            <div className="learning-toolbar">
                <Link
                    href={
                        selected
                            ? base
                            : '/work/' + organization.slug + '/learning'
                    }
                    className="learning-link"
                >
                    <ArrowLeft size={15} />
                    {t(selected ? 'Offerings & cohorts' : 'Learning')}
                </Link>
                <span className="learning-spacer" />
                <Link
                    className="learning-link"
                    href={'/work/' + organization.slug + '/learning/curriculum'}
                >
                    {t('Programmes & courses')} <ArrowRight size={15} />
                </Link>
            </div>
            {creation && <NewOffering creation={creation} base={base} />}
            {selected && cohortSummary ? (
                <CohortOfferingDetail
                    organization={organization}
                    selected={selected}
                    summary={cohortSummary}
                    registrations={registrations}
                    section={section}
                    registrationSearch={registrationSearch}
                    registrationStatus={registrationStatus}
                    facilitators={facilitators}
                    completionPolicy={completionPolicy}
                    paidPolicy={paidPolicy}
                    paidSeats={paidSeats}
                    setDecision={setDecision}
                />
            ) : (
                <div className="learning-offering-columns">
                    <Panel
                        title={
                            <span className="learning-card-title">
                                <span className="v-icon-tile is-sm">
                                    <GraduationCap size={18} />
                                </span>
                                {t('Offerings & cohorts')}
                            </span>
                        }
                    >
                        {offerings.rows.length === 0 ? (
                            <p>{t('No learning offerings yet.')}</p>
                        ) : (
                            <ul className="learning-offering-list">
                                {offerings.rows.map((row) => (
                                    <li key={row.id}>
                                        <Link
                                            href={base + '?offering=' + row.id}
                                            className={
                                                selected?.id === row.id
                                                    ? 'is-selected'
                                                    : ''
                                            }
                                        >
                                            <strong>{row.title}</strong>
                                            <small>
                                                {t(
                                                    row.mode === 'cohort'
                                                        ? 'Cohort learning'
                                                        : 'Self-paced learning',
                                                )}{' '}
                                                · {row.locale.toUpperCase()}
                                            </small>
                                            <small>
                                                {t(status[row.state])} ·{' '}
                                                {row.confirmed ?? 0}
                                                {row.capacity !== null
                                                    ? ' / ' + row.capacity
                                                    : ''}{' '}
                                                {t('Confirmed seats')}
                                            </small>
                                            {row.capacity !== null && (
                                                <progress
                                                    className="learning-seat-meter"
                                                    aria-label={t(
                                                        'Confirmed seats',
                                                    )}
                                                    max={row.capacity}
                                                    value={row.confirmed ?? 0}
                                                />
                                            )}
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}
                        <div className="learning-actions">
                            <Button
                                size="sm"
                                disabled={offerings.page <= 1}
                                onClick={() =>
                                    router.get(base, {
                                        page: offerings.page - 1,
                                    })
                                }
                            >
                                {t('Previous')}
                            </Button>
                            <small>
                                {offerings.page} / {offerings.lastPage}
                            </small>
                            <Button
                                size="sm"
                                disabled={offerings.page >= offerings.lastPage}
                                onClick={() =>
                                    router.get(base, {
                                        page: offerings.page + 1,
                                    })
                                }
                            >
                                {t('Next')}
                            </Button>
                        </div>
                    </Panel>
                    <Panel title={t('Registration desk')}>
                        <p>
                            {t(
                                'Select an offering to manage its registrations and access.',
                            )}
                        </p>
                    </Panel>
                </div>
            )}
            {decision && (
                <DecisionDialog
                    key={decision.url + decision.action}
                    decision={decision}
                    close={() => setDecision(null)}
                />
            )}
        </div>
    );
}
