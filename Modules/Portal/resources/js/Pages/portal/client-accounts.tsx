import { Head, router, useForm } from '@inertiajs/react';
import {
    ChevronLeft,
    ChevronRight,
    Search,
    UsersRound,
    FolderKanban,
    ShoppingBag,
    GraduationCap,
    ShieldCheck,
    Mail,
    X,
    ShieldOff,
    KeyRound,
} from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/design-system/Button';
import { Panel } from '@/components/design-system/Panel';
import { Combobox } from '@/components/design-system/Controls';
import { NativeModalFrame } from '@/components/design-system/NativeModalFrame';
import InputError from '@/components/input-error';
import { TabList } from '@/components/design-system/TabList';
import { HelpTip } from '@/components/design-system/HelpTip';
import { PersonAvatar } from '@/components/design-system/PersonAvatar';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import '@styles/design-system/access-register.css';

type Source = 'projects' | 'purchases' | 'learning';
type Filter = 'all' | Source;
type Detail = 'account' | 'projects' | 'learning' | 'purchases' | 'security';
type ClientSecurity = {
    canRequestReset: boolean;
    history: {
        events: {
            id: number;
            action: string;
            actor: string | null;
            occurredAt: string;
            reason: string | null;
        }[];
        page: number;
        hasMore: boolean;
    } | null;
};
type PurchaseOperation = 'hold' | 'release' | 'revoke';
type PurchaseOperations = Record<PurchaseOperation, boolean>;
type PurchaseAccess = {
    rows: {
        id: number;
        reference: string | null;
        title: string | null;
        state: string;
        grantId: number | null;
        revision: number | null;
        holdCount: number;
        holdIds: number[];
        expiresAt: string | null;
    }[];
    total: number;
    page: number;
    perPage: number;
};
const purchaseStates: Record<string, string> = {
    not_issued: 'Access not issued',
    window_open: 'Access window open',
    held: 'Access on hold',
    revoked: 'Access revoked',
    expired: 'Access expired',
    not_started: 'Not started',
    unavailable: 'Access unavailable',
};
type LearningOperation = 'suspend' | 'resume' | 'revoke';
type LearningOperations = Record<LearningOperation, boolean>;
type LearningAccess = {
    rows: {
        id: number;
        title: string;
        mode: string;
        locale: string;
        state: string;
        grantId: number | null;
        grantState: string | null;
        grantRevision: number;
        startsAt: string | null;
        endsAt: string | null;
    }[];
    total: number;
    page: number;
    perPage: number;
};
const learningStates: Record<string, string> = {
    requested: 'Requested',
    rejected: 'Declined',
    active: 'Access available',
    suspended: 'Suspended',
    revoked: 'Access revoked',
    expired: 'Access expired',
    not_started: 'Not started',
    payment_check: 'Payment-dependent access',
    unavailable: 'Access unavailable',
};
type ProjectAccess = {
    rows: {
        id: number;
        name: string | null;
        state: 'available' | 'revoked' | 'expired' | 'unavailable';
        canApprove: boolean;
        expiresAt: string | null;
    }[];
    total: number;
    page: number;
    perPage: number;
};
type Row = {
    id: number;
    name: string;
    email: string;
    emailVerified: boolean;
    projects: number;
    purchases: number;
    learning: number;
};
type Register = {
    stats: Record<'clients' | Source, number>;
    rows: Row[];
    selected: Row | null;
    total: number;
    page: number;
    perPage: number;
    search: string;
    source: Filter;
};
const sources = [
    {
        id: 'projects',
        label: 'Project clients',
        short: 'Projects',
        record: 'Project access records',
        icon: FolderKanban,
    },
    {
        id: 'purchases',
        label: 'Buyers',
        short: 'Orders',
        record: 'Purchase order records',
        icon: ShoppingBag,
    },
    {
        id: 'learning',
        label: 'Learners',
        short: 'Learning',
        record: 'Learning registration records',
        icon: GraduationCap,
    },
] as const;

