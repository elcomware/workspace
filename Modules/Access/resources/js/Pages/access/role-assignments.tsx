import { Head, router, useForm } from '@inertiajs/react';
import { AccessEventHistory } from '@Modules/Access/resources/js/Components/AccessEventHistory';
import { TabList } from '@/components/design-system/TabList';
import {
    ChevronLeft,
    ChevronRight,
    Search,
    UsersRound,
    History,
    Info,
    Plus,
    X,
} from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/design-system/Button';
import { Panel } from '@/components/design-system/Panel';
import { DateField } from '@/components/design-system/DateField';
import { Combobox } from '@/components/design-system/Controls';
import { useT } from '@/lib/i18n';
import { NativeModalFrame } from '@/components/design-system/NativeModalFrame';
import {
    RemotePick,
    type Choice,
} from '@Modules/Access/resources/js/Components/RemotePick';
import InputError from '@/components/input-error';
import { useFormat } from '@/lib/format';
import '@Modules/Access/resources/css/role-directory.css';

type Scope = 'organization' | 'unit' | 'team';
type State = 'active' | 'scheduled' | 'ended' | 'inactive';
type Row = {
    id: number;
    member: string;
    role: string;
    scope: Scope;
    scopeName: string | null;
    starts: string;
    ends: string | null;
    state: State;
    canEnd?: boolean;
};
type Register = {
    rows: Row[];
    total: number;
    page: number;
    perPage: number;
    search: string;
    scope: Scope | 'all';
    roleId: number | null;
    selected: Row | null;
};
const scopeLabels = {
    organization: 'Organisation',
    unit: 'Business unit',
    team: 'Specific team',
} as const;
const states = {
    active: 'Active',
    scheduled: 'Scheduled',
    ended: 'Ended',
    inactive: 'Inactive',
} as const;

function AssignmentDialog({
    path,
    close,
}: {
    path: string;
    close: () => void;
}) {
    const { t } = useT();
    const [member, setMember] = useState<Choice | null>(null);
    const [role, setRole] = useState<Choice | null>(null);
    const [scope, setScope] = useState<Scope>('organization');
    const [scopeItem, setScopeItem] = useState<Choice | null>(null);
    const form = useForm({
        member_id: null as number | null,
        role_id: null as number | null,
        unit_id: null as number | null,
        team_id: null as number | null,
        starts: '',
        ends: '',
    });
    const ready =
        !!member && !!role && (scope === 'organization' || !!scopeItem);
    return (
        <NativeModalFrame
            className="access-role-modal access-assignment-modal"
            onRequestClose={() => !form.processing && close()}
            aria-labelledby="assignment-title"
        >
            <header className="access-role-modal-head">
                <h2 id="assignment-title" className="ew-modal-title">
                    <UsersRound size={18} />
                    {t('Assign role')}
                </h2>
                <Button
                    size="sm"
                    variant="ghost"
                    onClick={close}
                    aria-label={t('Close')}
                >
                    <X size={16} />
                </Button>
            </header>
            <form
                onSubmit={(event) => {
                    event.preventDefault();
                    if (!ready) return;
                    form.transform((data) => ({
                        ...data,
                        member_id: member?.value ?? null,
                        role_id: role?.value ?? null,
                        unit_id:
                            scope === 'unit'
                                ? (scopeItem?.value ?? null)
                                : null,
                        team_id:
                            scope === 'team'
                                ? (scopeItem?.value ?? null)
                                : null,
                    }));
                    form.post(path, { preserveScroll: true, onSuccess: close });
                }}
            >
                <div className="access-role-modal-fields">
                    <label>{t('Member')}</label>
                    <RemotePick
                        path={path}
                        kind="member"
                        label={t('Member')}
                        value={member}
                        onChange={(item) => {
                            setMember(item);
                            setScopeItem(null);
                        }}
                    />
                    <InputError message={form.errors.member_id} />
                    <label>{t('Role')}</label>
                    <RemotePick
                        path={path}
                        kind="role"
                        label={t('Role')}
                        value={role}
                        onChange={setRole}
                    />
                    <InputError message={form.errors.role_id} />
                    <label>{t('Scope')}</label>
                    <Combobox
                        label={t('Scope')}
                        value={scope}
                        options={Object.entries(scopeLabels).map(
                            ([value, label]) => ({ value, label: t(label) }),
                        )}
                        onChange={(value) => {
                            setScope(value as Scope);
                            setScopeItem(null);
                        }}
                    />
                    {scope !== 'organization' && (
                        <>
                            <label>{t(scopeLabels[scope])}</label>
                            <RemotePick
                                key={scope + '-' + (member?.value ?? '')}
                                path={path}
                                kind={scope}
                                member={member?.value}
                                label={t(scopeLabels[scope])}
                                value={scopeItem}
                                onChange={setScopeItem}
                            />
                        </>
                    )}
                    <InputError
                        message={
                            form.errors.unit_id ||
                            form.errors.team_id ||
                            (form.errors as Record<string, string>).scope
                        }
                    />
                    <label>
                        {t('Starts')}
                        <DateField
                            label={t('Starts')}
                            value={form.data.starts}
                            onChange={(value) => form.setData('starts', value)}
                            emptyLabel={t('Now')}
                        />
                    </label>
                    <InputError message={form.errors.starts} />
                    <label>
                        {t('Ends')}
                        <DateField
                            label={t('Ends')}
                            value={form.data.ends}
                            onChange={(value) => form.setData('ends', value)}
                            emptyLabel={t('No expiry')}
                        />
                    </label>
                    <InputError message={form.errors.ends} />
                </div>
                <footer className="access-role-modal-foot">
                    <Button type="button" size="sm" onClick={close}>
                        {t('Cancel')}
                    </Button>
                    <Button
                        type="submit"
                        size="sm"
                        variant="primary"
                        disabled={!ready || form.processing}
                    >
                        {t('Assign role')}
                    </Button>
                </footer>
            </form>
        </NativeModalFrame>
    );
}

