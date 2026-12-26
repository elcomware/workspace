import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    ChevronLeft,
    ChevronRight,
    Search,
    UsersRound,
    ShieldCheck,
    UserRound,
    KeyRound,
    UserCheck,
    MailPlus,
    UserRoundX,
    History,
    X,
} from 'lucide-react';
import { useState } from 'react';
import { NativeModalFrame } from '@/components/design-system/NativeModalFrame';
import InputError from '@/components/input-error';
import { AccessEventHistory } from '@Modules/Access/resources/js/Components/AccessEventHistory';
import { Button } from '@/components/design-system/Button';
import { Panel } from '@/components/design-system/Panel';
import { Combobox } from '@/components/design-system/Controls';
import { TabList } from '@/components/design-system/TabList';
import { PersonAvatar } from '@/components/design-system/PersonAvatar';
import { useT } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import '@Modules/Access/resources/css/role-directory.css';

type Status = 'active' | 'invited' | 'suspended';
type Scope = 'organization' | 'unit' | 'team';
type Row = {
    id: number;
    name: string;
    email: string;
    status: Status;
    joined: string;
    emailVerified: boolean;
};
type Scoped = {
    id: number;
    scope: Scope;
    scopeName: string | null;
    starts: string;
    ends: string | null;
};
type Detail = Row & {
    canSuspend: boolean;
    canReactivate: boolean;
    canViewSecurity: boolean;
    canRequestReset: boolean;
    teams: { id: number; name: string; unit: string | null }[];
    roleAssignments: (Scoped & { role: string })[] | null;
    individualGrants: (Scoped & { code: string; revoked: boolean })[] | null;
};
type Register = {
    stats: Record<Status, number>;
    rows: Row[];
    selected: Detail | null;
    total: number;
    page: number;
    perPage: number;
    search: string;
    status: Status | 'all';
};
const labels = {
    active: 'Staff account active',
    invited: 'Staff account invited',
    suspended: 'Staff account suspended',
} as const;
const totalsLabels = {
    active: 'Staff accounts active',
    invited: 'Staff accounts invited',
    suspended: 'Staff accounts suspended',
} as const;
const scopeLabels = {
    organization: 'Organisation',
    unit: 'Business unit',
    team: 'Specific team',
} as const;

function MembershipStatusDialog({
    base,
    member,
    status,
    close,
}: {
    base: string;
    member: Detail;
    status: 'active' | 'suspended';
    close: () => void;
}) {
    const { t } = useT();
    const form = useForm({
        status,
        expected_status: member.status,
        reason: '',
    });
    const suspending = status === 'suspended';
    return (
        <NativeModalFrame
            className="access-role-modal"
            aria-labelledby="member-status-title"
            onRequestClose={() => !form.processing && close()}
        >
            <header className="access-role-modal-head">
                <h2 id="member-status-title" className="ew-modal-title">
                    {suspending ? (
                        <UserRoundX size={19} />
                    ) : (
                        <UserCheck size={19} />
                    )}{' '}
                    {t(
                        suspending
                            ? 'Suspend membership'
                            : 'Reactivate membership',
                    )}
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
                    form.patch(base + '/members/' + member.id + '/status', {
                        preserveScroll: true,
                        onSuccess: close,
                    });
                }}
            >
                <div className="access-role-modal-fields">
                    <div className="access-role-title-label">
                        <PersonAvatar
                            id={member.id}
                            name={member.name}
                            size={36}
                        />
                        <div>
                            <strong>{member.name}</strong>
                            <p>{member.email}</p>
                        </div>
                    </div>
                    <p>
                        {t(
                            suspending
                                ? 'This removes access to this organisation only. Roles, history and other organisation or client access are retained.'
                                : 'This restores active membership and the existing valid grants in this organisation only.',
                        )}
                    </p>
                    <label htmlFor="member-status-reason">{t('Reason')}</label>
                    <textarea
                        id="member-status-reason"
                        name="reason"
                        data-dialog-initial-focus
                        value={form.data.reason}
                        onChange={(e) => form.setData('reason', e.target.value)}
                        maxLength={500}
                        rows={3}
                        required
                    />
                    <InputError
                        message={
                            form.errors.reason ??
                            form.errors.expected_status ??
                            form.errors.status
                        }
                    />
                </div>
                <footer className="access-role-modal-foot">
                    <Button disabled={form.processing} onClick={close}>
                        {t('Cancel')}
                    </Button>
                    <Button
                        type="submit"
                        variant={suspending ? 'danger' : 'primary'}
                        loading={form.processing}
                        disabled={!form.data.reason.trim()}
                    >
                        {t(
                            suspending
                                ? 'Suspend membership'
                                : 'Reactivate membership',
                        )}
                    </Button>
                </footer>
            </form>
        </NativeModalFrame>
    );
}

