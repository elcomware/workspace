import { Head, router, useForm, usePage } from '@inertiajs/react';
import {
    ChevronLeft,
    ChevronRight,
    Search,
    Mail,
    MailPlus,
    Clock3,
    CheckCircle2,
    Ban,
    CalendarClock,
    X,
} from 'lucide-react';
import { useState } from 'react';
import {
    RemotePick,
    type Choice,
} from '@Modules/Access/resources/js/Components/RemotePick';
import { Button } from '@/components/design-system/Button';
import { Panel } from '@/components/design-system/Panel';
import { Combobox } from '@/components/design-system/Controls';
import { NativeModalFrame } from '@/components/design-system/NativeModalFrame';
import InputError from '@/components/input-error';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import '@Modules/Access/resources/css/role-directory.css';

type State = 'pending' | 'accepted' | 'expired' | 'revoked';
type Row = {
    id: number;
    email: string;
    role: string;
    unit: string | null;
    team: string | null;
    inviter: string;
    created: string;
    expires: string;
    accepted: string | null;
    revoked: string | null;
    state: State;
};
type Register = {
    stats: Record<State, number>;
    rows: Row[];
    selected: Row | null;
    search: string;
    state: State | 'all';
    page: number;
    perPage: number;
    total: number;
};
const labels = {
    pending: 'Staff invitation pending',
    accepted: 'Staff invitation accepted',
    expired: 'Staff invitation expired',
    revoked: 'Staff invitation revoked',
} as const;
const totals = {
    pending: 'Staff invitations pending',
    accepted: 'Staff invitations accepted',
    expired: 'Staff invitations expired',
    revoked: 'Staff invitations revoked',
} as const;
const icons = {
    pending: Clock3,
    accepted: CheckCircle2,
    expired: CalendarClock,
    revoked: Ban,
};

function RevokeDialog({
    path,
    invite,
    close,
}: {
    path: string;
    invite: Row;
    close: () => void;
}) {
    const { t } = useT();
    const form = useForm({ reason: '' });
    const [problem, setProblem] = useState('');
    return (
        <NativeModalFrame
            className="access-role-modal"
            aria-labelledby="revoke-staff-invite-title"
            onRequestClose={() => !form.processing && close()}
        >
            <header className="access-role-modal-head">
                <h2 id="revoke-staff-invite-title" className="ew-modal-title">
                    <Ban size={19} />
                    {t('Revoke staff invitation')}
                </h2>
                <Button
                    variant="icon"
                    aria-label={t('Close')}
                    disabled={form.processing}
                    onClick={close}
                >
                    <X size={16} />
                </Button>
            </header>
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    setProblem('');
                    form.delete(path + '/' + invite.id, {
                        preserveScroll: true,
                        onSuccess: close,
                        onError: (errors) =>
                            setProblem(Object.values(errors)[0] ?? ''),
                    });
                }}
            >
                <div className="access-role-modal-fields">
                    <strong>{invite.email}</strong>
                    <p>
                        {t(
                            'The invitation link will stop working. Existing accounts and memberships are not changed.',
                        )}
                    </p>
                    <label htmlFor="staff-invite-reason">{t('Reason')}</label>
                    <textarea
                        id="staff-invite-reason"
                        rows={3}
                        maxLength={500}
                        required
                        data-dialog-initial-focus
                        value={form.data.reason}
                        onChange={(e) => form.setData('reason', e.target.value)}
                    />
                    <InputError message={form.errors.reason ?? problem} />
                </div>
                <footer className="access-role-modal-foot">
                    <Button disabled={form.processing} onClick={close}>
                        {t('Cancel')}
                    </Button>
                    <Button
                        type="submit"
                        variant="danger"
                        loading={form.processing}
                        disabled={!form.data.reason.trim()}
                    >
                        {t('Revoke invitation')}
                    </Button>
                </footer>
            </form>
        </NativeModalFrame>
    );
}

