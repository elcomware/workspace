import { Head, router, useForm } from '@inertiajs/react';
import {
    CalendarClock,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    Mail,
    MailPlus,
    X,
    Search,
    ShieldOff,
    Clock3,
} from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/design-system/Button';
import { Combobox } from '@/components/design-system/Controls';
import InputError from '@/components/input-error';
import { NativeModalFrame } from '@/components/design-system/NativeModalFrame';
import {
    RemoteChoicePicker,
    type Choice,
} from '@/components/design-system/RemoteChoicePicker';
import { Panel } from '@/components/design-system/Panel';
import { PersonAvatar } from '@/components/design-system/PersonAvatar';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import '@styles/design-system/access-register.css';

type State = 'pending' | 'accepted' | 'revoked' | 'expired';
type Filter = State | 'all';
type Row = {
    id: number;
    name: string;
    email: string;
    project: string | null;
    state: State;
    canApprove: boolean;
    issuedAt: string;
    expiresAt: string;
    accessExpiresAt: string | null;
};
type Register = {
    stats: Record<Filter, number>;
    rows: Row[];
    selected: Row | null;
    total: number;
    page: number;
    perPage: number;
    search: string;
    state: Filter;
};
const statuses = [
    { id: 'pending', label: 'Pending', icon: Mail },
    { id: 'accepted', label: 'Accepted', icon: CheckCircle2 },
    { id: 'revoked', label: 'Client invite cancelled', icon: ShieldOff },
    { id: 'expired', label: 'Client invite expired', icon: Clock3 },
] as const;
const statusLabel = (state: State) =>
    statuses.find((item) => item.id === state)?.label ?? 'Unavailable';

function ClientInviteWizard({
    path,
    close,
}: {
    path: string;
    close: () => void;
}) {
    const { t } = useT();
    const [step, setStep] = useState(0);
    const [project, setProject] = useState<Choice | null>(null);
    const [contact, setContact] = useState<Choice | null>(null);
    const [problem, setProblem] = useState('');
    const form = useForm({
        project_id: null as number | null,
        contact_id: null as number | null,
        can_approve: false,
        expires_at: '',
    });
    const steps = ['Project & contact', 'Requested access', 'Review'] as const;
    const ready = !!project && !!contact;
    return (
        <NativeModalFrame
            className="access-role-modal access-invite-wizard"
            aria-labelledby="client-invite-title"
            onRequestClose={() => !form.processing && close()}
        >
            <header className="access-role-modal-head">
                <h2 id="client-invite-title" className="ew-modal-title">
                    <MailPlus size={19} />
                    {t('Invite client')}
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
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    if (!ready || form.processing) return;
                    setProblem('');
                    if (step < 2) {
                        setStep(step + 1);
                        return;
                    }
                    form.post(path, {
                        preserveScroll: true,
                        onSuccess: close,
                        onError: (errors) => {
                            setProblem(Object.values(errors)[0] ?? '');
                            if (errors.project_id || errors.contact_id)
                                setStep(0);
                            else if (errors.expires_at || errors.can_approve)
                                setStep(1);
                        },
                    });
                }}
            >
                <div className="access-role-modal-fields">
                    {step === 0 ? (
                        <>
                            <RemoteChoicePicker
                                path={path}
                                kind="project"
                                label={t('Project')}
                                value={project}
                                onChange={(value) => {
                                    setProject(value);
                                    setContact(null);
                                    form.setData((data) => ({
                                        ...data,
                                        project_id: value?.value ?? null,
                                        contact_id: null,
                                    }));
                                }}
                            />
                            {project && (
                                <RemoteChoicePicker
                                    key={project.value}
                                    path={path}
                                    kind="contact"
                                    scope={{ project: project.value }}
                                    label={t('Contact')}
                                    value={contact}
                                    onChange={(value) => {
                                        setContact(value);
                                        form.setData(
                                            'contact_id',
                                            value?.value ?? null,
                                        );
                                    }}
                                />
                            )}
                            <p>
                                {t(
                                    'Choose a contact from the shared project’s client account.',
                                )}
                            </p>
                        </>
                    ) : step === 1 ? (
                        <>
                            <label htmlFor="client-invite-approve">
                                <input
                                    id="client-invite-approve"
                                    type="checkbox"
                                    checked={form.data.can_approve}
                                    onChange={(e) =>
                                        form.setData(
                                            'can_approve',
                                            e.target.checked,
                                        )
                                    }
                                />{' '}
                                {t('Can approve')}
                            </label>
                            <label htmlFor="client-invite-expiry">
                                {t('Access expires')}
                            </label>
                            <input
                                id="client-invite-expiry"
                                className="access-invite-input"
                                type="date"
                                value={form.data.expires_at}
                                onChange={(e) =>
                                    form.setData('expires_at', e.target.value)
                                }
                            />
                            <p>{t('Leave empty for no expiry.')}</p>
                            <p>
                                {t('The invitation link expires in 48 hours.')}
                            </p>
                        </>
                    ) : (
                        <>
                            <dl className="access-invite-review">
                                <dt>{t('Project')}</dt>
                                <dd>{project?.label}</dd>
                                <dt>{t('Contact')}</dt>
                                <dd>{contact?.label}</dd>
                                <dt>{t('Email')}</dt>
                                <dd>{contact?.detail}</dd>
                                <dt>{t('Can approve')}</dt>
                                <dd>
                                    {t(form.data.can_approve ? 'Yes' : 'No')}
                                </dd>
                                <dt>{t('Access expires')}</dt>
                                <dd>
                                    {form.data.expires_at || t('No expiry')}
                                </dd>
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
                        loading={form.processing}
                        disabled={!ready}
                    >
                        {t(step === 2 ? 'Send invitation' : 'Next')}
                    </Button>
                </footer>
            </form>
        </NativeModalFrame>
    );
}