function PasswordResetDialog({
    base,
    member,
    close,
}: {
    base: string;
    member: Detail;
    close: () => void;
}) {
    const { t } = useT();
    const form = useForm({ reason: '' });
    return (
        <NativeModalFrame
            className="access-role-modal"
            aria-labelledby="staff-reset-title"
            onRequestClose={() => !form.processing && close()}
        >
            <header className="access-role-modal-head">
                <h2 id="staff-reset-title" className="ew-modal-title">
                    <KeyRound size={19} />
                    {t('Send reset instructions')}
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
                onSubmit={(event) => {
                    event.preventDefault();
                    form.post(
                        base +
                            '/staff-accounts/' +
                            member.id +
                            '/password-reset',
                        { preserveScroll: true, onSuccess: close },
                    );
                }}
            >
                <div className="access-role-modal-fields">
                    <div className="access-role-title-label">
                        <PersonAvatar
                            id={member.id}
                            name={member.name}
                            size={36}
                        />
                        <div>
                            <strong>{member.name}</strong>
                            <p>{member.email}</p>
                        </div>
                    </div>
                    <p>
                        {t(
                            'The member receives a private link and chooses their own password. Their workspace access stays unchanged.',
                        )}
                    </p>
                    <label htmlFor="staff-reset-reason">{t('Reason')}</label>
                    <textarea
                        id="staff-reset-reason"
                        rows={3}
                        maxLength={500}
                        required
                        data-dialog-initial-focus
                        value={form.data.reason}
                        onChange={(event) =>
                            form.setData('reason', event.target.value)
                        }
                    />
                    <InputError message={form.errors.reason} />
                </div>
                <footer className="access-role-modal-foot">
                    <Button disabled={form.processing} onClick={close}>
                        {t('Cancel')}
                    </Button>
                    <Button
                        type="submit"
                        variant="primary"
                        disabled={!form.data.reason.trim()}
                        loading={form.processing}
                    >
                        {t('Send reset instructions')}
                    </Button>
                </footer>
            </form>
        </NativeModalFrame>
    );
}