const purchaseOperationLabels: Record<PurchaseOperation, string> = {
    hold: 'Hold purchase access',
    release: 'Release purchase hold',
    revoke: 'Revoke purchase access',
};
function digitalOperations(
    record: PurchaseAccess['rows'][number],
    permissions: PurchaseOperations,
): PurchaseOperation[] {
    if (
        record.grantId === null ||
        record.revision === null ||
        record.state === 'revoked' ||
        record.state === 'unavailable'
    )
        return [];
    return [
        ...(permissions.hold &&
        ['window_open', 'held', 'not_started'].includes(record.state)
            ? ['hold' as const]
            : []),
        ...(permissions.release && record.holdIds.length > 0
            ? ['release' as const]
            : []),
        ...(permissions.revoke ? ['revoke' as const] : []),
    ];
}
function ChangePurchaseDialog({
    path,
    client,
    record,
    operations,
    close,
}: {
    path: string;
    client: Row;
    record: PurchaseAccess['rows'][number];
    operations: PurchaseOperation[];
    close: () => void;
}) {
    const { t } = useT();
    const form = useForm({
        decision: operations[0],
        expected_revision: record.revision,
        hold_id: operations[0] === 'release' ? record.holdIds[0] : null,
        reason: '',
    });
    const errors = form.errors as Record<string, string | undefined>;
    return (
        <NativeModalFrame
            className="access-role-modal"
            aria-labelledby="change-client-purchase-title"
            onRequestClose={() => !form.processing && close()}
        >
            <header className="access-role-modal-head">
                <h2
                    id="change-client-purchase-title"
                    className="ew-modal-title"
                >
                    <ShoppingBag size={19} />
                    {t('Manage purchase access')}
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
                        path + '/' + client.id + '/purchases/' + record.grantId,
                        { preserveScroll: true, onSuccess: close },
                    );
                }}
            >
                <div className="access-role-modal-fields">
                    <div className="access-role-title-label">
                        <PersonAvatar
                            id={client.id}
                            name={client.name}
                            size={36}
                        />
                        <div>
                            <strong>{client.name}</strong>
                            <p>
                                {record.title} · {record.reference}
                            </p>
                        </div>
                    </div>
                    <p>
                        {t(
                            'Only this purchase right changes. Releasing a hold does not confirm payment or extend access.',
                        )}
                    </p>
                    <Combobox
                        label={t('Access change')}
                        value={form.data.decision}
                        options={operations.map((operation) => ({
                            value: operation,
                            label: t(purchaseOperationLabels[operation]),
                        }))}
                        onChange={(value) => {
                            if (
                                operations.includes(value as PurchaseOperation)
                            ) {
                                form.setData(
                                    'decision',
                                    value as PurchaseOperation,
                                );
                                form.setData(
                                    'hold_id',
                                    value === 'release'
                                        ? record.holdIds[0]
                                        : null,
                                );
                            }
                        }}
                    />
                    {form.data.decision === 'release' && (
                        <Combobox
                            label={t('Hold to release')}
                            value={String(form.data.hold_id ?? '')}
                            options={record.holdIds.map((id) => ({
                                value: String(id),
                                label: t('Hold reference') + ' #' + id,
                            }))}
                            onChange={(value) =>
                                form.setData('hold_id', Number(value))
                            }
                        />
                    )}
                    <label htmlFor="client-purchase-change-reason">
                        {t('Reason')}
                    </label>
                    <textarea
                        id="client-purchase-change-reason"
                        rows={3}
                        maxLength={500}
                        required
                        data-dialog-initial-focus
                        value={form.data.reason}
                        onChange={(event) =>
                            form.setData('reason', event.target.value)
                        }
                    />
                    <InputError
                        message={
                            errors.reason ??
                            errors.entitlement ??
                            errors.hold_id ??
                            errors.expected_revision
                        }
                    />
                </div>
                <footer className="access-role-modal-foot">
                    <Button disabled={form.processing} onClick={close}>
                        {t('Cancel')}
                    </Button>
                    <Button
                        type="submit"
                        variant="primary"
                        disabled={
                            !form.data.reason.trim() ||
                            !form.data.decision ||
                            (form.data.decision === 'release' &&
                                !form.data.hold_id)
                        }
                        loading={form.processing}
                    >
                        {t(purchaseOperationLabels[form.data.decision])}
                    </Button>
                </footer>
            </form>
        </NativeModalFrame>
    );
}

