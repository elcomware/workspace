import { Head, router, useForm } from '@inertiajs/react';
import {
    CalendarClock,
    Check,
    ChevronRight,
    Clock,
    History,
    KeyRound,
    ShieldCheck,
    UserRound,
    X,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Button } from '@/components/design-system/Button';
import { Combobox } from '@/components/design-system/Controls';
import { DateField } from '@/components/design-system/DateField';
import {
    DataTable,
    type DataColumn,
    type DataQuery,
} from '@/components/design-system/DataTable';
import { NativeModalFrame } from '@/components/design-system/NativeModalFrame';
import { Panel } from '@/components/design-system/Panel';
import { Metrics } from '@/components/design-system/OperationsKit';
import { TabList } from '@/components/design-system/TabList';
import { HelpTip } from '@/components/design-system/HelpTip';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import '@Modules/Access/resources/css/individual-grants.css';

type State = 'active' | 'expiring' | 'scheduled' | 'expired' | 'revoked';
type Scope = 'organization' | 'unit' | 'team';
type Row = {
    id: number;
    memberId: number;
    member: string;
    code: string;
    scope: Scope;
    scopeName: string | null;
    startsAt: string;
    endsAt: string | null;
    reason: string;
    grantor: string;
    grantedAt: string;
    revokedAt: string | null;
    revoker: string | null;
    revocationReason: string | null;
    state: State;
};
type Detail = Row & {
    inheritedRoles: string[];
    canRevoke: boolean;
    effectiveWithGrant: boolean;
    effectiveWithoutGrant: boolean;
};
type Register = {
    stats: {
        active: number;
        expiring: number;
        scheduled: number;
        revoked: number;
    };
    rows: Row[];
    selected: Detail | null;
    total: number;
    page: number;
    perPage: number;
    search: string;
    sort: { key: string; dir: 'asc' | 'desc' };
    filters: Record<string, string[]>;
    facets: Record<string, string[]>;
};
type Choice = { value: number; label: string };
type Kind = 'member' | 'permission' | 'unit' | 'team';

const statusLabels: Record<State, string> = {
    active: 'Active',
    expiring: 'Expiring',
    scheduled: 'Scheduled',
    expired: 'Expired',
    revoked: 'Revoked',
};
const scopeLabels: Record<Scope, string> = {
    organization: 'Organisation',
    unit: 'Business unit',
    team: 'Specific team',
};

function RemotePick({
    path,
    kind,
    member,
    label,
    value,
    onChange,
}: {
    path: string;
    kind: Kind;
    member?: number;
    label: string;
    value: Choice | null;
    onChange: (item: Choice | null) => void;
}) {
    const { t } = useT();
    const [choices, setChoices] = useState<Choice[]>([]);
    const [pending, setPending] = useState(false);
    const [error, setError] = useState(false);
    const request = useRef<AbortController | null>(null);
    const timeout = useRef<number | undefined>(undefined);
    useEffect(() => {
        return () => {
            request.current?.abort();
            window.clearTimeout(timeout.current);
        };
    }, []);
    function search(term: string) {
        request.current?.abort();
        window.clearTimeout(timeout.current);
        setPending(true);
        setError(false);
        timeout.current = window.setTimeout(async () => {
            const controller = new AbortController();
            request.current = controller;
            const query = new URLSearchParams({ kind, search: term });
            if (member) query.set('member', String(member));
            try {
                const response = await fetch(path + '/choices?' + query, {
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json' },
                    signal: controller.signal,
                });
                if (!response.ok) throw new Error('choices');
                const result = (await response.json()) as { choices: Choice[] };
                if (!controller.signal.aborted) setChoices(result.choices);
            } catch {
                if (!controller.signal.aborted) setError(true);
            } finally {
                if (!controller.signal.aborted) setPending(false);
            }
        }, 180);
    }
    const options =
        value && !choices.some((item) => item.value === value.value)
            ? [value, ...choices]
            : choices;
    return (
        <div className="access-grant-field">
            <Combobox
                label={label}
                value={value?.value ?? ''}
                options={options}
                placeholder={t('Choose')}
                onChange={(id) =>
                    onChange(
                        options.find((item) => String(item.value) === id) ??
                            null,
                    )
                }
                remote={{
                    onSearch: search,
                    pending,
                    emptyText: t(
                        error
                            ? 'Unable to load choices'
                            : 'No matching options',
                    ),
                }}
            />
        </div>
    );
}