export default function RoleAssignments({
    organization,
    register,
    canCreate,
    canViewAudit,
}: {
    organization: { slug: string; name: string };
    register: Register;
    canCreate: boolean;
    canRevoke: boolean;
    canViewAudit: boolean;
}) {
    const { t } = useT();
    const format = useFormat();
    const path = '/work/' + organization.slug + '/access/role-assignments';
    const [creating, setCreating] = useState(false);
    const [ending, setEnding] = useState(false);
    const [detailTab, setDetailTab] = useState<'details' | 'history'>(
        'details',
    );
    const [search, setSearch] = useState(register.search);
    const selected = register.selected;
    const visit = (
        query: Partial<{
            search: string;
            page: number;
            scope: string;
            assignment: number | null;
            role: number | null;
        }>,
    ) =>
        router.get(
            path,
            {
                search: register.search,
                page: register.page,
                scope: register.scope,
                role: register.roleId ?? undefined,
                ...query,
            },
            { preserveScroll: true, preserveState: true, replace: true },
        );
    const scopeLabel = (row: Row) => row.scopeName ?? t(scopeLabels[row.scope]);
    return (
        <>
            <Head title={t('Role assignments')} />
            <div className="access-role-desk">
                <div className="access-assignment-grid">
                    <Panel
                        title={
                            <span className="access-role-title-label">
                                <UsersRound size={19} />
                                {t('Role assignments')} ({register.total})
                            </span>
                        }
                        actions={
                            canCreate && (
                                <Button
                                    size="sm"
                                    variant="primary"
                                    onClick={() => setCreating(true)}
                                >
                                    <Plus size={16} />
                                    {t('Assign role')}
                                </Button>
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
                                        assignment: null,
                                    });
                                }}
                            >
                                <Search size={16} />
                                <input
                                    type="search"
                                    aria-label={t('Search assignments')}
                                    value={search}
                                    placeholder={t('Search assignments')}
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                />
                                <Button size="sm" type="submit">
                                    {t('Search')}
                                </Button>
                            </form>
                            <Combobox
                                label={t('Scope')}
                                value={register.scope}
                                options={[
                                    { value: 'all', label: t('All scopes') },
                                    ...Object.entries(scopeLabels).map(
                                        ([value, label]) => ({
                                            value,
                                            label: t(label),
                                        }),
                                    ),
                                ]}
                                onChange={(scope) =>
                                    visit({ scope, page: 1, assignment: null })
                                }
                            />
                            {register.roleId !== null && (
                                <Button
                                    size="sm"
                                    onClick={() =>
                                        visit({
                                            role: null,
                                            page: 1,
                                            assignment: null,
                                        })
                                    }
                                >
                                    {t('Clear filter')}
                                </Button>
                            )}
                        </div>
                        <div className="access-role-items">
                            {register.rows.map((row) => (
                                <button
                                    className="access-role-item"
                                    type="button"
                                    key={row.id}
                                    aria-pressed={selected?.id === row.id}
                                    onClick={() =>
                                        visit({ assignment: row.id })
                                    }
                                >
                                    <span className="access-role-symbol">
                                        <UsersRound size={18} />
                                    </span>
                                    <span>
                                        <strong>{row.member}</strong>
                                        <small>
                                            {row.role} · {scopeLabel(row)}
                                        </small>
                                    </span>
                                    <span
                                        className="access-assignment-state"
                                        data-state={row.state}
                                    >
                                        {t(states[row.state])}
                                    </span>
                                </button>
                            ))}
                            {register.rows.length === 0 && (
                                <p className="access-role-note">
                                    {t('No matching assignments')}
                                </p>
                            )}
                        </div>
                        <div className="access-role-pager">
                            <Button
                                size="sm"
                                disabled={register.page <= 1}
                                onClick={() =>
                                    visit({
                                        page: register.page - 1,
                                        assignment: null,
                                    })
                                }
                                aria-label={t('Previous page')}
                            >
                                <ChevronLeft size={16} />
                            </Button>
                            <span>
                                {register.page} /{' '}
                                {Math.max(
                                    1,
                                    Math.ceil(
                                        register.total / register.perPage,
                                    ),
                                )}
                            </span>
                            <Button
                                size="sm"
                                disabled={
                                    register.page * register.perPage >=
                                    register.total
                                }
                                onClick={() =>
                                    visit({
                                        page: register.page + 1,
                                        assignment: null,
                                    })
                                }
                                aria-label={t('Next page')}
                            >
                                <ChevronRight size={16} />
                            </Button>
                        </div>
                    </Panel>
                    {selected && (
                        <Panel
                            title={selected.member}
                            className="access-assignment-inspector"
                            actions={
                                selected.canEnd && (
                                    <Button
                                        size="sm"
                                        onClick={() => setEnding(true)}
                                    >
                                        {t('End assignment')}
                                    </Button>
                                )
                            }
                        >
                            {canViewAudit && (
                                <TabList
                                    id="assignment-inspector"
                                    label={t('Assignment details')}
                                    attached
                                    items={[
                                        {
                                            id: 'details',
                                            label: t('Details'),
                                            icon: Info,
                                        },
                                        {
                                            id: 'history',
                                            label: t('History'),
                                            icon: History,
                                        },
                                    ]}
                                    value={detailTab}
                                    onChange={setDetailTab}
                                />
                            )}
                            {canViewAudit && detailTab === 'history' ? (
                                <AccessEventHistory
                                    key={selected.id + ':' + selected.state}
                                    path={path + '/' + selected.id + '/history'}
                                />
                            ) : (
                                <dl>
                                    <dt>{t('Role')}</dt>
                                    <dd>{selected.role}</dd>
                                    <dt>{t('Scope')}</dt>
                                    <dd>
                                        {t(scopeLabels[selected.scope])} ·{' '}
                                        {scopeLabel(selected)}
                                    </dd>
                                    <dt>{t('Status')}</dt>
                                    <dd>{t(states[selected.state])}</dd>
                                    <dt>{t('Starts')}</dt>
                                    <dd>{format.date(selected.starts)}</dd>
                                    <dt>{t('Ends')}</dt>
                                    <dd>
                                        {selected.ends
                                            ? format.date(selected.ends)
                                            : t('No expiry')}
                                    </dd>
                                </dl>
                            )}
                        </Panel>
                    )}
                </div>
            </div>
            {creating && (
                <AssignmentDialog
                    path={path}
                    close={() => setCreating(false)}
                />
            )}
            {ending && selected && (
                <NativeModalFrame
                    className="access-role-modal"
                    onRequestClose={() => setEnding(false)}
                    aria-labelledby="end-assignment-title"
                >
                    <header className="access-role-modal-head">
                        <h2
                            id="end-assignment-title"
                            className="ew-modal-title"
                        >
                            {t('End assignment')}
                        </h2>
                    </header>
                    <div className="access-role-modal-fields">
                        <p>{t('End this role assignment?')}</p>
                        <strong>
                            {selected.member} · {selected.role}
                        </strong>
                    </div>
                    <footer className="access-role-modal-foot">
                        <Button size="sm" onClick={() => setEnding(false)}>
                            {t('Cancel')}
                        </Button>
                        <Button
                            size="sm"
                            variant="primary"
                            onClick={() =>
                                router.delete(path + '/' + selected.id, {
                                    preserveScroll: true,
                                    onSuccess: () => setEnding(false),
                                })
                            }
                        >
                            {t('End assignment')}
                        </Button>
                    </footer>
                </NativeModalFrame>
            )}
        </>
    );
}