function InviteWizard({
    path,
    close,
    canInviteTeam,
}: {
    path: string;
    close: () => void;
    canInviteTeam: boolean;
}) {
    const { t } = useT(),
        format = useFormat();
    const [step, setStep] = useState(0);
    const [choice, setChoice] = useState<Choice | null>(null);
    const [scope, setScope] = useState<'organization' | 'unit' | 'team'>(
        'organization',
    );
    const [scopeChoice, setScopeChoice] = useState<Choice | null>(null);
    const [problem, setProblem] = useState('');
    const form = useForm({
        email: '',
        role_id: null as number | null,
        unit_id: null as number | null,
        team_id: null as number | null,
        expires_days: 7,
        send: true,
    });
    const steps = ['Identity', 'Role & access', 'Review'] as const;
    const complete =
        step === 0
            ? !!form.data.email.trim()
            : !!choice && (scope === 'organization' || !!scopeChoice);
    const daysLabel = (days: number) =>
        t(days === 1 ? ':count day' : ':count days', {
            count: format.number(days),
        });
    function submit(event: React.FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!complete || form.processing) return;
        setProblem('');
        if (step < 2) {
            setStep(step + 1);
            return;
        }
        form.post(path.replace('/staff-invitations', '/invitations'), {
            preserveScroll: true,
            onSuccess: close,
            onError: (errors) => {
                setProblem(Object.values(errors)[0] ?? '');
                if (errors.email) setStep(0);
                else if (
                    errors.role_id ||
                    errors.expires_days ||
                    errors.unit_id ||
                    errors.team_id ||
                    Object.hasOwn(errors, 'scope')
                )
                    setStep(1);
            },
        });
    }
    return (
        <NativeModalFrame
            className="access-role-modal access-invite-wizard"
            aria-labelledby="invite-wizard-title"
            onRequestClose={() => !form.processing && close()}
        >
            <header className="access-role-modal-head">
                <h2 id="invite-wizard-title" className="ew-modal-title">
                    <MailPlus size={19} />
                    {t('Invite staff')}
                </h2>
                <Button
                    variant="icon"
                    aria-label={t('Close')}
                    disabled={form.processing}
                    onClick={close}
                >
                    <X size={16} />
                </Button>
            </header>
            <ol
                className="access-invite-steps"
                aria-label={t('Invitation steps')}
            >
                {steps.map((label, index) => (
                    <li
                        key={label}
                        aria-current={index === step ? 'step' : undefined}
                        data-complete={index < step}
                    >
                        <span>{index + 1}</span>
                        {t(label)}
                    </li>
                ))}
            </ol>
            <form onSubmit={submit}>
                <div className="access-role-modal-fields">
                    {step === 0 ? (
                        <>
                            <label htmlFor="invite-email">
                                {t('Member email')}
                            </label>
                            <input
                                className="access-invite-input"
                                id="invite-email"
                                type="email"
                                required
                                maxLength={254}
                                autoComplete="email"
                                data-dialog-initial-focus
                                value={form.data.email}
                                onChange={(e) =>
                                    form.setData('email', e.target.value)
                                }
                            />
                            <p>
                                {t(
                                    'The recipient signs in and verifies this email before joining. No password is chosen for them.',
                                )}
                            </p>
                            <InputError message={form.errors.email} />
                        </>
                    ) : step === 1 ? (
                        <>
                            <RemotePick
                                path={path}
                                kind="role"
                                label={t('Role')}
                                value={choice}
                                onChange={(role) => {
                                    setChoice(role);
                                    form.setData(
                                        'role_id',
                                        role?.value ?? null,
                                    );
                                }}
                            />
                            <p>
                                {t(
                                    'Only roles you are authorised to assign are available here.',
                                )}
                            </p>
                            <label>{t('Access scope')}</label>
                            <Combobox
                                label={t('Access scope')}
                                value={scope}
                                options={[
                                    {
                                        value: 'organization',
                                        label: t('Organisation-wide'),
                                    },
                                    {
                                        value: 'unit',
                                        label: t('Business unit'),
                                    },
                                    ...(canInviteTeam
                                        ? [{ value: 'team', label: t('Team') }]
                                        : []),
                                ]}
                                onChange={(value) => {
                                    if (
                                        value !== 'organization' &&
                                        value !== 'unit' &&
                                        value !== 'team'
                                    )
                                        return;
                                    setScope(value);
                                    setScopeChoice(null);
                                    form.setData((data) => ({
                                        ...data,
                                        unit_id: null,
                                        team_id: null,
                                    }));
                                }}
                            />
                            {scope !== 'organization' && (
                                <RemotePick
                                    key={scope}
                                    path={path}
                                    kind={scope}
                                    label={t(
                                        scope === 'unit'
                                            ? 'Business unit'
                                            : 'Team',
                                    )}
                                    value={scopeChoice}
                                    onChange={(target) => {
                                        setScopeChoice(target);
                                        form.setData((data) => ({
                                            ...data,
                                            unit_id:
                                                scope === 'unit'
                                                    ? (target?.value ?? null)
                                                    : null,
                                            team_id:
                                                scope === 'team'
                                                    ? (target?.value ?? null)
                                                    : null,
                                        }));
                                    }}
                                />
                            )}
                            {scope === 'team' && (
                                <p>
                                    {t(
                                        'Accepting this invitation also joins the selected team.',
                                    )}
                                </p>
                            )}
                            <label>{t('Link expires in')}</label>
                            <Combobox
                                label={t('Link expires in')}
                                value={String(form.data.expires_days)}
                                options={[1, 3, 7, 14, 30].map((days) => ({
                                    value: String(days),
                                    label: daysLabel(days),
                                }))}
                                onChange={(days) =>
                                    form.setData('expires_days', Number(days))
                                }
                            />
                            <InputError
                                message={
                                    form.errors.role_id ??
                                    form.errors.expires_days
                                }
                            />
                        </>
                    ) : (
                        <>
                            <dl className="access-invite-review">
                                <dt>{t('Member email')}</dt>
                                <dd>{form.data.email}</dd>
                                <dt>{t('Role')}</dt>
                                <dd>{choice?.label}</dd>
                                <dt>{t('Access scope')}</dt>
                                <dd>
                                    {scope === 'organization'
                                        ? t('Organisation-wide')
                                        : t(
                                              scope === 'unit'
                                                  ? 'Business unit'
                                                  : 'Team',
                                          ) +
                                          ': ' +
                                          scopeChoice?.label}
                                </dd>
                                <dt>{t('Link expires in')}</dt>
                                <dd>{daysLabel(form.data.expires_days)}</dd>
                                <dt>{t('Invitation delivery')}</dt>
                                <dd>{t('Email invitation')}</dd>
                            </dl>
                            <p>
                                {t(
                                    'Access begins only when the verified recipient accepts the invitation.',
                                )}
                            </p>
                        </>
                    )}
                    {problem && <InputError message={problem} />}
                </div>
                <footer className="access-role-modal-foot">
                    {step > 0 && (
                        <Button
                            disabled={form.processing}
                            onClick={() => {
                                setProblem('');
                                setStep(step - 1);
                            }}
                        >
                            {t('Back')}
                        </Button>
                    )}
                    <Button disabled={form.processing} onClick={close}>
                        {t('Cancel')}
                    </Button>
                    <Button
                        type="submit"
                        variant="primary"
                        disabled={!complete}
                        loading={form.processing}
                    >
                        {t(step === 2 ? 'Send staff invitation' : 'Next')}
                    </Button>
                </footer>
            </form>
        </NativeModalFrame>
    );
}