function GrantDialog({ path, close }: { path: string; close: () => void }) {
    const { t } = useT();
    const [step, setStep] = useState<1 | 2>(1);
    const [member, setMember] = useState<Choice | null>(null);
    const [permission, setPermission] = useState<Choice | null>(null);
    const [scope, setScope] = useState<Scope>('organization');
    const [scopeItem, setScopeItem] = useState<Choice | null>(null);
    const [starts, setStarts] = useState('');
    const [ends, setEnds] = useState('');
    const [reason, setReason] = useState('');
    const form = useForm({
        member_id: null as number | null,
        permission_id: null as number | null,
        unit_id: null as number | null,
        team_id: null as number | null,
        starts_at: '',
        ends_at: '',
        reason: '',
    });
    const valid =
        member &&
        permission &&
        (scope === 'organization' || scopeItem) &&
        reason.trim() &&
        (!starts || !ends || ends > starts);
    const name = scopeItem?.label ?? t(scopeLabels[scope]);
    function submit() {
        if (!valid || !member || !permission) return;
        form.transform(() => ({
            member_id: member.value,
            permission_id: permission.value,
            unit_id: scope === 'unit' ? (scopeItem?.value ?? null) : null,
            team_id: scope === 'team' ? (scopeItem?.value ?? null) : null,
            starts_at: starts || null,
            ends_at: ends || null,
            reason: reason.trim(),
        }));
        form.post(path, {
            preserveScroll: true,
            onSuccess: close,
        });
    }
    return (
        <NativeModalFrame
            className="access-grant-modal"
            onRequestClose={() => !form.processing && close()}
            aria-labelledby="grant-title"
        >
            <div className="ew-modal-title access-grant-title" id="grant-title">
                <KeyRound size={19} />
                {t('Add individual permission')}
                <Button
                    size="sm"
                    variant="icon"
                    onClick={close}
                    disabled={form.processing}
                    aria-label={t('Close')}
                >
                    <X size={16} />
                </Button>
            </div>
            <ol className="access-grant-steps" aria-label={t('Progress')}>
                <li aria-current={step === 1 ? 'step' : undefined}>
                    <span>{step === 2 ? <Check size={12} /> : '1'}</span>
                    {t('Configure grant')}
                </li>
                <li aria-current={step === 2 ? 'step' : undefined}>
                    <span>2</span>
                    {t('Review and confirm')}
                </li>
            </ol>
            <div className="access-grant-modal-grid">
                <div className="access-grant-fields">
                    {step === 1 ? (
                        <>
                            <label>{t('Staff member')}</label>
                            <RemotePick
                                path={path}
                                kind="member"
                                label={t('Staff member')}
                                value={member}
                                onChange={(item) => {
                                    setMember(item);
                                    if (scope === 'team') setScopeItem(null);
                                }}
                            />
                            <label>{t('Permission')}</label>
                            <RemotePick
                                path={path}
                                kind="permission"
                                label={t('Permission')}
                                value={permission}
                                onChange={setPermission}
                            />
                            <label>{t('Scope')}</label>
                            <div className="access-grant-scope">
                                <Combobox
                                    label={t('Scope')}
                                    value={scope}
                                    options={Object.entries(scopeLabels).map(
                                        ([value, label]) => ({
                                            value,
                                            label: t(label),
                                        }),
                                    )}
                                    onChange={(value) => {
                                        setScope(value as Scope);
                                        setScopeItem(null);
                                    }}
                                />
                                {scope !== 'organization' && (
                                    <RemotePick
                                        key={
                                            scope + ':' + (member?.value ?? '')
                                        }
                                        path={path}
                                        member={member?.value}
                                        kind={scope}
                                        label={t(scopeLabels[scope])}
                                        value={scopeItem}
                                        onChange={setScopeItem}
                                    />
                                )}
                            </div>
                            <div className="access-grant-scope">
                                <label>
                                    {t('Effective from')}
                                    <DateField
                                        label={t('Effective from')}
                                        value={starts}
                                        onChange={setStarts}
                                        emptyLabel={t('Now')}
                                    />
                                </label>
                                <label>
                                    {t('Access ends on')}
                                    <DateField
                                        label={t('Access ends on')}
                                        value={ends}
                                        onChange={setEnds}
                                        emptyLabel={t('No end date')}
                                    />
                                </label>
                            </div>
                            <label>
                                {t('Reason')}
                                <textarea
                                    value={reason}
                                    onChange={(event) =>
                                        setReason(event.target.value)
                                    }
                                    maxLength={500}
                                    required
                                />
                            </label>
                        </>
                    ) : (
                        <dl className="access-grant-facts">
                            <dt>{t('Staff member')}</dt>
                            <dd>{member?.label}</dd>
                            <dt>{t('Permission')}</dt>
                            <dd>
                                <code>{permission?.label}</code>
                            </dd>
                            <dt>{t('Scope')}</dt>
                            <dd>{name}</dd>
                            <dt>{t('Effective from')}</dt>
                            <dd>{starts || t('Now')}</dd>
                            <dt>{t('Access ends on')}</dt>
                            <dd>{ends || t('No end date')}</dd>
                            <dt>{t('Reason')}</dt>
                            <dd>{reason}</dd>
                        </dl>
                    )}
                    {Object.values(form.errors).map((error, index) => (
                        <p
                            className="access-grant-error"
                            role="alert"
                            key={index}
                        >
                            {error}
                        </p>
                    ))}
                </div>
                <Panel
                    title={
                        <>
                            <ShieldCheck size={15} /> {t('Requested access')}
                        </>
                    }
                >
                    <dl className="access-grant-facts">
                        <dt>{t('Staff member')}</dt>
                        <dd>{member?.label ?? '—'}</dd>
                        <dt>{t('Permission')}</dt>
                        <dd>{permission?.label ?? '—'}</dd>
                        <dt>{t('Scope')}</dt>
                        <dd>{name}</dd>
                    </dl>
                    <p className="access-grant-note">
                        {t('Existing roles and other scopes will not change.')}
                    </p>
                    <HelpTip label={t('Permission')}>
                        {t(
                            'Only a specific permission can be granted here. Role management is separate.',
                        )}
                    </HelpTip>
                </Panel>
            </div>
            <div className="access-grant-dialog-actions">
                {step === 2 && (
                    <Button
                        onClick={() => setStep(1)}
                        disabled={form.processing}
                    >
                        {t('Back')}
                    </Button>
                )}
                <Button onClick={close} disabled={form.processing}>
                    {t('Cancel')}
                </Button>
                <Button
                    variant="primary"
                    loading={form.processing}
                    disabled={!valid}
                    onClick={() => (step === 1 ? setStep(2) : submit())}
                >
                    {step === 1 ? t('Review grant') : t('Confirm grant')}
                </Button>
            </div>
        </NativeModalFrame>
    );
}

