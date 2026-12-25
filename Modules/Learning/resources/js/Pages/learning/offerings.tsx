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
} from 'lucide-react';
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
    name: string;
    email: string;
    state: 'requested' | 'approved' | 'rejected';
    created_at: string;
    grant_id: number | null;
    grant_state: 'active' | 'suspended' | 'revoked' | null;
    starts_at: string | null;
    ends_at: string | null;
};
type Page<T> = { rows: T[]; total: number; page: number; lastPage: number };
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
}: {
    organization: Organization;
    facilitators: Facilitator[];
    paidPolicy: PaidPolicy | null;
    paidSeats: Record<string, number>;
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
        f = useFormat(),
        base = '/work/' + organization.slug + '/learning/offerings';
    const [decision, setDecision] = useState<Decision | null>(null);
    const [copied, setCopied] = useState(false);
    return (
        <div className="learning-workspace">
            <Head title={t('Offerings & cohorts')} />
            <div className="learning-toolbar">
                <Link
                    href={'/work/' + organization.slug + '/learning'}
                    className="learning-link"
                >
                    <ArrowLeft size={15} />
                    {t('Learning')}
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
                                router.get(base, { page: offerings.page - 1 })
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
                                router.get(base, { page: offerings.page + 1 })
                            }
                        >
                            {t('Next')}
                        </Button>
                    </div>
                </Panel>
                {selected ? (
                    <Panel
                        title={selected.title}
                        description={t(status[selected.state])}
                        actions={
                            selected.state === 'draft' ? (
                                <Button
                                    variant="primary"
                                    size="sm"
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
                                                base +
                                                '/' +
                                                selected.id +
                                                '/close',
                                            action: 'close',
                                            name: selected.title,
                                        })
                                    }
                                >
                                    {t('Close registration')}
                                </Button>
                            ) : undefined
                        }
                    >
                        <div className="learning-form">
                            <section className="learning-question">
                                <div className="learning-toolbar">
                                    <strong>{t('Completion rules')}</strong>
                                    <span className="learning-spacer" />
                                    {selected.state === 'draft' ? (
                                        <Combobox
                                            label={t('Completion rules')}
                                            value={
                                                completionPolicy?.rule ?? 'none'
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
                                                    { preserveScroll: true },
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
                                        {completionPolicy.requiredAssessments}{' '}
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
                            <div className="learning-inline">
                                <Users size={17} />
                                <strong>
                                    {t('Registrations')}: {registrations.total}
                                </strong>
                                <span className="learning-spacer" />
                                <CalendarDays size={15} />
                                <span>
                                    {selected.starts_at
                                        ? f.dateTime(selected.starts_at)
                                        : t('Flexible access')}
                                    {selected.ends_at
                                        ? ' – ' + f.dateTime(selected.ends_at)
                                        : ''}
                                </span>
                            </div>
                            {selected.state === 'open' && (
                                <div className="learning-toolbar">
                                    <a
                                        href={
                                            '/portal/learning/register/' +
                                            selected.public_key
                                        }
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="learning-link"
                                    >
                                        {t('Registration page')}{' '}
                                        <ExternalLink size={14} />
                                    </a>
                                    <Button
                                        size="sm"
                                        onClick={() =>
                                            void navigator.clipboard
                                                .writeText(
                                                    window.location.origin +
                                                        '/portal/learning/register/' +
                                                        selected.public_key,
                                                )
                                                .then(() => setCopied(true))
                                                .catch(() => setCopied(false))
                                        }
                                    >
                                        {t(copied ? 'Copied' : 'Copy link')}
                                    </Button>
                                </div>
                            )}
                            {registrations.rows.length === 0 ? (
                                <p>{t('No registration requests yet.')}</p>
                            ) : (
                                <ul className="learning-offering-list">
                                    {registrations.rows.map((row) => (
                                        <li
                                            className="learning-registration-row"
                                            key={row.id}
                                        >
                                            <div>
                                                <strong>{row.name}</strong>
                                                <small>{row.email}</small>
                                                <small>
                                                    {t(status[row.state])}
                                                    {row.grant_state
                                                        ? ' · ' +
                                                          t(
                                                              status[
                                                                  row
                                                                      .grant_state
                                                              ],
                                                          )
                                                        : ''}
                                                </small>
                                            </div>
                                            <div className="learning-actions">
                                                {row.grant_id !== null && (
                                                    <Link
                                                        className="learning-link"
                                                        href={
                                                            '/work/' +
                                                            organization.slug +
                                                            '/learning/completions/' +
                                                            row.grant_id
                                                        }
                                                    >
                                                        {t('Completion record')}
                                                    </Link>
                                                )}
                                                {row.state === 'requested' &&
                                                    ['approve', 'reject'].map(
                                                        (action) => (
                                                            <Button
                                                                key={action}
                                                                size="sm"
                                                                variant={
                                                                    action ===
                                                                    'approve'
                                                                        ? 'primary'
                                                                        : 'secondary'
                                                                }
                                                                onClick={() =>
                                                                    setDecision(
                                                                        {
                                                                            url:
                                                                                base +
                                                                                '/registrations/' +
                                                                                row.id +
                                                                                '/decision',
                                                                            action: action as Decision['action'],
                                                                            name: row.name,
                                                                        },
                                                                    )
                                                                }
                                                            >
                                                                {t(
                                                                    decisionLabels[
                                                                        action as
                                                                            | 'approve'
                                                                            | 'reject'
                                                                    ],
                                                                )}
                                                            </Button>
                                                        ),
                                                    )}
                                                {row.grant_id &&
                                                    row.grant_state !==
                                                        'revoked' && (
                                                        <>
                                                            {(row.grant_state ===
                                                            'active'
                                                                ? [
                                                                      'suspend',
                                                                      'revoke',
                                                                  ]
                                                                : [
                                                                      'resume',
                                                                      'revoke',
                                                                  ]
                                                            ).map((action) => (
                                                                <Button
                                                                    key={action}
                                                                    size="sm"
                                                                    onClick={() =>
                                                                        setDecision(
                                                                            {
                                                                                url:
                                                                                    base +
                                                                                    '/grants/' +
                                                                                    row.grant_id +
                                                                                    '/change',
                                                                                action: action as Decision['action'],
                                                                                name: row.name,
                                                                            },
                                                                        )
                                                                    }
                                                                >
                                                                    {t(
                                                                        decisionLabels[
                                                                            action as
                                                                                | 'suspend'
                                                                                | 'resume'
                                                                                | 'revoke'
                                                                        ],
                                                                    )}
                                                                </Button>
                                                            ))}
                                                        </>
                                                    )}
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                            )}
                            <div className="learning-actions">
                                <Button
                                    size="sm"
                                    disabled={registrations.page <= 1}
                                    onClick={() =>
                                        router.get(base, {
                                            offering: selected.id,
                                            registrationPage:
                                                registrations.page - 1,
                                        })
                                    }
                                >
                                    {t('Previous')}
                                </Button>
                                <small>
                                    {registrations.page} /{' '}
                                    {registrations.lastPage}
                                </small>
                                <Button
                                    size="sm"
                                    disabled={
                                        registrations.page >=
                                        registrations.lastPage
                                    }
                                    onClick={() =>
                                        router.get(base, {
                                            offering: selected.id,
                                            registrationPage:
                                                registrations.page + 1,
                                        })
                                    }
                                >
                                    {t('Next')}
                                </Button>
                            </div>
                        </div>
                    </Panel>
                ) : (
                    <Panel title={t('Registration desk')}>
                        <p>
                            {t(
                                'Select an offering to manage its registrations and access.',
                            )}
                        </p>
                    </Panel>
                )}
            </div>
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