export default function StaffAccounts({
    organization,
    register,
    canViewAudit,
    canInviteStaff,
}: {
    organization: { slug: string; name: string };
    register: Register;
    canViewAudit: boolean;
    canInviteStaff: boolean;
}) {
    const { t } = useT(),
        format = useFormat();
    const base = '/work/' + organization.slug + '/access';
    const [search, setSearch] = useState(register.search);
    const [tab, setTab] = useState<
        'account' | 'roles' | 'grants' | 'security' | 'history'
    >('account');
    const selected = register.selected;
    const [resetRequested, setResetRequested] = useState(false);
    const [statusChange, setStatusChange] = useState<
        'active' | 'suspended' | null
    >(null);
    const visit = (
        query: Partial<{
            search: string;
            status: string;
            page: number;
            member: number | null;
        }>,
    ) => {
        setTab('account');
        setResetRequested(false);
        router.get(
            base + '/staff-accounts',
            {
                search: register.search,
                status: register.status,
                page: register.page,
                ...query,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };
    const scopeOf = (item: Scoped) =>
        t(scopeLabels[item.scope]) +
        (item.scopeName ? ' · ' + item.scopeName : '');
    return (
        <>
            <Head title={t('Team accounts')} />
            <div className="access-role-desk access-staff-desk">
                <div className="access-assignment-grid">
                    <div className="access-staff-main">
                        <div
                            className="access-staff-summary"
                            aria-label={t('Account status')}
                        >
                            {(['active', 'invited', 'suspended'] as const).map(
                                (status) => (
                                    <button
                                        key={status}
                                        type="button"
                                        className="access-staff-stat"
                                        data-state={status}
                                        aria-pressed={
                                            register.status === status
                                        }
                                        onClick={() =>
                                            visit({
                                                status:
                                                    register.status === status
                                                        ? 'all'
                                                        : status,
                                                page: 1,
                                                member: null,
                                            })
                                        }
                                    >
                                        <span>
                                            {status === 'active' ? (
                                                <UserCheck size={16} />
                                            ) : status === 'invited' ? (
                                                <MailPlus size={16} />
                                            ) : (
                                                <UserRoundX size={16} />
                                            )}
                                            {t(totalsLabels[status])}
                                        </span>
                                        <strong>
                                            {format.number(
                                                register.stats[status],
                                            )}
                                        </strong>
                                    </button>
                                ),
                            )}
                        </div>
                        <Panel
                            title={
                                <span className="access-role-title-label">
                                    <UsersRound size={19} />
                                    {t('Team accounts')} (
                                    {format.number(register.total)})
                                </span>
                            }
                            actions={
                                canInviteStaff && (
                                    <Link
                                        className="v-button v-primary v-size-sm"
                                        href={base + '/staff-invitations?new=1'}
                                    >
                                        <MailPlus size={16} />
                                        {t('Invite staff')}
                                    </Link>
                                )
                            }
                        >
                            <div className="access-role-toolbar">
                                <form
                                    className="access-role-search"
                                    onSubmit={(event) => {
                                        event.preventDefault();
                                        visit({
                                            search,
                                            page: 1,
                                            member: null,
                                        });
                                    }}
                                >
                                    <Search size={16} />
                                    <input
                                        type="search"
                                        aria-label={t('Search team accounts')}
                                        value={search}
                                        placeholder={t('Search team accounts')}
                                        onChange={(event) =>
                                            setSearch(event.target.value)
                                        }
                                    />
                                    <Button size="sm" type="submit">
                                        {t('Search')}
                                    </Button>
                                </form>
                                <Combobox
                                    label={t('Status')}
                                    value={register.status}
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
                                    onChange={(status) =>
                                        visit({ status, page: 1, member: null })
                                    }
                                />
                            </div>
                            <div className="access-role-items">
                                {register.rows.map((row) => (
                                    <button
                                        key={row.id}
                                        className="access-role-item"
                                        type="button"
                                        aria-pressed={selected?.id === row.id}
                                        onClick={() =>
                                            visit({ member: row.id })
                                        }
                                    >
                                        <PersonAvatar
                                            id={row.id}
                                            name={row.name}
                                            size={34}
                                        />
                                        <span>
                                            <strong>{row.name}</strong>
                                            <small>{row.email}</small>
                                        </span>
                                        <span
                                            className="access-assignment-state"
                                            data-state={row.status}
                                        >
                                            {t(labels[row.status])}
                                        </span>
                                    </button>
                                ))}
                                {!register.rows.length && (
                                    <p className="access-role-note">
                                        {t('No matching team accounts')}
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
                                            member: null,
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
                                            member: null,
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
                            className="access-assignment-inspector access-role-inspector"
                            title={
                                <span className="access-role-title-label">
                                    <PersonAvatar
                                        id={selected.id}
                                        name={selected.name}
                                        size={38}
                                    />
                                    {selected.name}
                                </span>
                            }
                        >
                            <TabList
                                id="staff-account-inspector"
                                className="access-role-inspector-tabs access-staff-inspector-tabs"
                                label={t('Account details')}
                                attached
                                items={[
                                    {
                                        id: 'account',
                                        label: t('Account'),
                                        icon: UserRound,
                                    },
                                    ...(selected.roleAssignments !== null
                                        ? [
                                              {
                                                  id: 'roles' as const,
                                                  label: t('Roles & scope'),
                                                  icon: ShieldCheck,
                                              },
                                          ]
                                        : []),
                                    ...(selected.individualGrants !== null
                                        ? [
                                              {
                                                  id: 'grants' as const,
                                                  label: t('Permissions'),
                                                  icon: KeyRound,
                                              },
                                          ]
                                        : []),
                                    ...(selected.canViewSecurity
                                        ? [
                                              {
                                                  id: 'security' as const,
                                                  label: t('Security'),
                                                  icon: ShieldCheck,
                                              },
                                          ]
                                        : []),
                                    ...(canViewAudit
                                        ? [
                                              {
                                                  id: 'history' as const,
                                                  label: t('History'),
                                                  icon: History,
                                              },
                                          ]
                                        : []),
                                ]}
                                value={tab}
                                onChange={setTab}
                            />
                            {tab === 'account' ? (
                                <div>
                                    <dl>
                                        <dt>{t('Email')}</dt>
                                        <dd>{selected.email}</dd>
                                        <dt>{t('Status')}</dt>
                                        <dd>{t(labels[selected.status])}</dd>
                                        <dt>{t('Email verification')}</dt>
                                        <dd>
                                            {t(
                                                selected.emailVerified
                                                    ? 'Verified'
                                                    : 'Not verified',
                                            )}
                                        </dd>
                                        <dt>{t('Joined')}</dt>
                                        <dd>{format.date(selected.joined)}</dd>
                                    </dl>
                                    {(selected.canSuspend ||
                                        selected.canReactivate) && (
                                        <div className="access-staff-status-actions">
                                            <Button
                                                size="sm"
                                                onClick={() =>
                                                    setStatusChange(
                                                        selected.canSuspend
                                                            ? 'suspended'
                                                            : 'active',
                                                    )
                                                }
                                            >
                                                {selected.canSuspend ? (
                                                    <UserRoundX size={16} />
                                                ) : (
                                                    <UserCheck size={16} />
                                                )}{' '}
                                                {t(
                                                    selected.canSuspend
                                                        ? 'Suspend membership'
                                                        : 'Reactivate membership',
                                                )}
                                            </Button>
                                        </div>
                                    )}
                                    <Panel
                                        title={t('Current team memberships')}
                                    >
                                        <div className="access-role-members">
                                            {selected.teams.map((team) => (
                                                <div key={team.id}>
                                                    <UsersRound size={17} />
                                                    <span>
                                                        <strong>
                                                            {team.name}
                                                        </strong>
                                                        {team.unit && (
                                                            <small>
                                                                {team.unit}
                                                            </small>
                                                        )}
                                                    </span>
                                                </div>
                                            ))}
                                            {!selected.teams.length && (
                                                <p>
                                                    {t(
                                                        'No current team memberships',
                                                    )}
                                                </p>
                                            )}
                                        </div>
                                    </Panel>
                                </div>
                            ) : tab === 'roles' &&
                              selected.roleAssignments !== null ? (
                                <div className="access-role-inspector-body">
                                    <p className="access-role-note">
                                        {t(
                                            'Recorded role assignments. Team membership does not grant a role.',
                                        )}
                                    </p>
                                    <div className="access-role-members">
                                        {selected.roleAssignments.map(
                                            (item) => (
                                                <div key={item.id}>
                                                    <ShieldCheck size={17} />
                                                    <span>
                                                        <Link
                                                            href={
                                                                base +
                                                                '/role-assignments?assignment=' +
                                                                item.id
                                                            }
                                                        >
                                                            <strong>
                                                                {item.role}
                                                            </strong>
                                                            <ChevronRight
                                                                size={14}
                                                            />
                                                        </Link>
                                                        <small>
                                                            {scopeOf(item)}
                                                        </small>
                                                        <small>
                                                            {format.date(
                                                                item.starts,
                                                            )}{' '}
                                                            ·{' '}
                                                            {item.ends
                                                                ? format.date(
                                                                      item.ends,
                                                                  )
                                                                : t(
                                                                      'No expiry',
                                                                  )}
                                                        </small>
                                                    </span>
                                                </div>
                                            ),
                                        )}
                                        {!selected.roleAssignments.length && (
                                            <p>{t('No role assignments')}</p>
                                        )}
                                    </div>
                                    {selected.roleAssignments.length === 20 && (
                                        <p>
                                            {t(
                                                'Showing the latest 20 records.',
                                            )}
                                        </p>
                                    )}
                                </div>
                            ) : tab === 'grants' &&
                              selected.individualGrants !== null ? (
                                <div className="access-role-inspector-body">
                                    <p className="access-role-note">
                                        {t(
                                            'Recorded individual permission grants.',
                                        )}
                                    </p>
                                    <div className="access-role-members">
                                        {selected.individualGrants.map(
                                            (item) => (
                                                <div key={item.id}>
                                                    <KeyRound size={17} />
                                                    <span>
                                                        <Link
                                                            href={
                                                                base +
                                                                '/grants?grant=' +
                                                                item.id
                                                            }
                                                        >
                                                            <strong>
                                                                {item.code}
                                                            </strong>
                                                            <ChevronRight
                                                                size={14}
                                                            />
                                                        </Link>
                                                        <small>
                                                            {scopeOf(item)}
                                                        </small>
                                                        <small>
                                                            {item.revoked
                                                                ? t('Revoked')
                                                                : format.date(
                                                                      item.starts,
                                                                  ) +
                                                                  ' · ' +
                                                                  (item.ends
                                                                      ? format.date(
                                                                            item.ends,
                                                                        )
                                                                      : t(
                                                                            'No expiry',
                                                                        ))}
                                                        </small>
                                                    </span>
                                                </div>
                                            ),
                                        )}
                                        {!selected.individualGrants.length && (
                                            <p>{t('No individual grants')}</p>
                                        )}
                                    </div>
                                    {selected.individualGrants.length ===
                                        20 && (
                                        <p>
                                            {t(
                                                'Showing the latest 20 records.',
                                            )}
                                        </p>
                                    )}
                                </div>
                            ) : tab === 'security' &&
                              selected.canViewSecurity ? (
                                <div className="access-role-inspector-body">
                                    <dl>
                                        <dt>{t('Email verification')}</dt>
                                        <dd>
                                            {t(
                                                selected.emailVerified
                                                    ? 'Verified'
                                                    : 'Not verified',
                                            )}
                                        </dd>
                                        <dt>{t('Workspace membership')}</dt>
                                        <dd>{t(labels[selected.status])}</dd>
                                    </dl>
                                    <Panel title={t('Password recovery')}>
                                        <p className="access-role-note">
                                            {t(
                                                'Send a private reset link. Only the account owner can choose a new password.',
                                            )}
                                        </p>
                                        {selected.canRequestReset && (
                                            <Button
                                                size="sm"
                                                onClick={() =>
                                                    setResetRequested(true)
                                                }
                                            >
                                                <KeyRound size={16} />
                                                {t('Send reset instructions')}
                                            </Button>
                                        )}
                                    </Panel>
                                </div>
                            ) : tab === 'history' && canViewAudit ? (
                                <AccessEventHistory
                                    key={selected.id + ':' + selected.status}
                                    path={
                                        base +
                                        '/staff-accounts/' +
                                        selected.id +
                                        '/history'
                                    }
                                />
                            ) : null}
                        </Panel>
                    )}
                </div>
            </div>
            {selected && resetRequested && selected.canRequestReset && (
                <PasswordResetDialog
                    key={selected.id}
                    base={base}
                    member={selected}
                    close={() => setResetRequested(false)}
                />
            )}
            {statusChange && selected && (
                <MembershipStatusDialog
                    key={selected.id + ':' + statusChange}
                    base={base}
                    member={selected}
                    status={statusChange}
                    close={() => setStatusChange(null)}
                />
            )}
        </>
    );
}