function RevokeDialog({
    path,
    grant,
    close,
}: {
    path: string;
    grant: Detail;
    close: () => void;
}) {
    const { t } = useT();
    const form = useForm({ reason: '' });
    return (
        <NativeModalFrame
            className="access-grant-revoke"
            onRequestClose={() => !form.processing && close()}
            aria-labelledby="revoke-title"
        >
            <div className="ew-modal-title" id="revoke-title">
                <ShieldCheck size={18} /> {t('Revoke grant')}
            </div>
            <div className="access-grant-fields">
                <p>
                    {grant.member} · <code>{grant.code}</code> ·{' '}
                    {grant.scopeName ?? t(scopeLabels[grant.scope])}
                </p>
                <p className="access-grant-note">
                    {t(
                        'Only this direct grant will end. Existing roles and history are retained.',
                    )}
                </p>
                <label>
                    {t('Reason')}
                    <textarea
                        value={form.data.reason}
                        onChange={(e) => form.setData('reason', e.target.value)}
                        maxLength={500}
                        required
                    />
                </label>
                {form.errors.reason && (
                    <p role="alert" className="access-grant-error">
                        {form.errors.reason}
                    </p>
                )}
                <div className="access-grant-dialog-actions">
                    <Button
                        data-dialog-initial-focus
                        onClick={close}
                        disabled={form.processing}
                    >
                        {t('Cancel')}
                    </Button>
                    <Button
                        variant="danger"
                        disabled={!form.data.reason.trim()}
                        loading={form.processing}
                        onClick={() =>
                            form.post(path + '/' + grant.id + '/revoke', {
                                preserveScroll: true,
                                onSuccess: close,
                            })
                        }
                    >
                        {t('Revoke grant')}
                    </Button>
                </div>
            </div>
        </NativeModalFrame>
    );
}