const learningOperationLabels: Record<LearningOperation, string> = {
    suspend: 'Suspend course access',
    resume: 'Resume course access',
    revoke: 'Revoke course access',
};
function courseOperations(
    record: LearningAccess['rows'][number],
    permissions: LearningOperations,
): LearningOperation[] {
    if (record.grantId === null) return [];
    const openWindow =
        record.endsAt === null || Date.parse(record.endsAt) > Date.now();
    return [
        ...(permissions.suspend && record.grantState === 'active' && openWindow
            ? ['suspend' as const]
            : []),
        ...(permissions.resume &&
        record.grantState === 'suspended' &&
        openWindow
            ? ['resume' as const]
            : []),
        ...(permissions.revoke &&
        (record.grantState === 'active' || record.grantState === 'suspended')
            ? ['revoke' as const]
            : []),
    ];
}
function ChangeLearningDialog({
    path,
    client,
    record,
    operations,
    close,
}: {
    path: string;
    client: Row;
    record: LearningAccess['rows'][number];
    operations: LearningOperation[];
    close: () => void;
}) {
    const { t } = useT();
    const form = useForm({
        decision: operations[0],
        expected_state: record.grantState,
        expected_revision: record.grantRevision,
        reason: '',
    });
    return (
        <NativeModalFrame
            className="access-role-modal"
            aria-labelledby="change-client-learning-title"
            onRequestClose={() => !form.processing && close()}
        >
            <header className="access-role-modal-head">
                <h2
                    id="change-client-learning-title"
                    className="ew-modal-title"
                >
                    <GraduationCap size={19} />
                    {t('Manage course access')}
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
                        path + '/' + client.id + '/learning/' + record.grantId,
                        { preserveScroll: true, onSuccess: close },
                    );
                }}
            >
                <div className="access-role-modal-fields">
                    <div className="access-role-title-label">
                        <PersonAvatar
                            id={client.id}
                            name={client.name}
                            size={36}
                        />
                        <div>
                            <strong>{client.name}</strong>
                            <p>{record.title}</p>
                        </div>
                    </div>
                    <p>
                        {t(
                            'Only this course access changes. Other courses, projects and purchases stay unchanged. Payment checks still apply.',
                        )}
                    </p>
                    <Combobox
                        label={t('Access change')}
                        value={form.data.decision}
                        options={operations.map((operation) => ({
                            value: operation,
                            label: t(learningOperationLabels[operation]),
                        }))}
                        onChange={(value) => {
                            if (operations.includes(value as LearningOperation))
                                form.setData(
                                    'decision',
                                    value as LearningOperation,
                                );
                        }}
                    />
                    <label htmlFor="client-learning-change-reason">
                        {t('Reason')}
                    </label>
                    <textarea
                        id="client-learning-change-reason"
                        rows={3}
                        maxLength={500}
                        required
                        data-dialog-initial-focus
                        value={form.data.reason}
                        onChange={(event) =>
                            form.setData('reason', event.target.value)
                        }
                    />
                    <InputError
                        message={
                            form.errors.reason ??
                            (form.errors as Record<string, string | undefined>)
                                .grant ??
                            form.errors.expected_revision
                        }
                    />
                </div>
                <footer className="access-role-modal-foot">
                    <Button disabled={form.processing} onClick={close}>
                        {t('Cancel')}
                    </Button>
                    <Button
                        type="submit"
                        variant="primary"
                        disabled={
                            !form.data.reason.trim() || !form.data.decision
                        }
                        loading={form.processing}
                    >
                        {t(learningOperationLabels[form.data.decision])}
                    </Button>
                </footer>
            </form>
        </NativeModalFrame>
    );
}

function RevokeProjectDialog({
    path,
    client,
    project,
    close,
}: {
    path: string;
    client: Row;
    project: ProjectAccess['rows'][number];
    close: () => void;
}) {
    const { t } = useT();
    const form = useForm({ reason: '' });
    return (
        <NativeModalFrame
            className="access-role-modal"
            aria-labelledby="revoke-client-project-title"
            onRequestClose={() => !form.processing && close()}
        >
            <header className="access-role-modal-head">
                <h2 id="revoke-client-project-title" className="ew-modal-title">
                    <ShieldOff size={19} />
                    {t('Revoke project access')}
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
                        path +
                            '/' +
                            client.id +
                            '/projects/' +
                            project.id +
                            '/revoke',
                        { preserveScroll: true, onSuccess: close },
                    );
                }}
            >
                <div className="access-role-modal-fields">
                    <div className="access-role-title-label">
                        <PersonAvatar
                            id={client.id}
                            name={client.name}
                            size={36}
                        />
                        <div>
                            <strong>{client.name}</strong>
                            <p>{project.name}</p>
                        </div>
                    </div>
                    <p>
                        {t(
                            'Only this project access will end. Other projects, orders and learning access stay unchanged.',
                        )}
                    </p>
                    <label htmlFor="client-project-revoke-reason">
                        {t('Reason')}
                    </label>
                    <textarea
                        id="client-project-revoke-reason"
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
                        {t('Revoke project access')}
                    </Button>
                </footer>
            </form>
        </NativeModalFrame>
    );
}

function ClientPasswordResetDialog({
    path,
    clientId,
    email,
    close,
}: {
    path: string;
    clientId: number;
    email: string;
    close: () => void;
}) {
    const { t } = useT();
    const form = useForm({ reason: '' });
    return (
        <NativeModalFrame
            className="access-role-modal"
            aria-labelledby="client-reset-title"
            onRequestClose={() => !form.processing && close()}
        >
            <header className="access-role-modal-head">
                <h2 id="client-reset-title" className="ew-modal-title">
                    <KeyRound size={19} />
                    {t('Request reset')}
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
                    form.post(path + '/' + clientId + '/password-reset', {
                        preserveScroll: true,
                        onSuccess: close,
                    });
                }}
            >
                <div className="access-role-modal-fields">
                    <strong>{email}</strong>
                    <p>
                        {t(
                            'Only the client receives a reset link. Existing access and credentials do not change unless they complete the reset.',
                        )}
                    </p>
                    <label htmlFor="client-reset-reason">{t('Reason')}</label>
                    <textarea
                        id="client-reset-reason"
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
                    <Button disabled={form.processing} onClick={close}>
                        {t('Cancel')}
                    </Button>
                    <Button
                        variant="primary"
                        type="submit"
                        loading={form.processing}
                        disabled={!form.data.reason.trim()}
                    >
                        {t('Request reset')}
                    </Button>
                </footer>
            </form>
        </NativeModalFrame>
    );
}