export default function StaffInvitations({
    organization,
    register,
    canRevoke,
    canCreate,
    canInviteTeam,
}: {
    organization: { slug: string; name: string };
    register: Register;
    canRevoke: boolean;
    canCreate: boolean;
    canInviteTeam: boolean;
}) {
    const { t } = useT(),
        format = useFormat();
    const path = '/work/' + organization.slug + '/access/staff-invitations';
    const [search, setSearch] = useState(register.search);
    const [revoking, setRevoking] = useState(false);
    const initialNew =
        new URL(usePage().url, 'https://workspace.invalid').searchParams.get(
            'new',
        ) === '1';
    const [creating, setCreating] = useState(canCreate && initialNew);
    const selected = register.selected;
    const visit = (
        query: Partial<{
            search: string;
            state: string;
            page: number;
            invitation: number | null;
        }>,
    ) =>
        router.get(
            path,
            {
                search: register.search,
                state: register.state,
                page: register.page,
                ...query,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    return (
        <>
            <Head title={t('Staff invitations')} />
            <div className="access-role-desk access-staff-desk">
                <div className="access-assignment-grid">
                    <div className="access-staff-main">
                        <div
                            className="access-staff-summary access-invitation-summary"
                            aria-label={t('Invitation status')}
                        >
                            {(
                                [
                                    'pending',
                                    'accepted',
                                    'expired',
                                    'revoked',
                                ] as const
                            ).map((state) => {
                                const Icon = icons[state];
                                return (
                                    <button
                                        key={state}
                                        className="access-staff-stat"
                                        type="button"
                                        data-state={state}
                                        aria-pressed={register.state === state}
                                        onClick={() =>
                                            visit({
                                                state:
                                                    register.state === state
                                                        ? 'all'
                                                        : state,
                                                page: 1,
                                                invitation: null,
                                            })
                                        }
                                    >
                                        <span>
                                            <Icon
                                                size={16}
                                                aria-hidden="true"
                                            />
                                            {t(totals[state])}
                                        </span>
                                        <strong>
                                            {format.number(
                                                register.stats[state],
                                            )}
                                        </strong>
                                    </button>
                                );
                            })}
                        </div>
                        <Panel
                            title={
                                <span className="access-role-title-label">
                                    <Mail size={19} />
                                    {t('Staff invitations')} (
                                    {format.number(register.total)})
                                </span>
                            }
                            actions={
                                canCreate && (
                                    <Button
                                        size="sm"
                                        variant="primary"
                                        onClick={() => setCreating(true)}
                                    >
                                        <MailPlus size={16} />
                                        {t('Invite staff')}
                                    </Button>
                                )
                            }
                        >
                            <div className="access-role-toolbar">
                                <form
                                    className="access-role-search"
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        visit({
                                            search,
                                            page: 1,
                                            invitation: null,
                                        });
                                    }}
                                >
                                    <Search size={16} />
                                    <input
                                        type="search"
                                        aria-label={t('Search invitations')}
                                        placeholder={t('Search invitations')}
                                        value={search}
                                        onChange={(e) =>
                                            setSearch(e.target.value)
                                        }
                                    />
                                    <Button size="sm" type="submit">
                                        {t('Search')}
                                    </Button>
                                </form>
                                <Combobox
                                    label={t('Status')}
                                    value={register.state}
                                    options={[
                                        {
                                            value: 'all',
                                            label: t('All statuses'),
                                        },
                                        ...Object.entries(labels).map(
                                            ([value, label]) => ({
                                                value,
                                                label: t(label),
                                            }),
                                        ),
                                    ]}
                                    onChange={(state) =>
                                        visit({
                                            state,
                                            page: 1,
                                            invitation: null,
                                        })
                                    }
                                />
                            </div>
                            <div className="access-role-items">
                                {register.rows.map((row) => (
                                    <button
                                        className="access-role-item"
                                        type="button"
                                        key={row.id}
                                        aria-pressed={selected?.id === row.id}
                                        onClick={() =>
                                            visit({ invitation: row.id })
                                        }
                                    >
                                        <span className="access-role-symbol">
                                            <Mail size={18} />
                                        </span>
                                        <span>
                                            <strong>{row.email}</strong>
                                            <small>
                                                {row.role} ·{' '}
                                                {format.date(row.expires)}
                                            </small>
                                        </span>
                                        <span
                                            className="access-assignment-state"
                                            data-state={row.state}
                                        >
                                            {t(labels[row.state])}
                                        </span>
                                    </button>
                                ))}
                                {!register.rows.length && (
                                    <p className="access-role-note">
                                        {t('No matching staff invitations')}
                                    </p>
                                )}
                            </div>
                            <div className="access-role-pager">
                                <Button
                                    size="sm"
                                    disabled={register.page <= 1}
                                    aria-label={t('Previous page')}
                                    onClick={() =>
                                        visit({
                                            page: register.page - 1,
                                            invitation: null,
                                        })
                                    }
                                >
                                    <ChevronLeft size={16} />
                                </Button>
                                <span>
                                    {format.number(register.page)} /{' '}
                                    {format.number(
                                        Math.max(
                                            1,
                                            Math.ceil(
                                                register.total /
                                                    register.perPage,
                                            ),
                                        ),
                                    )}
                                </span>
                                <Button
                                    size="sm"
                                    disabled={
                                        register.page * register.perPage >=
                                        register.total
                                    }
                                    aria-label={t('Next page')}
                                    onClick={() =>
                                        visit({
                                            page: register.page + 1,
                                            invitation: null,
                                        })
                                    }
                                >
                                    <ChevronRight size={16} />
                                </Button>
                            </div>
                        </Panel>
                    </div>
                    {selected && (
                        <Panel
                            title={
                                <span className="access-role-title-label">
                                    <Mail size={18} />
                                    {selected.email}
                                </span>
                            }
                            className="access-assignment-inspector"
                        >
                            <dl>
                                <dt>{t('Role')}</dt>
                                <dd>{selected.role}</dd>
                                <dt>{t('Access scope')}</dt>
                                <dd>
                                    {selected.team
                                        ? t('Team') + ': ' + selected.team
                                        : selected.unit
                                          ? t('Business unit') +
                                            ': ' +
                                            selected.unit
                                          : t('Organisation-wide')}
                                </dd>
                                <dt>{t('Status')}</dt>
                                <dd>{t(labels[selected.state])}</dd>
                                <dt>{t('Invited by')}</dt>
                                <dd>{selected.inviter}</dd>
                                <dt>{t('Created')}</dt>
                                <dd>{format.dateTime(selected.created)}</dd>
                                <dt>
                                    {t(
                                        selected.revoked
                                            ? 'Original expiry'
                                            : 'Link expires',
                                    )}
                                </dt>
                                <dd>{format.dateTime(selected.expires)}</dd>
                                {selected.accepted && (
                                    <>
                                        <dt>{t('Accepted')}</dt>
                                        <dd>
                                            {format.dateTime(selected.accepted)}
                                        </dd>
                                    </>
                                )}
                                {selected.revoked && (
                                    <>
                                        <dt>{t('Revoked')}</dt>
                                        <dd>
                                            {format.dateTime(selected.revoked)}
                                        </dd>
                                    </>
                                )}
                            </dl>
                            {selected.state === 'pending' && canRevoke && (
                                <div className="access-staff-status-actions">
                                    <Button
                                        size="sm"
                                        onClick={() => setRevoking(true)}
                                    >
                                        <Ban size={16} />
                                        {t('Revoke invitation')}
                                    </Button>
                                </div>
                            )}
                        </Panel>
                    )}
                </div>
            </div>
            {creating && canCreate && (
                <InviteWizard
                    path={path}
                    canInviteTeam={canInviteTeam}
                    close={() => {
                        setCreating(false);
                        if (initialNew) visit({ invitation: null });
                    }}
                />
            )}
            {revoking && selected && (
                <RevokeDialog
                    key={selected.id}
                    path={path}
                    invite={selected}
                    close={() => setRevoking(false)}
                />
            )}
        </>
    );
}