export default function IndividualGrants({
    organization,
    register,
    canCreate,
    canRevoke,
}: {
    organization: { slug: string; name: string };
    register: Register;
    canCreate: boolean;
    canRevoke: boolean;
}) {
    const { t } = useT(),
        format = useFormat();
    const path = '/work/' + organization.slug + '/access/grants';
    const [createOpen, setCreateOpen] = useState(false);
    const [revokeOpen, setRevokeOpen] = useState(false);
    const [tab, setTab] = useState<'access' | 'history'>('access');
    const selected = register.selected;
    function visit(query: DataQuery, grant?: number) {
        router.get(
            path,
            {
                search: query.search,
                state: query.filters.state ?? [],
                page: query.page,
                perPage: query.perPage,
                sort: query.sort?.key ?? 'id',
                direction: query.sort?.dir ?? 'desc',
                grant: grant ?? selected?.id,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }
    const query: DataQuery = {
        page: register.page,
        perPage: register.perPage,
        sort: register.sort,
        filters: register.filters,
        search: register.search,
    };
    const columns: DataColumn<Row>[] = [
        {
            key: 'member',
            label: t('Staff member'),
            value: (row) => row.member,
            render: (row) => (
                <Button
                    variant="ghost"
                    size="sm"
                    onClick={() => {
                        setTab('access');
                        visit(query, row.id);
                    }}
                    className="access-grant-person"
                >
                    <UserRound size={14} />
                    {row.member}
                </Button>
            ),
            phone: 'title',
        },
        {
            key: 'permission',
            label: t('Permission'),
            value: (row) => row.code,
            render: (row) => (
                <code className="access-grant-code" title={row.code}>
                    {row.code}
                </code>
            ),
            phone: 'meta',
        },
        {
            key: 'scope',
            label: t('Scope'),
            value: (row) => row.scopeName ?? t(scopeLabels[row.scope]),
            sortable: false,
        },
        {
            key: 'starts',
            label: t('Effective dates'),
            value: (row) => row.startsAt,
            render: (row) => (
                <span className="access-grant-window">
                    <span>{format.date(row.startsAt)}</span>
                    <span>
                        {row.endsAt
                            ? format.date(row.endsAt)
                            : t('No end date')}
                    </span>
                </span>
            ),
            phone: 'hide',
        },
        {
            key: 'reason',
            label: t('Reason'),
            value: (row) => row.reason,
            sortable: false,
            phone: 'hide',
            render: (row) => (
                <span className="access-grant-reason" title={row.reason}>
                    {row.reason}
                </span>
            ),
        },
        {
            key: 'state',
            label: t('Status'),
            value: (row) => row.state,
            filter: true,
            facetLabel: (value) => t(statusLabels[value as State] ?? value),
            render: (row) => (
                <span className="access-grant-status" data-state={row.state}>
                    {t(statusLabels[row.state])}
                </span>
            ),
            phone: 'meta',
        },
    ];
    return (
        <main className="access-grant-desk op" data-workspace="access">
            <Head title={t('Individual grants')} />
            <section className="access-grant-summary">
                <Metrics
                    items={[
                        [
                            t('Active grants'),
                            register.stats.active,
                            ShieldCheck,
                        ],
                        [t('Expiring'), register.stats.expiring, CalendarClock],
                        [t('Scheduled'), register.stats.scheduled, Clock],
                        [t('Revoked'), register.stats.revoked, History],
                    ]}
                />
                <div className="access-grant-top-actions">
                    {canCreate && (
                        <Button
                            variant="primary"
                            size="sm"
                            onClick={() => setCreateOpen(true)}
                        >
                            <KeyRound size={15} />
                            {t('Add grant')}
                        </Button>
                    )}
                </div>
            </section>
            <div className="access-grant-grid">
                <DataTable
                    id="access-individual-grants"
                    heading={
                        <>
                            <KeyRound size={15} /> {t('Individual grants')}
                        </>
                    }
                    rows={register.rows}
                    columns={columns}
                    serverState={{
                        total: register.total,
                        page: register.page,
                        perPage: register.perPage,
                        search: register.search,
                        sort: register.sort,
                        filters: register.filters,
                        facets: register.facets,
                    }}
                    onQueryChange={(value) => visit(value)}
                    pageSize={20}
                    pageSizes={[10, 20, 25, 50]}
                    maxPageSize={50}
                    allowExport={false}
                    activeRowId={selected?.id}
                    inlineFilters
                    empty={t('No individual grants')}
                    actions={(row) => [
                        {
                            label: t('View details'),
                            icon: ChevronRight,
                            run: () => visit(query, row.id),
                        },
                    ]}
                />
                <Panel className="access-grant-inspector">
                    {selected ? (
                        <>
                            <TabList
                                id="individual-grant-detail"
                                label={t('Grant details')}
                                value={tab}
                                onChange={setTab}
                                attached
                                items={[
                                    {
                                        id: 'access',
                                        label: t('Access'),
                                        icon: KeyRound,
                                    },
                                    {
                                        id: 'history',
                                        label: t('History'),
                                        icon: History,
                                    },
                                ]}
                            />
                            <section className="access-grant-inspector-body">
                                <div className="access-grant-selected">
                                    <div className="access-grant-avatar">
                                        <UserRound size={21} />
                                    </div>
                                    <div>
                                        <strong>{selected.member}</strong>
                                        <span>
                                            <code>{selected.code}</code>
                                        </span>
                                    </div>
                                    <span
                                        className="access-grant-status"
                                        data-state={selected.state}
                                    >
                                        {t(statusLabels[selected.state])}
                                    </span>
                                </div>
                                {tab === 'access' ? (
                                    <>
                                        <Panel title={t('Effective access')}>
                                            <dl className="access-grant-facts">
                                                <dt>
                                                    {t('Without this grant')}
                                                </dt>
                                                <dd>
                                                    {t(
                                                        selected.effectiveWithoutGrant
                                                            ? 'Allowed'
                                                            : 'Not effective',
                                                    )}
                                                </dd>
                                                <dt>{t('With this grant')}</dt>
                                                <dd>
                                                    {t(
                                                        selected.effectiveWithGrant
                                                            ? 'Allowed'
                                                            : 'Not effective',
                                                    )}
                                                </dd>
                                            </dl>
                                        </Panel>
                                        <Panel title={t('Inherited roles')}>
                                            <div className="access-grant-inherited">
                                                {selected.inheritedRoles
                                                    .length ? (
                                                    selected.inheritedRoles.map(
                                                        (role) => (
                                                            <span key={role}>
                                                                {role}
                                                            </span>
                                                        ),
                                                    )
                                                ) : (
                                                    <p>
                                                        {t(
                                                            'No matching inherited role',
                                                        )}
                                                    </p>
                                                )}
                                            </div>
                                            <p className="access-grant-note">
                                                {t(
                                                    'Existing roles and other scopes will not change.',
                                                )}
                                            </p>
                                        </Panel>
                                        <dl className="access-grant-facts">
                                            <dt>{t('Permission')}</dt>
                                            <dd>
                                                <code>{selected.code}</code>
                                            </dd>
                                            <dt>{t('Scope')}</dt>
                                            <dd>
                                                {selected.scopeName ??
                                                    t(
                                                        scopeLabels[
                                                            selected.scope
                                                        ],
                                                    )}
                                            </dd>
                                            <dt>{t('Reason')}</dt>
                                            <dd>{selected.reason}</dd>
                                            <dt>{t('Granted by')}</dt>
                                            <dd>{selected.grantor}</dd>
                                            <dt>{t('Effective from')}</dt>
                                            <dd>
                                                {format.dateTime(
                                                    selected.startsAt,
                                                )}
                                            </dd>
                                            <dt>{t('Access ends on')}</dt>
                                            <dd>
                                                {selected.endsAt
                                                    ? format.dateTime(
                                                          selected.endsAt,
                                                      )
                                                    : t('No end date')}
                                            </dd>
                                        </dl>
                                        {canRevoke && selected.canRevoke && (
                                            <Button
                                                variant="danger"
                                                size="sm"
                                                onClick={() =>
                                                    setRevokeOpen(true)
                                                }
                                            >
                                                {t('Revoke grant')}
                                            </Button>
                                        )}
                                    </>
                                ) : (
                                    <dl className="access-grant-facts">
                                        <dt>{t('Granted by')}</dt>
                                        <dd>{selected.grantor}</dd>
                                        <dt>{t('Created')}</dt>
                                        <dd>
                                            {format.dateTime(
                                                selected.grantedAt,
                                            )}
                                        </dd>
                                        {selected.revokedAt && (
                                            <>
                                                <dt>{t('Revoked by')}</dt>
                                                <dd>{selected.revoker}</dd>
                                                <dt>{t('Revoked')}</dt>
                                                <dd>
                                                    {format.dateTime(
                                                        selected.revokedAt,
                                                    )}
                                                </dd>
                                                <dt>{t('Reason')}</dt>
                                                <dd>
                                                    {selected.revocationReason}
                                                </dd>
                                            </>
                                        )}
                                    </dl>
                                )}
                            </section>
                        </>
                    ) : (
                        <div className="access-grant-placeholder">
                            <KeyRound size={26} />
                            <strong>{t('Select an individual grant')}</strong>
                            <p>
                                {t(
                                    'Review the permission, scope and history here.',
                                )}
                            </p>
                        </div>
                    )}
                </Panel>
            </div>
            {createOpen && (
                <GrantDialog path={path} close={() => setCreateOpen(false)} />
            )}
            {revokeOpen && selected && (
                <RevokeDialog
                    path={path}
                    grant={selected}
                    close={() => setRevokeOpen(false)}
                />
            )}
        </main>
    );
}
