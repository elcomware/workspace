import { accessOperationColumns } from '@/lib/access-resource-operations';
import { Head, router, useForm } from '@inertiajs/react';
import { AccessEventHistory } from '@Modules/Access/resources/js/Components/AccessEventHistory';
import {
    Check,
    Eye,
    Pencil,
    Trash2,
    Download,
    Pause,
    Play,
    RotateCcw,
    Lock,
    Unlock,
    MailPlus,
    Ban,
    Asterisk,
    Settings2,
    Crown,
    Wallet,
    FileText,
    FolderKanban,
    ShoppingBag,
    GraduationCap,
    Mail,
    Box,
    type LucideIcon,
    ChevronLeft,
    ChevronRight,
    CircleHelp,
    KeyRound,
    History,
    Layers3,
    Minus,
    Plus,
    X,
    Search,
    ShieldCheck,
    Square,
    UsersRound,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import { Button } from '@/components/design-system/Button';
import { Combobox } from '@/components/design-system/Controls';
import { Panel } from '@/components/design-system/Panel';
import { TabList } from '@/components/design-system/TabList';
import { HelpTip } from '@/components/design-system/HelpTip';
import { NativeModalFrame } from '@/components/design-system/NativeModalFrame';
import { Input } from '@/components/ui/input';
import InputError from '@/components/input-error';
import { useT } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import '@styles/design-system/access-register.css';

type Cell = {
    code: string;
    description: string;
    includedBy: string[];
    canonical: boolean;
    state: 'granted' | 'inherited' | 'not_granted';
};
type Resource = {
    resource: string;
    domain: string;
    operations: Record<string, Cell>;
};
type Legacy = Cell & { domain: string };
type RoleRow = {
    id: number;
    code: string;
    title: string;
    memberCount: number | null;
};
type RoleDetail = RoleRow & {
    directCodes: string[];
    revision: string;
    editable: boolean;
    matrix: Resource[];
    legacy: Legacy[];
    memberAssignments: Array<{
        id: number;
        name: string;
        unit: string | null;
        team: string | null;
        starts: string;
        ends: string | null;
    }>;
};
type Register = {
    rows: RoleRow[];
    total: number;
    page: number;
    perPage: number;
    search: string;
    selected: RoleDetail | null;
    domains: string[];
};
const stateLabels = {
    granted: 'Granted',
    inherited: 'Inherited',
    not_granted: 'Not granted',
} as const;
const resourceLabels: Record<string, string> = {
    'access.roles': 'Roles',
    'communications.conversations': 'Inbox',
    'communications.mail': 'Mail queue',
    'documents.entries': 'Documents',
    'documents.brands': 'Permission resource Brand profiles',
    'documents.templates': 'Permission resource Document templates',
    'sales.orders': 'Orders',
    'sales.contacts': 'Contacts',
    'sales.accounts': 'Client accounts',
    'sales.pipeline': 'Sales pipeline',
    'sales.proposals': 'Proposals',
    'access.role_assignments': 'Role assignments',
    'access.individual_grants': 'Individual grants',
    'access.staff_accounts': 'Team accounts',
    'access.staff_invitations': 'Staff invitations',
    'access.staff_security': 'Staff security',
    'access.client_accounts': 'Client accounts',
    'access.client_security': 'Client security',
    'access.client_projects': 'Project access records',
    'access.client_learning': 'Learning access records',
    'access.client_purchase_claims': 'Buyer claims',
    'access.client_purchases': 'Digital purchase access',
    'access.client_invitations': 'Client invitations',
};
const domainLabels: Record<string, string> = {
    access: 'Access',
    documents: 'Documents',
    communications: 'Communications',
    finance: 'Finance',
    sales: 'Sales',
    people: 'People',
    delivery: 'Delivery',
    publishing: 'Publishing',
    learning: 'Learning',
    strategy: 'Strategy',
};

const operationIcons: Record<string, LucideIcon> = {
    view: Eye,
    view_all: Eye,
    review: Check,
    finalize: ShieldCheck,
    archive: Ban,
    create: Plus,
    update: Pencil,
    delete: Trash2,
    approve: Check,
    confirm: Check,
    accept: ShieldCheck,
    cancel: Ban,
    export: Download,
    suspend: Pause,
    resume: Play,
    reactivate: RotateCcw,
    request_reset: KeyRound,
    hold: Lock,
    release: Unlock,
    issue: MailPlus,
    revoke: Ban,
    manage: ShieldCheck,
    '*': Asterisk,
};
const operationCaptions: Record<string, string> = {
    view: 'Permission mini View',
    view_all: 'Permission mini View all',
    review: 'Permission mini Review',
    finalize: 'Permission mini Finalize',
    archive: 'Permission mini Archive',
    create: 'Permission mini Add',
    update: 'Permission mini Edit',
    delete: 'Permission mini Delete',
    approve: 'Permission mini Approve',
    confirm: 'Permission mini Confirm',
    accept: 'Permission mini Accept',
    cancel: 'Permission mini Cancel',
    export: 'Permission mini Export',
    suspend: 'Permission mini Suspend',
    resume: 'Permission mini Resume',
    reactivate: 'Permission mini Reactivate',
    request_reset: 'Permission mini Reset',
    hold: 'Permission mini Hold',
    release: 'Permission mini Release',
    issue: 'Permission mini Invite',
    revoke: 'Permission mini Revoke',
    manage: 'Permission mini Manage',
    '*': '*',
};
const resourceIcons: Record<string, LucideIcon> = {
    'access.roles': ShieldCheck,
    'communications.conversations': Mail,
    'communications.mail': Mail,
    'documents.entries': FileText,
    'documents.brands': FileText,
    'documents.templates': FileText,
    'sales.orders': ShoppingBag,
    'sales.contacts': UsersRound,
    'sales.accounts': UsersRound,
    'sales.pipeline': Layers3,
    'sales.proposals': FileText,
    'access.role_assignments': Layers3,
    'access.individual_grants': KeyRound,
    'access.staff_accounts': UsersRound,
    'access.staff_invitations': Mail,
    'access.staff_security': Lock,
    'access.client_accounts': UsersRound,
    'access.client_security': Lock,
    'access.client_projects': FolderKanban,
    'access.client_learning': GraduationCap,
    'access.client_purchase_claims': ShoppingBag,
    'access.client_purchases': ShoppingBag,
    'access.client_invitations': Mail,
};
function RoleSymbol({ code, size = 18 }: { code: string; size?: number }) {
    const Icon = /director|owner|executive/.test(code)
        ? Crown
        : /finance/.test(code)
          ? Wallet
          : /people|hr/.test(code)
            ? UsersRound
            : /delivery/.test(code)
              ? Box
              : /cms|editor|publish/.test(code)
                ? FileText
                : ShieldCheck;
    const tone = /finance|director|owner/.test(code)
        ? 'gold'
        : /people/.test(code)
          ? 'green'
          : /cms|delivery/.test(code)
            ? 'blue'
            : 'neutral';
    return (
        <span className="access-role-symbol" data-tone={tone}>
            <Icon size={size} />
        </span>
    );
}

function StateIcon({ cell }: { cell?: Cell }) {
    return !cell ? (
        <Minus className="role-disabled" size={15} />
    ) : cell.state === 'granted' ? (
        <Check className="role-granted" size={15} />
    ) : cell.state === 'inherited' ? (
        <Minus className="role-inherited" size={15} />
    ) : (
        <Square size={15} />
    );
}

function CreateRoleDialog({
    path,
    close,
}: {
    path: string;
    close: () => void;
}) {
    const { t } = useT();
    const form = useForm({ title: '', code: '', directory: true });
    const [manualCode, setManualCode] = useState(false);
    function titleChanged(title: string) {
        const code = title
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .toLowerCase()
            .replace(/[^a-z0-9]+/g, '_')
            .replace(/^_+|_+$/g, '')
            .slice(0, 60);
        form.setData({
            ...form.data,
            title,
            code: manualCode ? form.data.code : code,
        });
    }
    return (
        <NativeModalFrame
            className="access-role-modal"
            onRequestClose={() => !form.processing && close()}
            aria-labelledby="create-role-title"
        >
            <header className="access-role-modal-head">
                <h2 id="create-role-title" className="ew-modal-title">
                    <ShieldCheck size={18} />
                    {t('Create role')}
                </h2>
                <Button
                    variant="icon"
                    size="sm"
                    disabled={form.processing}
                    onClick={close}
                    aria-label={t('Close')}
                >
                    <X size={16} />
                </Button>
            </header>
            <form
                onSubmit={(event) => {
                    event.preventDefault();
                    form.post(path, { preserveScroll: true, onSuccess: close });
                }}
            >
                <div className="access-role-modal-fields">
                    <p>
                        {t('This role starts with no permissions or members.')}
                    </p>
                    <label htmlFor="new-role-title">{t('Role title')}</label>
                    <Input
                        id="new-role-title"
                        data-dialog-initial-focus
                        value={form.data.title}
                        required
                        maxLength={120}
                        onChange={(event) => titleChanged(event.target.value)}
                        aria-invalid={Boolean(form.errors.title)}
                    />
                    <InputError message={form.errors.title} />
                    <label htmlFor="new-role-code">
                        {t('Role code')}{' '}
                        <HelpTip label={t('Role code')}>
                            {t(
                                'Use lowercase letters, numbers and underscores.',
                            )}
                        </HelpTip>
                    </label>
                    <Input
                        id="new-role-code"
                        value={form.data.code}
                        required
                        pattern="[a-z0-9_]+"
                        maxLength={60}
                        onChange={(event) => {
                            setManualCode(true);
                            form.setData('code', event.target.value);
                        }}
                        aria-invalid={Boolean(form.errors.code)}
                    />
                    <InputError message={form.errors.code} />
                </div>
                <footer className="access-role-modal-foot">
                    <Button onClick={close} disabled={form.processing}>
                        {t('Cancel')}
                    </Button>
                    <Button
                        type="submit"
                        variant="primary"
                        loading={form.processing}
                        disabled={
                            !form.data.title.trim() ||
                            !/^[a-z0-9_]+$/.test(form.data.code)
                        }
                    >
                        <Plus size={16} />
                        {t('Create role')}
                    </Button>
                </footer>
            </form>
        </NativeModalFrame>
    );
}

function ReviewRoleDialog({
    path,
    role,
    original,
    codes,
    close,
    saved,
}: {
    path: string;
    role: RoleDetail;
    original: string[];
    codes: string[];
    close: () => void;
    saved: () => void;
}) {
    const { t } = useT();
    const form = useForm({
        codes,
        expected_revision: role.revision,
        reason: '',
    });
    const added = codes.filter((code) => !original.includes(code));
    const removed = original.filter((code) => !codes.includes(code));
    return (
        <NativeModalFrame
            className="access-role-modal"
            onRequestClose={() => !form.processing && close()}
            aria-labelledby="review-role-title"
        >
            <header className="access-role-modal-head">
                <h2 id="review-role-title" className="ew-modal-title">
                    <ShieldCheck size={18} />
                    {t('Review permission changes')}
                </h2>
                <Button
                    variant="icon"
                    size="sm"
                    disabled={form.processing}
                    onClick={close}
                    aria-label={t('Close')}
                >
                    <X size={16} />
                </Button>
            </header>
            <form
                onSubmit={(event) => {
                    event.preventDefault();
                    form.put(path + '/' + role.id + '/canonical-permissions', {
                        preserveScroll: true,
                        onSuccess: saved,
                    });
                }}
            >
                <div className="access-role-modal-fields">
                    <strong>{role.title}</strong>
                    <p>
                        {t(
                            'Only these direct resource permissions will change. Existing legacy permissions remain unchanged.',
                        )}
                    </p>
                    <div className="access-role-change-list">
                        {added.map((code) => (
                            <div key={code}>
                                <Plus className="role-granted" size={16} />
                                <code>{code}</code>
                            </div>
                        ))}
                        {removed.map((code) => (
                            <div key={code}>
                                <Minus size={16} />
                                <code>{code}</code>
                            </div>
                        ))}
                    </div>
                    <label htmlFor="role-edit-reason">{t('Reason')}</label>
                    <textarea
                        id="role-edit-reason"
                        data-dialog-initial-focus
                        required
                        maxLength={500}
                        value={form.data.reason}
                        onChange={(event) =>
                            form.setData('reason', event.target.value)
                        }
                    />
                    <InputError
                        message={
                            form.errors.reason ||
                            form.errors.expected_revision ||
                            form.errors.codes
                        }
                    />
                </div>
                <footer className="access-role-modal-foot">
                    <Button disabled={form.processing} onClick={close}>
                        {t('Back')}
                    </Button>
                    <Button
                        variant="primary"
                        type="submit"
                        loading={form.processing}
                        disabled={!form.data.reason.trim()}
                    >
                        {t('Confirm changes')}
                    </Button>
                </footer>
            </form>
        </NativeModalFrame>
    );
}

export default function Roles({
    organization,
    register,
    canViewAssignments,
    canViewAudit,
    canCreateRole,
    canUpdateRole,
    editableCodes,
    canManageLegacyRoles,
}: {
    organization: { slug: string; name: string };
    register: Register;
    canViewAssignments: boolean;
    canViewAudit: boolean;
    canCreateRole: boolean;
    canUpdateRole: boolean;
    editableCodes: string[];
    canManageLegacyRoles: boolean;
}) {
    const { t } = useT(),
        format = useFormat();
    const path = '/work/' + organization.slug + '/access/roles';
    const [roleSearch, setRoleSearch] = useState(register.search);
    const [createOpen, setCreateOpen] = useState(false);
    const [draft, setDraft] = useState<string[] | null>(null);
    const [review, setReview] = useState(false);
    const [resourceSearch, setResourceSearch] = useState('');
    const [domain, setDomain] = useState('all');
    const [selectedCode, setSelectedCode] = useState('');
    const [tab, setTab] = useState<'permissions' | 'members' | 'audit'>(
        'permissions',
    );
    const role = register.selected;
    const cells = useMemo(
        () =>
            role
                ? [
                      ...role.matrix.flatMap((row) =>
                          Object.values(row.operations),
                      ),
                      ...role.legacy,
                  ]
                : [],
        [role],
    );
    const original =
        role?.matrix.flatMap((row) =>
            Object.values(row.operations)
                .filter((cell) => cell.state === 'granted')
                .map((cell) => cell.code),
        ) ?? [];
    const dirty =
        draft !== null &&
        (draft.length !== original.length ||
            draft.some((code) => !original.includes(code)));
    function displayCell(cell: Cell): Cell {
        if (draft === null || !cell.canonical) return cell;
        return {
            ...cell,
            state: draft.includes(cell.code)
                ? 'granted'
                : cell.includedBy.some((code) => draft.includes(code))
                  ? 'inherited'
                  : 'not_granted',
        };
    }
    const selectedRaw =
        cells.find((cell) => cell.code === selectedCode) ??
        cells.find((cell) => cell.state === 'granted') ??
        cells[0];
    const selected = selectedRaw ? displayCell(selectedRaw) : undefined;
    const query = resourceSearch.trim().toLowerCase();
    const matches = (group: string, code: string, description: string) =>
        (domain === 'all' || domain === group) &&
        (!query || (code + ' ' + description).toLowerCase().includes(query));
    const resources =
        role?.matrix.filter((row) =>
            Object.values(row.operations).some((cell) =>
                matches(row.domain, cell.code, cell.description),
            ),
        ) ?? [];
    const legacy =
        role?.legacy.filter((cell) =>
            matches(cell.domain, cell.code, cell.description),
        ) ?? [];
    const groups = [...new Set(resources.map((row) => row.domain))];
    const pageCount = Math.max(1, Math.ceil(register.total / register.perPage));
    const visit = (search: string, page: number, roleId?: number) => {
        if (draft !== null) return;
        setSelectedCode('');
        setTab('permissions');
        router.get(
            path,
            { search, page, role: roleId },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };
    const select = (cell: Cell, toggle = false) => {
        if (toggle && draft !== null && editableCodes.includes(cell.code))
            setDraft(
                draft.includes(cell.code)
                    ? draft.filter((code) => code !== cell.code)
                    : [...draft, cell.code],
            );
        setSelectedCode(cell.code);
        setTab('permissions');
    };
    const actionCaption = (resource: string, key: string, fallback: string) => {
        if (resource === 'access.client_purchase_claims' && key === 'issue')
            return t('Prepare claim');
        if (resource === 'access.client_purchases' && key === 'release')
            return t('Release hold');
        return t(fallback);
    };
    const renderCellButton = (cell: Cell, caption?: string) => {
        const state = cell.code + ': ' + t(stateLabels[cell.state]);
        return (
            <button
                type="button"
                disabled={draft !== null && !editableCodes.includes(cell.code)}
                aria-pressed={
                    draft !== null ? draft.includes(cell.code) : undefined
                }
                className={
                    'access-role-cell' +
                    (caption ? ' access-role-action-chip' : '') +
                    (selected?.code === cell.code ? ' is-selected' : '')
                }
                aria-label={state}
                title={state}
                onClick={() => select(cell, true)}
            >
                <StateIcon cell={cell} />
                {caption && <span>{caption}</span>}
            </button>
        );
    };
    const label = (resource: string) => t(resourceLabels[resource] ?? resource);
    return (
        <>
            <Head title={t('Roles & permissions')} />
            <div className="access-role-desk access-role-workbench">
                <section className="v-panel access-role-pagehead">
                    <div className="access-role-pageidentity">
                        <span className="access-role-symbol" data-tone="gold">
                            <ShieldCheck size={24} />
                        </span>
                        <div>
                            <h1>{t('Roles & permissions')}</h1>
                            <p>
                                {t(
                                    'Review exact permissions granted to each role.',
                                )}
                            </p>
                        </div>
                    </div>
                    {canManageLegacyRoles && (
                        <Button
                            size="sm"
                            className="access-role-legacy-action"
                            aria-label={t('Manage roles')}
                            title={t('Manage roles')}
                            onClick={() =>
                                router.get(
                                    '/work/' +
                                        organization.slug +
                                        '/access?tab=permissions',
                                )
                            }
                        >
                            <Settings2 size={15} />
                            <span>{t('Manage roles')}</span>
                        </Button>
                    )}
                </section>
                <div className="access-role-grid">
                    <Panel
                        className="access-role-list"
                        title={t('Roles') + ' (' + register.total + ')'}
                        actions={
                            canCreateRole && (
                                <Button
                                    size="sm"
                                    variant="primary"
                                    onClick={() => setCreateOpen(true)}
                                    disabled={draft !== null}
                                >
                                    <Plus size={15} />
                                    {t('Create role')}
                                </Button>
                            )
                        }
                    >
                        <form
                            className="access-role-search"
                            onSubmit={(event) => {
                                event.preventDefault();
                                visit(roleSearch, 1);
                            }}
                        >
                            <Search size={17} />
                            <input
                                type="search"
                                aria-label={t('Search roles')}
                                disabled={draft !== null}
                                placeholder={t('Search roles')}
                                value={roleSearch}
                                onChange={(event) =>
                                    setRoleSearch(event.target.value)
                                }
                            />
                            <Button
                                size="sm"
                                type="submit"
                                variant="ghost"
                                disabled={draft !== null}
                            >
                                {t('Search')}
                            </Button>
                        </form>
                        <div className="access-role-mobile-picker">
                            <Combobox
                                label={t('Choose a role')}
                                disabled={draft !== null}
                                value={role ? String(role.id) : ''}
                                onChange={(value) =>
                                    visit(
                                        register.search,
                                        register.page,
                                        Number(value),
                                    )
                                }
                                options={register.rows.map((row) => ({
                                    value: String(row.id),
                                    label: row.title,
                                }))}
                            />
                        </div>
                        <div className="access-role-items">
                            {register.rows.map((row) => (
                                <button
                                    key={row.id}
                                    type="button"
                                    className="access-role-item"
                                    disabled={draft !== null}
                                    aria-pressed={role?.id === row.id}
                                    onClick={() =>
                                        visit(
                                            register.search,
                                            register.page,
                                            row.id,
                                        )
                                    }
                                >
                                    <RoleSymbol code={row.code} />
                                    <span>
                                        <strong title={row.title}>
                                            {row.title}
                                        </strong>
                                        <small>
                                            {row.memberCount === null
                                                ? row.code
                                                : t(
                                                      row.memberCount === 1
                                                          ? ':count role member'
                                                          : ':count role members',
                                                      {
                                                          count: format.number(
                                                              row.memberCount,
                                                          ),
                                                      },
                                                  )}
                                        </small>
                                    </span>
                                </button>
                            ))}
                            {!register.rows.length && (
                                <p className="access-role-empty">
                                    {t('No roles found')}
                                </p>
                            )}
                        </div>
                        {pageCount > 1 && (
                            <div className="access-role-pager">
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    disabled={
                                        draft !== null || register.page <= 1
                                    }
                                    onClick={() =>
                                        visit(
                                            register.search,
                                            register.page - 1,
                                        )
                                    }
                                    aria-label={t('Previous page')}
                                >
                                    <ChevronLeft size={17} />
                                </Button>
                                <span>
                                    {register.page} / {pageCount}
                                </span>
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    disabled={
                                        draft !== null ||
                                        register.page >= pageCount
                                    }
                                    onClick={() =>
                                        visit(
                                            register.search,
                                            register.page + 1,
                                        )
                                    }
                                    aria-label={t('Next page')}
                                >
                                    <ChevronRight size={17} />
                                </Button>
                            </div>
                        )}
                    </Panel>
                    <Panel
                        className="access-role-matrix"
                        title={
                            <span className="access-role-roleheading">
                                {role && (
                                    <RoleSymbol code={role.code} size={21} />
                                )}
                                <span>
                                    <strong>
                                        {role?.title ?? t('Permissions')}
                                    </strong>
                                    {role && <small>{role.code}</small>}
                                </span>
                            </span>
                        }
                        actions={
                            role && canUpdateRole ? (
                                draft !== null ? (
                                    <div className="access-role-actions">
                                        <Button
                                            size="sm"
                                            onClick={() => setDraft(null)}
                                        >
                                            {t('Discard changes')}
                                        </Button>
                                        <Button
                                            size="sm"
                                            variant="primary"
                                            disabled={!dirty}
                                            onClick={() => setReview(true)}
                                        >
                                            {t('Review changes')}
                                        </Button>
                                    </div>
                                ) : (
                                    <Button
                                        size="sm"
                                        disabled={!role.editable}
                                        onClick={() => setDraft(original)}
                                    >
                                        {t('Edit permissions')}
                                    </Button>
                                )
                            ) : undefined
                        }
                    >
                        {role ? (
                            <>
                                {draft !== null && (
                                    <p className="access-role-note">
                                        {t('Unsaved permission changes')}
                                    </p>
                                )}
                                {canUpdateRole && !role.editable && (
                                    <p className="access-role-note">
                                        {t(
                                            'This role is protected or assigned to you.',
                                        )}
                                    </p>
                                )}
                                <div className="access-role-toolbar">
                                    <label className="access-role-search">
                                        <Search size={17} />
                                        <input
                                            type="search"
                                            aria-label={t('Search resources')}
                                            placeholder={t('Search resources')}
                                            value={resourceSearch}
                                            onChange={(event) =>
                                                setResourceSearch(
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </label>
                                    <Combobox
                                        label={t('Domain')}
                                        value={domain}
                                        onChange={setDomain}
                                        options={[
                                            {
                                                value: 'all',
                                                label: t('All domains'),
                                            },
                                            ...register.domains.map((item) => ({
                                                value: item,
                                                label: t(
                                                    domainLabels[item] ?? item,
                                                ),
                                            })),
                                        ]}
                                    />
                                    <div className="access-role-legend">
                                        <span>
                                            <Check
                                                className="role-granted"
                                                size={15}
                                            />
                                            {t('Granted')}
                                        </span>
                                        <span>
                                            <Minus
                                                className="role-inherited"
                                                size={15}
                                            />
                                            {t('Inherited')}
                                        </span>
                                        <span>
                                            <Square size={15} />
                                            {t('Not granted')}
                                        </span>
                                        <span>
                                            <Minus
                                                className="role-disabled"
                                                size={15}
                                            />
                                            {t('Unavailable')}
                                        </span>
                                        <HelpTip
                                            label={t('Read-only role review')}
                                        >
                                            {t(
                                                'Only registered operations are shown. Legacy grants are listed separately.',
                                            )}
                                        </HelpTip>
                                    </div>
                                </div>
                                {groups.map((group) => {
                                    const groupResources = resources.filter(
                                        (row) => row.domain === group,
                                    );
                                    const operations =
                                        accessOperationColumns(groupResources);
                                    const compactActions =
                                        operations.length > 10;
                                    return (
                                        <div
                                            key={group}
                                            className="access-role-matrix-scroll"
                                        >
                                            <table
                                                className={
                                                    'access-role-matrix-table' +
                                                    (compactActions
                                                        ? ' access-role-matrix-actions'
                                                        : '')
                                                }
                                                aria-label={t(
                                                    domainLabels[group] ??
                                                        group,
                                                )}
                                            >
                                                <thead>
                                                    <tr>
                                                        <th>{t('Resource')}</th>
                                                        {compactActions ? (
                                                            <th scope="col">
                                                                {t(
                                                                    'Operations',
                                                                )}
                                                            </th>
                                                        ) : (
                                                            operations.map(
                                                                ([
                                                                    key,
                                                                    name,
                                                                ]) => {
                                                                    const Icon =
                                                                        operationIcons[
                                                                            key
                                                                        ] ??
                                                                        KeyRound;
                                                                    return (
                                                                        <th
                                                                            key={
                                                                                key
                                                                            }
                                                                            scope="col"
                                                                            data-operation={
                                                                                key
                                                                            }
                                                                            title={t(
                                                                                name,
                                                                            )}
                                                                            aria-label={t(
                                                                                name,
                                                                            )}
                                                                        >
                                                                            <span className="access-role-operation">
                                                                                <Icon
                                                                                    size={
                                                                                        15
                                                                                    }
                                                                                />
                                                                                <span className="role-operation-short">
                                                                                    {t(
                                                                                        operationCaptions[
                                                                                            key
                                                                                        ] ??
                                                                                            name,
                                                                                    )}
                                                                                </span>
                                                                                <span className="role-operation-full">
                                                                                    {t(
                                                                                        name,
                                                                                    )}
                                                                                </span>
                                                                            </span>
                                                                        </th>
                                                                    );
                                                                },
                                                            )
                                                        )}
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <tr className="access-role-domain">
                                                        <th
                                                            colSpan={
                                                                compactActions
                                                                    ? 2
                                                                    : operations.length +
                                                                      1
                                                            }
                                                        >
                                                            <span className="access-role-domain-label">
                                                                <Layers3
                                                                    size={16}
                                                                />
                                                                {t(
                                                                    domainLabels[
                                                                        group
                                                                    ] ?? group,
                                                                )}
                                                            </span>
                                                        </th>
                                                    </tr>
                                                    {groupResources.map(
                                                        (row) => (
                                                            <tr
                                                                key={
                                                                    row.resource
                                                                }
                                                            >
                                                                <th scope="row">
                                                                    <button
                                                                        type="button"
                                                                        onClick={() =>
                                                                            select(
                                                                                Object.values(
                                                                                    row.operations,
                                                                                )[0],
                                                                            )
                                                                        }
                                                                    >
                                                                        <span className="access-role-resource-icon">
                                                                            {(() => {
                                                                                const Icon =
                                                                                    resourceIcons[
                                                                                        row
                                                                                            .resource
                                                                                    ] ??
                                                                                    Layers3;
                                                                                return (
                                                                                    <Icon
                                                                                        size={
                                                                                            16
                                                                                        }
                                                                                    />
                                                                                );
                                                                            })()}
                                                                        </span>
                                                                        <span className="access-role-resource-caption">
                                                                            <strong>
                                                                                {label(
                                                                                    row.resource,
                                                                                )}
                                                                            </strong>
                                                                            <code
                                                                                title={
                                                                                    row.resource
                                                                                }
                                                                            >
                                                                                {
                                                                                    row.resource
                                                                                }
                                                                            </code>
                                                                        </span>
                                                                    </button>
                                                                </th>
                                                                {compactActions ? (
                                                                    <td>
                                                                        <div className="access-role-action-list">
                                                                            {operations.map(
                                                                                ([
                                                                                    key,
                                                                                    name,
                                                                                ]) => {
                                                                                    const rawCell =
                                                                                        row
                                                                                            .operations[
                                                                                            key
                                                                                        ];
                                                                                    if (
                                                                                        !rawCell
                                                                                    )
                                                                                        return null;
                                                                                    const cell =
                                                                                        displayCell(
                                                                                            rawCell,
                                                                                        );
                                                                                    return (
                                                                                        <span
                                                                                            key={
                                                                                                key
                                                                                            }
                                                                                        >
                                                                                            {renderCellButton(
                                                                                                cell,
                                                                                                actionCaption(
                                                                                                    row.resource,
                                                                                                    key,
                                                                                                    name,
                                                                                                ),
                                                                                            )}
                                                                                        </span>
                                                                                    );
                                                                                },
                                                                            )}
                                                                        </div>
                                                                    </td>
                                                                ) : (
                                                                    operations.map(
                                                                        ([
                                                                            key,
                                                                        ]) => {
                                                                            const rawCell =
                                                                                row
                                                                                    .operations[
                                                                                    key
                                                                                ];
                                                                            const cell =
                                                                                rawCell
                                                                                    ? displayCell(
                                                                                          rawCell,
                                                                                      )
                                                                                    : undefined;
                                                                            return (
                                                                                <td
                                                                                    key={
                                                                                        key
                                                                                    }
                                                                                >
                                                                                    {cell ? (
                                                                                        renderCellButton(
                                                                                            cell,
                                                                                        )
                                                                                    ) : (
                                                                                        <span
                                                                                            aria-label={t(
                                                                                                'Unavailable',
                                                                                            )}
                                                                                        >
                                                                                            <StateIcon />
                                                                                        </span>
                                                                                    )}
                                                                                </td>
                                                                            );
                                                                        },
                                                                    )
                                                                )}
                                                            </tr>
                                                        ),
                                                    )}
                                                </tbody>
                                            </table>
                                        </div>
                                    );
                                })}
                                {legacy.length > 0 && (
                                    <details
                                        open={
                                            query !== '' ||
                                            domain !== 'all' ||
                                            undefined
                                        }
                                    >
                                        <summary className="access-role-legacy-heading">
                                            {t('Legacy permissions')} (
                                            {legacy.length})
                                        </summary>
                                        <p className="access-role-note">
                                            {t(
                                                'These are exact existing permissions, not resource actions.',
                                            )}
                                        </p>
                                        <div className="access-role-legacy">
                                            {legacy.map((cell) => (
                                                <button
                                                    type="button"
                                                    key={cell.code}
                                                    className={
                                                        selected?.code ===
                                                        cell.code
                                                            ? 'is-selected'
                                                            : ''
                                                    }
                                                    onClick={() => select(cell)}
                                                >
                                                    <StateIcon cell={cell} />
                                                    <span>
                                                        <code>{cell.code}</code>
                                                        <small>
                                                            {t(
                                                                cell.description,
                                                            )}
                                                        </small>
                                                    </span>
                                                    <ChevronRight size={15} />
                                                </button>
                                            ))}
                                        </div>
                                    </details>
                                )}
                                {!resources.length && !legacy.length && (
                                    <p className="access-role-empty">
                                        {t('No matching permissions')}
                                    </p>
                                )}
                            </>
                        ) : (
                            <p className="access-role-empty">
                                {t('Choose a role')}
                            </p>
                        )}
                    </Panel>
                    <Panel className="access-role-inspector">
                        <TabList
                            id="role-inspector"
                            className="access-role-inspector-tabs"
                            label={t('Role details')}
                            attached
                            items={[
                                {
                                    id: 'permissions',
                                    label: t('Permissions'),
                                    icon: ShieldCheck,
                                },
                                ...(canViewAssignments
                                    ? [
                                          {
                                              id: 'members' as const,
                                              label: t('Members'),
                                              icon: UsersRound,
                                          },
                                      ]
                                    : []),
                                ...(canViewAudit
                                    ? [
                                          {
                                              id: 'audit' as const,
                                              label: t('History'),
                                              icon: History,
                                          },
                                      ]
                                    : []),
                            ]}
                            value={
                                tab === 'audit' && !canViewAudit
                                    ? 'permissions'
                                    : tab
                            }
                            onChange={setTab}
                        />
                        {role && tab === 'permissions' && selected ? (
                            <div className="access-role-inspector-body">
                                <div className="access-role-selected-heading">
                                    <span className="access-role-symbol">
                                        <KeyRound size={20} />
                                    </span>
                                    <div>
                                        <strong>
                                            {t(stateLabels[selected.state])}
                                        </strong>
                                        <code>{selected.code}</code>
                                    </div>
                                </div>
                                <section className="access-role-detail-section">
                                    <h3>{t('What this controls')}</h3>
                                    <p>{t(selected.description)}</p>
                                </section>
                                <section className="access-role-detail-section">
                                    <h3>{t('Grant source')}</h3>
                                    <p>
                                        {t(
                                            selected.state === 'inherited'
                                                ? 'This operation is included by a registered permission on the same resource.'
                                                : selected.state === 'granted'
                                                  ? 'This permission is granted directly to the selected role.'
                                                  : 'This role does not grant this operation.',
                                        )}
                                    </p>
                                </section>
                                {canViewAssignments && (
                                    <section className="access-role-detail-section">
                                        <h3>{t('Who gets this')}</h3>
                                        <Button
                                            size="sm"
                                            variant="ghost"
                                            onClick={() => setTab('members')}
                                        >
                                            <UsersRound size={16} />
                                            {t('Assigned members')} ·{' '}
                                            {role.memberCount ?? 0}
                                        </Button>
                                    </section>
                                )}
                                <p className="access-role-note">
                                    <CircleHelp size={16} />
                                    {t(
                                        'Actual access also depends on scope and active assignments.',
                                    )}
                                </p>
                            </div>
                        ) : role && tab === 'audit' && canViewAudit ? (
                            <div className="access-role-inspector-body">
                                <AccessEventHistory
                                    key={role.id + ':' + role.revision}
                                    path={path + '/' + role.id + '/history'}
                                />
                            </div>
                        ) : role && tab === 'members' && canViewAssignments ? (
                            <div className="access-role-inspector-body">
                                <Panel
                                    title={
                                        t('Assigned members') +
                                        ' (' +
                                        (role.memberCount ?? 0) +
                                        ')'
                                    }
                                >
                                    <Button
                                        size="sm"
                                        onClick={() =>
                                            router.get(
                                                '/work/' +
                                                    organization.slug +
                                                    '/access/role-assignments',
                                                { role: role.id },
                                            )
                                        }
                                    >
                                        {t('View role assignments')}
                                    </Button>
                                    <div className="access-role-members">
                                        {role.memberAssignments.map(
                                            (member) => (
                                                <div key={member.id}>
                                                    <UsersRound size={18} />
                                                    <span>
                                                        <strong>
                                                            {member.name}
                                                        </strong>
                                                        <small>
                                                            {member.team ??
                                                                member.unit ??
                                                                t(
                                                                    'Organisation',
                                                                )}{' '}
                                                            ·{' '}
                                                            {format.date(
                                                                member.starts,
                                                            )}
                                                        </small>
                                                    </span>
                                                </div>
                                            ),
                                        )}
                                        {!role.memberAssignments.length && (
                                            <p>{t('No active assignments')}</p>
                                        )}
                                    </div>
                                    {role.memberAssignments.length === 50 && (
                                        <p className="access-role-note">
                                            {t(
                                                'Showing up to 50 active assignments.',
                                            )}
                                        </p>
                                    )}
                                </Panel>
                            </div>
                        ) : (
                            <p className="access-role-empty">
                                {t('Choose a permission')}
                            </p>
                        )}
                    </Panel>
                </div>
            </div>
            {review && role && draft !== null && (
                <ReviewRoleDialog
                    path={path}
                    role={role}
                    original={original}
                    codes={draft}
                    close={() => setReview(false)}
                    saved={() => {
                        setReview(false);
                        setDraft(null);
                    }}
                />
            )}
            {createOpen && canCreateRole && (
                <CreateRoleDialog
                    path={path}
                    close={() => {
                        setCreateOpen(false);
                        setRoleSearch(register.search);
                    }}
                />
            )}
        </>
    );
}