function CancelClientInvite({
    path,
    row,
    close,
}: {
    path: string;
    row: Row;
    close: () => void;
}) {
    const { t } = useT();
    const form = useForm({ reason: '' });
    return (
        <NativeModalFrame
            className="access-role-modal"
            aria-labelledby="cancel-client-invite-title"
            onRequestClose={() => !form.processing && close()}
        >
            <header className="access-role-modal-head">
                <h2 className="ew-modal-title" id="cancel-client-invite-title">
                    <ShieldOff size={19} />
                    {t('Cancel client invitation')}
                </h2>
                <Button
                    variant="icon"
                    aria-label={t('Close')}
                    onClick={close}
                    disabled={form.processing}
                >
                    <X size={16} />
                </Button>
            </header>
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post(path + '/' + row.id + '/revoke', {
                        preserveScroll: true,
                        onSuccess: close,
                    });
                }}
            >
                <div className="access-role-modal-fields">
                    <strong>{row.email}</strong>
                    <p>
                        {t(
                            'The invitation link will stop working. Existing accounts and memberships are not changed.',
                        )}
                    </p>
                    <label htmlFor="cancel-client-reason">{t('Reason')}</label>
                    <textarea
                        id="cancel-client-reason"
                        rows={3}
                        maxLength={500}
                        required
                        data-dialog-initial-focus
                        value={form.data.reason}
                        onChange={(e) => form.setData('reason', e.target.value)}
                    />
                    <InputError message={form.errors.reason} />
                </div>
                <footer className="access-role-modal-foot">
                    <Button onClick={close} disabled={form.processing}>
                        {t('Back')}
                    </Button>
                    <Button
                        type="submit"
                        variant="danger"
                        loading={form.processing}
                        disabled={!form.data.reason.trim()}
                    >
                        {t('Cancel client invitation')}
                    </Button>
                </footer>
            </form>
        </NativeModalFrame>
    );
}