export default function ClientAccounts({
    organization,
    register,
    detail,
    canViewProjects,
    canRevokeProjects,
    projectAccess,
    canViewLearning,
    learningAccess,
    learningOperations,
    canViewPurchases,
    purchaseAccess,
    purchaseOperations,
    canViewSecurity,
    clientSecurity,
}: {
    organization: { slug: string; name: string };
    register: Register;
    detail: Detail;
    canViewProjects: boolean;
    canRevokeProjects: boolean;
    projectAccess: ProjectAccess | null;
    canViewLearning: boolean;
    learningAccess: LearningAccess | null;
    learningOperations: LearningOperations;
    canViewPurchases: boolean;
    purchaseAccess: PurchaseAccess | null;
    purchaseOperations: PurchaseOperations;
    canViewSecurity: boolean;
    clientSecurity: ClientSecurity | null;
}) {
    const { t } = useT(),
        format = useFormat();
    const [search, setSearch] = useState(register.search);
    const path = '/work/' + organization.slug + '/access/client-accounts';
    const selected = register.selected;
    const [resetting, setResetting] = useState(false);
    const [revoking, setRevoking] = useState<
        ProjectAccess['rows'][number] | null
    >(null);
    const [managingLearning, setManagingLearning] = useState<
        LearningAccess['rows'][number] | null
    >(null);
    const [managingPurchase, setManagingPurchase] = useState<
        PurchaseAccess['rows'][number] | null
    >(null);
    function visit(
        query: Partial<{
            search: string;
            source: Filter;
            page: number;
            client: number | null;
            detail: Detail;
            detail_page: number;
        }>,
    ) {
        setResetting(false);
        setRevoking(null);
        setManagingLearning(null);
        setManagingPurchase(null);
        router.get(
            path,
            {
                search: register.search,
                source: register.source,
                page: register.page,
                detail: 'account',
                ...query,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }
    const summary = [
        {
            id: 'all',
            label: 'Client accounts',
            icon: UsersRound,
            count: register.stats.clients,
        },
        ...sources.map((source) => ({
            ...source,
            count: register.stats[source.id],
        })),
    ] as const;
    return (
        <>
            <Head title={t('Client accounts')} />
            <div className="access-role-desk access-staff-desk">
                <div className="access-assignment-grid">
                    <div className="access-staff-main">
                        <div className="access-staff-summary access-client-summary">
                            {summary.map((item) => (
                                <button
                                    key={item.id}
                                    type="button"
                                    className="access-staff-stat"
                                    data-state={item.id}
                                    aria-pressed={register.source === item.id}
                                    onClick={() =>
                                        visit({
                                            source: item.id,
                                            page: 1,
                                            client: null,
                                        })
                                    }
                                >
                                    <span>
                                        <item.icon size={16} />
                                        {t(item.label)}
                                    </span>
                                    <strong>{format.number(item.count)}</strong>
                                </button>
                            ))}
                        </div>
                        <Panel
                            title={
                                <span className="access-role-title-label">
                                    <UsersRound size={19} />
                                    {t('Client accounts')} (
                                    {format.number(register.total)})
                                    <HelpTip
                                        label={t('Client account records')}
                                    >
                                        {t(
                                            'One identity may have several client relationships. These records do not establish current access or payment status.',
                                        )}
                                    </HelpTip>
                                </span>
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
                                            client: null,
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
                                        aria-label={t('Search client accounts')}
                                        placeholder={t(
                                            'Search client accounts',
                                        )}
                                    />
                                    <Button size="sm" type="submit">
                                        {t('Search')}
                                    </Button>
                                </form>
                                <Combobox
                                    label={t('Client relationship')}
                                    value={register.source}
                                    options={[
                                        {
                                            value: 'all',
                                            label: t('All relationships'),
                                        },
                                        ...sources.map((source) => ({
                                            value: source.id,
                                            label: t(source.label),
                                        })),
                                    ]}
                                    onChange={(value) => {
                                        if (
                                            value === 'all' ||
                                            value === 'projects' ||
                                            value === 'purchases' ||
                                            value === 'learning'
                                        )
                                            visit({
                                                source: value,
                                                page: 1,
                                                client: null,
                                            });
                                    }}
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
                                            visit({ client: row.id })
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
                                        <span className="access-client-source-badges">
                                            {sources
                                                .filter(
                                                    (source) =>
                                                        row[source.id] > 0,
                                                )
                                                .map((source) => (
                                                    <span
                                                        className="access-assignment-state"
                                                        data-source={source.id}
                                                        key={source.id}
                                                        title={t(source.label)}
                                                    >
                                                        <source.icon
                                                            size={14}
                                                            aria-hidden="true"
                                                        />
                                                        <span>
                                                            {t(source.short)}
                                                        </span>
                                                    </span>
                                                ))}
                                        </span>
                                    </button>
                                ))}
                                {!register.rows.length && (
                                    <p className="access-role-note">
                                        {t('No matching client accounts')}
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
                                            client: null,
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
                                            client: null,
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
                            <TabList<Detail>
                                id="client-account-inspector"
                                className="access-role-inspector-tabs access-staff-inspector-tabs"
                                label={t('Account details')}
                                attached
                                items={[
                                    {
                                        id: 'account',
                                        label: t('Account'),
                                        icon: UsersRound,
                                    },
                                    ...(canViewProjects
                                        ? [
                                              {
                                                  id: 'projects' as const,
                                                  label: t('Projects'),
                                                  icon: FolderKanban,
                                              },
                                          ]
                                        : []),
                                    ...(canViewPurchases
                                        ? [
                                              {
                                                  id: 'purchases' as const,
                                                  label: t('Orders'),
                                                  icon: ShoppingBag,
                                              },
                                          ]
                                        : []),
                                    ...(canViewLearning
                                        ? [
                                              {
                                                  id: 'learning' as const,
                                                  label: t('Learning'),
                                                  icon: GraduationCap,
                                              },
                                          ]
                                        : []),
                                    ...(canViewSecurity
                                        ? [
                                              {
                                                  id: 'security' as const,
                                                  label: t('Security'),
                                                  icon: ShieldCheck,
                                              },
                                          ]
                                        : []),
                                ]}
                                value={detail}
                                onChange={(next) =>
                                    visit({
                                        client: selected.id,
                                        detail: next,
                                        detail_page: 1,
                                    })
                                }
                            />
                            {detail === 'security' && clientSecurity ? (
                                <div className="access-role-inspector-body">
                                    <Panel
                                        title={
                                            <span className="access-role-title-label">
                                                <ShieldCheck size={18} />
                                                {t('Account security')}
                                            </span>
                                        }
                                    >
                                        <dl>
                                            <dt>{t('Email')}</dt>
                                            <dd>{selected.email}</dd>
                                            <dt>{t('Email verification')}</dt>
                                            <dd>
                                                {t(
                                                    selected.emailVerified
                                                        ? 'Verified'
                                                        : 'Not verified',
                                                )}
                                            </dd>
                                            <dt>{t('Password recovery')}</dt>
                                            <dd>{t('Recipient controlled')}</dd>
                                        </dl>
                                        {clientSecurity.canRequestReset && (
                                            <div className="access-role-modal-foot">
                                                <Button
                                                    variant="primary"
                                                    onClick={() =>
                                                        setResetting(true)
                                                    }
                                                >
                                                    <KeyRound size={16} />
                                                    {t('Request reset')}
                                                </Button>
                                            </div>
                                        )}
                                    </Panel>
                                    <p className="access-role-note">
                                        {t(
                                            'Project, order and learning permissions are managed in their own tabs. This does not control the client’s other accounts or sessions.',
                                        )}
                                    </p>
                                    {clientSecurity.history && (
                                        <Panel title={t('Security history')}>
                                            <div className="access-role-members">
                                                {clientSecurity.history.events.map(
                                                    (event) => (
                                                        <div key={event.id}>
                                                            <KeyRound
                                                                size={17}
                                                            />
                                                            <span>
                                                                <strong>
                                                                    {t(
                                                                        event.action ===
                                                                            'client.password_reset_sent'
                                                                            ? 'Password reset email sent'
                                                                            : 'Password reset email requested.',
                                                                    )}
                                                                </strong>
                                                                <small>
                                                                    {event.actor ??
                                                                        t(
                                                                            'Unavailable',
                                                                        )}{' '}
                                                                    ·{' '}
                                                                    {format.dateTime(
                                                                        event.occurredAt,
                                                                    )}
                                                                </small>
                                                                {event.reason && (
                                                                    <small>
                                                                        {
                                                                            event.reason
                                                                        }
                                                                    </small>
                                                                )}
                                                            </span>
                                                        </div>
                                                    ),
                                                )}
                                                {!clientSecurity.history.events
                                                    .length && (
                                                    <p className="access-role-note">
                                                        {t(
                                                            'No security events',
                                                        )}
                                                    </p>
                                                )}
                                            </div>
                                            {(clientSecurity.history.page > 1 ||
                                                clientSecurity.history
                                                    .hasMore) && (
                                                <div className="access-role-pager">
                                                    <Button
                                                        size="sm"
                                                        disabled={
                                                            clientSecurity
                                                                .history.page <=
                                                            1
                                                        }
                                                        aria-label={t(
                                                            'Previous page',
                                                        )}
                                                        onClick={() =>
                                                            visit({
                                                                client: selected.id,
                                                                detail: 'security',
                                                                detail_page:
                                                                    clientSecurity
                                                                        .history!
                                                                        .page -
                                                                    1,
                                                            })
                                                        }
                                                    >
                                                        <ChevronLeft
                                                            size={16}
                                                        />
                                                    </Button>
                                                    <span>
                                                        {format.number(
                                                            clientSecurity
                                                                .history.page,
                                                        )}
                                                    </span>
                                                    <Button
                                                        size="sm"
                                                        disabled={
                                                            !clientSecurity
                                                                .history.hasMore
                                                        }
                                                        aria-label={t(
                                                            'Next page',
                                                        )}
                                                        onClick={() =>
                                                            visit({
                                                                client: selected.id,
                                                                detail: 'security',
                                                                detail_page:
                                                                    clientSecurity
                                                                        .history!
                                                                        .page +
                                                                    1,
                                                            })
                                                        }
                                                    >
                                                        <ChevronRight
                                                            size={16}
                                                        />
                                                    </Button>
                                                </div>
                                            )}
                                        </Panel>
                                    )}
                                </div>
                            ) : detail === 'projects' && projectAccess ? (
                                <div className="access-role-inspector-body">
                                    <Panel title={t('Project access records')}>
                                        <div className="access-role-members">
                                            {projectAccess.rows.map(
                                                (project) => (
                                                    <div key={project.id}>
                                                        <FolderKanban
                                                            size={18}
                                                        />
                                                        <span>
                                                            <strong>
                                                                {project.name ??
                                                                    t(
                                                                        'Project not available',
                                                                    )}
                                                            </strong>
                                                            <small>
                                                                {t(
                                                                    {
                                                                        available:
                                                                            'Access available',
                                                                        revoked:
                                                                            'Access revoked',
                                                                        expired:
                                                                            'Access expired',
                                                                        unavailable:
                                                                            'Access unavailable',
                                                                    }[
                                                                        project
                                                                            .state
                                                                    ],
                                                                )}
                                                            </small>
                                                            {project.expiresAt && (
                                                                <small>
                                                                    {t(
                                                                        'Expires',
                                                                    )}
                                                                    :{' '}
                                                                    {format.date(
                                                                        project.expiresAt,
                                                                    )}
                                                                </small>
                                                            )}
                                                            {canRevokeProjects &&
                                                                project.state ===
                                                                    'available' && (
                                                                    <Button
                                                                        size="sm"
                                                                        onClick={() =>
                                                                            setRevoking(
                                                                                project,
                                                                            )
                                                                        }
                                                                    >
                                                                        {t(
                                                                            'Revoke project access',
                                                                        )}
                                                                    </Button>
                                                                )}
                                                            {project.canApprove && (
                                                                <small>
                                                                    {t(
                                                                        'Can approve',
                                                                    )}
                                                                </small>
                                                            )}
                                                        </span>
                                                    </div>
                                                ),
                                            )}
                                            {!projectAccess.rows.length && (
                                                <p className="access-role-note">
                                                    {t(
                                                        'No project access records',
                                                    )}
                                                </p>
                                            )}
                                        </div>
                                        <div className="access-role-pager">
                                            <Button
                                                size="sm"
                                                disabled={
                                                    projectAccess.page <= 1
                                                }
                                                aria-label={t('Previous page')}
                                                onClick={() =>
                                                    visit({
                                                        client: selected.id,
                                                        detail: 'projects',
                                                        detail_page:
                                                            projectAccess.page -
                                                            1,
                                                    })
                                                }
                                            >
                                                <ChevronLeft size={16} />
                                            </Button>
                                            <span>
                                                {format.number(
                                                    projectAccess.page,
                                                )}{' '}
                                                /{' '}
                                                {format.number(
                                                    Math.max(
                                                        1,
                                                        Math.ceil(
                                                            projectAccess.total /
                                                                projectAccess.perPage,
                                                        ),
                                                    ),
                                                )}
                                            </span>
                                            <Button
                                                size="sm"
                                                disabled={
                                                    projectAccess.page *
                                                        projectAccess.perPage >=
                                                    projectAccess.total
                                                }
                                                aria-label={t('Next page')}
                                                onClick={() =>
                                                    visit({
                                                        client: selected.id,
                                                        detail: 'projects',
                                                        detail_page:
                                                            projectAccess.page +
                                                            1,
                                                    })
                                                }
                                            >
                                                <ChevronRight size={16} />
                                            </Button>
                                        </div>
                                    </Panel>
                                </div>
                            ) : detail === 'purchases' && purchaseAccess ? (
                                <div className="access-role-inspector-body">
                                    <Panel
                                        title={
                                            <span className="access-role-title-label">
                                                {t('Digital purchase access')}
                                                <HelpTip
                                                    label={t(
                                                        'Digital purchase access',
                                                    )}
                                                >
                                                    {t(
                                                        'Access windows and administrative holds are shown here. Payment and delivery eligibility are verified separately when used.',
                                                    )}
                                                </HelpTip>
                                            </span>
                                        }
                                    >
                                        <div className="access-role-members">
                                            {purchaseAccess.rows.map(
                                                (record) => (
                                                    <div key={record.id}>
                                                        <ShoppingBag
                                                            size={18}
                                                        />
                                                        <span>
                                                            <strong>
                                                                {record.title ??
                                                                    t(
                                                                        'Purchase not available',
                                                                    )}
                                                            </strong>
                                                            {record.reference && (
                                                                <small>
                                                                    {
                                                                        record.reference
                                                                    }
                                                                </small>
                                                            )}
                                                            <small>
                                                                {t(
                                                                    purchaseStates[
                                                                        record
                                                                            .state
                                                                    ] ??
                                                                        'Access unavailable',
                                                                )}
                                                            </small>
                                                            {record.expiresAt && (
                                                                <small>
                                                                    {t(
                                                                        'Expires',
                                                                    )}
                                                                    :{' '}
                                                                    {format.date(
                                                                        record.expiresAt,
                                                                    )}
                                                                </small>
                                                            )}
                                                            {record.holdCount >
                                                                0 && (
                                                                <small>
                                                                    {t(
                                                                        'Active holds',
                                                                    )}
                                                                    :{' '}
                                                                    {format.number(
                                                                        record.holdCount,
                                                                    )}
                                                                </small>
                                                            )}
                                                            {digitalOperations(
                                                                record,
                                                                purchaseOperations,
                                                            ).length > 0 && (
                                                                <Button
                                                                    size="sm"
                                                                    onClick={() =>
                                                                        setManagingPurchase(
                                                                            record,
                                                                        )
                                                                    }
                                                                >
                                                                    {t(
                                                                        'Manage purchase access',
                                                                    )}
                                                                </Button>
                                                            )}
                                                        </span>
                                                    </div>
                                                ),
                                            )}
                                            {!purchaseAccess.rows.length && (
                                                <p className="access-role-note">
                                                    {t(
                                                        'No digital purchase records',
                                                    )}
                                                </p>
                                            )}
                                        </div>
                                        <div className="access-role-pager">
                                            <Button
                                                size="sm"
                                                disabled={
                                                    purchaseAccess.page <= 1
                                                }
                                                aria-label={t('Previous page')}
                                                onClick={() =>
                                                    visit({
                                                        client: selected.id,
                                                        detail: 'purchases',
                                                        detail_page:
                                                            purchaseAccess.page -
                                                            1,
                                                    })
                                                }
                                            >
                                                <ChevronLeft size={16} />
                                            </Button>
                                            <span>
                                                {format.number(
                                                    purchaseAccess.page,
                                                )}{' '}
                                                /{' '}
                                                {format.number(
                                                    Math.max(
                                                        1,
                                                        Math.ceil(
                                                            purchaseAccess.total /
                                                                purchaseAccess.perPage,
                                                        ),
                                                    ),
                                                )}
                                            </span>
                                            <Button
                                                size="sm"
                                                disabled={
                                                    purchaseAccess.page *
                                                        purchaseAccess.perPage >=
                                                    purchaseAccess.total
                                                }
                                                aria-label={t('Next page')}
                                                onClick={() =>
                                                    visit({
                                                        client: selected.id,
                                                        detail: 'purchases',
                                                        detail_page:
                                                            purchaseAccess.page +
                                                            1,
                                                    })
                                                }
                                            >
                                                <ChevronRight size={16} />
                                            </Button>
                                        </div>
                                    </Panel>
                                </div>
                            ) : detail === 'learning' && learningAccess ? (
                                <div className="access-role-inspector-body">
                                    <Panel
                                        title={
                                            <span className="access-role-title-label">
                                                {t('Learning access records')}
                                                <HelpTip
                                                    label={t(
                                                        'Learning access records',
                                                    )}
                                                >
                                                    {t(
                                                        'Paid course access is verified at entry against the current settlement and restrictions.',
                                                    )}
                                                </HelpTip>
                                            </span>
                                        }
                                    >
                                        <div className="access-role-members">
                                            {learningAccess.rows.map(
                                                (record) => (
                                                    <div key={record.id}>
                                                        <GraduationCap
                                                            size={18}
                                                        />
                                                        <span>
                                                            <strong>
                                                                {record.title}
                                                            </strong>
                                                            <small>
                                                                {t(
                                                                    learningStates[
                                                                        record
                                                                            .state
                                                                    ] ??
                                                                        'Access unavailable',
                                                                )}
                                                            </small>
                                                            {record.startsAt && (
                                                                <small>
                                                                    {t(
                                                                        'Starts',
                                                                    )}
                                                                    :{' '}
                                                                    {format.date(
                                                                        record.startsAt,
                                                                    )}
                                                                </small>
                                                            )}
                                                            {record.endsAt && (
                                                                <small>
                                                                    {t('Ends')}:{' '}
                                                                    {format.date(
                                                                        record.endsAt,
                                                                    )}
                                                                </small>
                                                            )}
                                                            {courseOperations(
                                                                record,
                                                                learningOperations,
                                                            ).length > 0 && (
                                                                <Button
                                                                    size="sm"
                                                                    onClick={() =>
                                                                        setManagingLearning(
                                                                            record,
                                                                        )
                                                                    }
                                                                >
                                                                    {t(
                                                                        'Manage course access',
                                                                    )}
                                                                </Button>
                                                            )}
                                                        </span>
                                                    </div>
                                                ),
                                            )}
                                            {!learningAccess.rows.length && (
                                                <p className="access-role-note">
                                                    {t(
                                                        'No learning access records',
                                                    )}
                                                </p>
                                            )}
                                        </div>
                                        <div className="access-role-pager">
                                            <Button
                                                size="sm"
                                                disabled={
                                                    learningAccess.page <= 1
                                                }
                                                aria-label={t('Previous page')}
                                                onClick={() =>
                                                    visit({
                                                        client: selected.id,
                                                        detail: 'learning',
                                                        detail_page:
                                                            learningAccess.page -
                                                            1,
                                                    })
                                                }
                                            >
                                                <ChevronLeft size={16} />
                                            </Button>
                                            <span>
                                                {format.number(
                                                    learningAccess.page,
                                                )}{' '}
                                                /{' '}
                                                {format.number(
                                                    Math.max(
                                                        1,
                                                        Math.ceil(
                                                            learningAccess.total /
                                                                learningAccess.perPage,
                                                        ),
                                                    ),
                                                )}
                                            </span>
                                            <Button
                                                size="sm"
                                                disabled={
                                                    learningAccess.page *
                                                        learningAccess.perPage >=
                                                    learningAccess.total
                                                }
                                                aria-label={t('Next page')}
                                                onClick={() =>
                                                    visit({
                                                        client: selected.id,
                                                        detail: 'learning',
                                                        detail_page:
                                                            learningAccess.page +
                                                            1,
                                                    })
                                                }
                                            >
                                                <ChevronRight size={16} />
                                            </Button>
                                        </div>
                                    </Panel>
                                </div>
                            ) : (
                                <>
                                    <dl>
                                        <dt>
                                            <Mail size={14} />
                                            {t('Email')}
                                        </dt>
                                        <dd>{selected.email}</dd>
                                        <dt>
                                            <ShieldCheck size={14} />
                                            {t('Email verification')}
                                        </dt>
                                        <dd>
                                            {t(
                                                selected.emailVerified
                                                    ? 'Verified'
                                                    : 'Not verified',
                                            )}
                                        </dd>
                                    </dl>
                                    <Panel title={t('Client relationships')}>
                                        <div className="access-client-records">
                                            {sources.map((source) => (
                                                <div key={source.id}>
                                                    <source.icon size={19} />
                                                    <span>
                                                        {t(source.record)}
                                                    </span>
                                                    <strong>
                                                        {format.number(
                                                            selected[source.id],
                                                        )}
                                                    </strong>
                                                </div>
                                            ))}
                                        </div>
                                    </Panel>
                                </>
                            )}
                        </Panel>
                    )}
                </div>
            </div>
            {selected && resetting && clientSecurity?.canRequestReset && (
                <ClientPasswordResetDialog
                    path={path}
                    clientId={selected.id}
                    email={selected.email}
                    close={() => setResetting(false)}
                />
            )}
            {selected &&
                managingPurchase &&
                digitalOperations(managingPurchase, purchaseOperations).length >
                    0 && (
                    <ChangePurchaseDialog
                        key={managingPurchase.id}
                        path={path}
                        client={selected}
                        record={managingPurchase}
                        operations={digitalOperations(
                            managingPurchase,
                            purchaseOperations,
                        )}
                        close={() => setManagingPurchase(null)}
                    />
                )}
            {selected &&
                managingLearning &&
                courseOperations(managingLearning, learningOperations).length >
                    0 && (
                    <ChangeLearningDialog
                        key={managingLearning.id}
                        path={path}
                        client={selected}
                        record={managingLearning}
                        operations={courseOperations(
                            managingLearning,
                            learningOperations,
                        )}
                        close={() => setManagingLearning(null)}
                    />
                )}
            {selected && revoking && canRevokeProjects && (
                <RevokeProjectDialog
                    key={revoking.id}
                    path={path}
                    client={selected}
                    project={revoking}
                    close={() => setRevoking(null)}
                />
            )}
        </>
    );
}