export default function ClientInvitations({
    organization,
    register,
    canIssue,
    canRevoke,
}: {
    organization: { slug: string; name: string };
    register: Register;
    canIssue: boolean;
    canRevoke: boolean;
}) {
    const { t } = useT(),
        format = useFormat();
    const [search, setSearch] = useState(register.search);
    const [wizard, setWizard] = useState(false);
    const [cancelling, setCancelling] = useState<Row | null>(null);
    const path = '/work/' + organization.slug + '/access/client-invitations';
    function visit(
        query: Partial<{
            search: string;
            state: Filter;
            page: number;
            invitation: number | null;
        }>,
    ) {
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
    }
    const selected = register.selected;
    return (
        <>
            <Head title={t('Client invitations')} />
            <div className="access-role-desk access-staff-desk">
                <div className="access-assignment-grid">
                    <div className="access-staff-main">
                        <div className="access-staff-summary access-invitation-summary">
                            {statuses.map((item) => (
                                <button
                                    key={item.id}
                                    type="button"
                                    className="access-staff-stat"
                                    data-state={item.id}
                                    aria-pressed={register.state === item.id}
                                    onClick={() =>
                                        visit({
                                            state: item.id,
                                            page: 1,
                                            invitation: null,
                                        })
                                    }
                                >
                                    <span>
                                        <item.icon size={16} />
                                        {t(item.label)}
                                    </span>
                                    <strong>
                                        {format.number(register.stats[item.id])}
                                    </strong>
                                </button>
                            ))}
                        </div>
                        <Panel
                            title={
                                <span className="access-role-title-label">
                                    <Mail size={19} />
                                    {t('Client invitations')} (
                                    {format.number(register.total)})
                                </span>
                            }
                            actions={
                                canIssue && (
                                    <Button
                                        variant="primary"
                                        size="sm"
                                        onClick={() => setWizard(true)}
                                    >
                                        <MailPlus size={16} />
                                        {t('Invite client')}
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
                                        value={search}
                                        onChange={(e) =>
                                            setSearch(e.target.value)
                                        }
                                        placeholder={t(
                                            'Search client invitations',
                                        )}
                                        aria-label={t(
                                            'Search client invitations',
                                        )}
                                    />
                                    <Button size="sm" type="submit">
                                        {t('Search')}
                                    </Button>
                                </form>
                                <Combobox
                                    label={t('Invitation status')}
                                    value={register.state}
                                    options={[
                                        {
                                            value: 'all',
                                            label: t('All statuses'),
                                        },
                                        ...statuses.map((item) => ({
                                            value: item.id,
                                            label: t(item.label),
                                        })),
                                    ]}
                                    onChange={(value) =>
                                        visit({
                                            state: value as Filter,
                                            page: 1,
                                            invitation: null,
                                        })
                                    }
                                />
                            </div>
                            <div className="access-role-items">
                                {register.rows.map((row) => (
                                    <button
                                        type="button"
                                        className="access-role-item"
                                        key={row.id}
                                        aria-pressed={selected?.id === row.id}
                                        onClick={() =>
                                            visit({ invitation: row.id })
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
                                            <small>
                                                {row.project ??
                                                    t('Project not available')}
                                            </small>
                                        </span>
                                        <span
                                            className="access-assignment-state"
                                            data-state={
                                                row.state === 'accepted'
                                                    ? 'active'
                                                    : row.state
                                            }
                                        >
                                            {t(statusLabel(row.state))}
                                        </span>
                                    </button>
                                ))}
                                {!register.rows.length && (
                                    <p className="access-role-note">
                                        {t('No client invitations')}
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
                            className="access-assignment-inspector access-client-inspector"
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
                            <dl>
                                <dt>
                                    <Mail size={14} />
                                    {t('Email')}
                                </dt>
                                <dd>{selected.email}</dd>
                                <dt>{t('Project')}</dt>
                                <dd>
                                    {selected.project ??
                                        t('Project not available')}
                                </dd>
                                <dt>{t('Invitation status')}</dt>
                                <dd>{t(statusLabel(selected.state))}</dd>
                                <dt>
                                    <CalendarClock size={14} />
                                    {t('Issued')}
                                </dt>
                                <dd>{format.date(selected.issuedAt)}</dd>
                                <dt>{t('Expires')}</dt>
                                <dd>{format.date(selected.expiresAt)}</dd>
                            </dl>
                            <Panel title={t('Requested access')}>
                                <dl>
                                    <dt>{t('Can approve')}</dt>
                                    <dd>
                                        {t(selected.canApprove ? 'Yes' : 'No')}
                                    </dd>
                                    <dt>{t('Access expires')}</dt>
                                    <dd>
                                        {selected.accessExpiresAt
                                            ? format.date(
                                                  selected.accessExpiresAt,
                                              )
                                            : t('No expiry')}
                                    </dd>
                                </dl>
                            </Panel>
                            {canRevoke && selected.state === 'pending' && (
                                <div className="access-role-modal-foot">
                                    <Button
                                        variant="danger"
                                        onClick={() => setCancelling(selected)}
                                    >
                                        <ShieldOff size={16} />
                                        {t('Cancel client invitation')}
                                    </Button>
                                </div>
                            )}
                        </Panel>
                    )}
                </div>
            </div>
            {wizard && (
                <ClientInviteWizard
                    path={path}
                    close={() => setWizard(false)}
                />
            )}
            {cancelling && (
                <CancelClientInvite
                    path={path}
                    row={cancelling}
                    close={() => setCancelling(null)}
                />
            )}
        </>
    );
}
