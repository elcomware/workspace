import { Head, router } from '@inertiajs/react';
import {
    Check,
    ChevronLeft,
    ChevronRight,
    CircleHelp,
    KeyRound,
    Layers3,
    Minus,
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
import { useT } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import '@Modules/Access/resources/css/role-directory.css';

type Cell = {
    code: string;
    description: string;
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
    matrix: Resource[];
    legacy: Legacy[];
    memberAssignments: Array<{
        id: number;
        name: string;
        unit: string | null;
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
const operations = [
    ['view', 'View'],
    ['create', 'Create'],
    ['update', 'Update'],
    ['delete', 'Delete'],
    ['approve', 'Approve'],
    ['export', 'Export'],
    ['revoke', 'Revoke'],
    ['manage', 'Manage'],
    ['*', '*'],
] as const;
const stateLabels = {
    granted: 'Granted',
    inherited: 'Inherited',
    not_granted: 'Not granted',
} as const;
const resourceLabels: Record<string, string> = {
    'access.roles': 'Roles',
    'access.role_assignments': 'Role assignments',
    'access.individual_grants': 'Individual grants',
};
const domainLabels: Record<string, string> = {
    access: 'Access',
    finance: 'Finance',
    sales: 'Sales',
    people: 'People',
    delivery: 'Delivery',
    publishing: 'Publishing',
    learning: 'Learning',
    strategy: 'Strategy',
};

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

export default function Roles({
    organization,
    register,
    canViewAssignments,
    canManageLegacyRoles,
}: {
    organization: { slug: string; name: string };
    register: Register;
    canViewAssignments: boolean;
    canManageLegacyRoles: boolean;
}) {
    const { t } = useT(),
        format = useFormat();
    const path = '/work/' + organization.slug + '/access/roles';
    const [roleSearch, setRoleSearch] = useState(register.search);
    const [resourceSearch, setResourceSearch] = useState('');
    const [domain, setDomain] = useState('all');
    const [selectedCode, setSelectedCode] = useState('');
    const [tab, setTab] = useState<'permissions' | 'members'>('permissions');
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
    const selected =
        cells.find((cell) => cell.code === selectedCode) ??
        cells.find((cell) => cell.state === 'granted') ??
        cells[0];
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
        setSelectedCode('');
        setTab('permissions');
        router.get(
            path,
            { search, page, role: roleId },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };
    const select = (cell: Cell) => {
        setSelectedCode(cell.code);
        setTab('permissions');
    };
    const label = (resource: string) => t(resourceLabels[resource] ?? resource);
    return (
        <>
            <Head title={t('Roles & permissions')} />
            <div className="access-role-desk">
                <Panel
                    className="access-role-title"
                    title={
                        <span className="access-role-title-label">
                            <ShieldCheck size={24} />
                            {t('Roles & permissions')}
                        </span>
                    }
                    description={t(
                        'Review exact permissions granted to each role.',
                    )}
                    actions={
                        canManageLegacyRoles ? (
                            <Button
                                size="sm"
                                onClick={() =>
                                    router.get(
                                        '/work/' +
                                            organization.slug +
                                            '/access?tab=permissions',
                                    )
                                }
                            >
                                {t('Manage roles')}
                            </Button>
                        ) : undefined
                    }
                />
                <div className="access-role-grid">
                    <Panel
                        className="access-role-list"
                        title={t('Roles') + ' (' + register.total + ')'}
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
                                placeholder={t('Search roles')}
                                value={roleSearch}
                                onChange={(event) =>
                                    setRoleSearch(event.target.value)
                                }
                            />
                            <Button size="sm" type="submit" variant="ghost">
                                {t('Search')}
                            </Button>
                        </form>
                        <div className="access-role-mobile-picker">
                            <Combobox
                                label={t('Choose a role')}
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
                                    aria-pressed={role?.id === row.id}
                                    onClick={() =>
                                        visit(
                                            register.search,
                                            register.page,
                                            row.id,
                                        )
                                    }
                                >
                                    <span className="access-role-symbol">
                                        <ShieldCheck size={20} />
                                    </span>
                                    <span>
                                        <strong>{row.title}</strong>
                                        <small>
                                            {row.memberCount === null
                                                ? row.code
                                                : row.memberCount +
                                                  ' ' +
                                                  t('Members')}
                                        </small>
                                    </span>
                                    <ChevronRight size={16} />
                                </button>
                            ))}
                            {!register.rows.length && (
                                <p className="access-role-empty">
                                    {t('No roles found')}
                                </p>
                            )}
                        </div>
                        <div className="access-role-pager">
                            <Button
                                size="sm"
                                variant="ghost"
                                disabled={register.page <= 1}
                                onClick={() =>
                                    visit(register.search, register.page - 1)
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
                                disabled={register.page >= pageCount}
                                onClick={() =>
                                    visit(register.search, register.page + 1)
                                }
                                aria-label={t('Next page')}
                            >
                                <ChevronRight size={17} />
                            </Button>
                        </div>
                    </Panel>
                    <Panel
                        className="access-role-matrix"
                        title={role?.title ?? t('Permissions')}
                        description={role?.code}
                    >
                        {role ? (
                            <>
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
                                </div>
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
                                    <HelpTip label={t('Read-only role review')}>
                                        {t(
                                            'Only registered operations are shown. Legacy grants are listed separately.',
                                        )}
                                    </HelpTip>
                                </div>
                                {resources.length > 0 && (
                                    <div className="access-role-matrix-scroll">
                                        <table className="access-role-matrix-table">
                                            <thead>
                                                <tr>
                                                    <th>{t('Resource')}</th>
                                                    {operations.map(
                                                        ([key, name]) => (
                                                            <th key={key}>
                                                                {t(name)}
                                                            </th>
                                                        ),
                                                    )}
                                                </tr>
                                            </thead>
                                            {groups.map((group) => (
                                                <tbody key={group}>
                                                    <tr className="access-role-domain">
                                                        <th
                                                            colSpan={
                                                                operations.length +
                                                                1
                                                            }
                                                        >
                                                            <Layers3
                                                                size={16}
                                                            />
                                                            {t(
                                                                domainLabels[
                                                                    group
                                                                ] ?? group,
                                                            )}
                                                        </th>
                                                    </tr>
                                                    {resources
                                                        .filter(
                                                            (row) =>
                                                                row.domain ===
                                                                group,
                                                        )
                                                        .map((row) => (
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
                                                                        <strong>
                                                                            {label(
                                                                                row.resource,
                                                                            )}
                                                                        </strong>
                                                                        <code>
                                                                            {
                                                                                row.resource
                                                                            }
                                                                        </code>
                                                                    </button>
                                                                </th>
                                                                {operations.map(
                                                                    ([key]) => {
                                                                        const cell =
                                                                            row
                                                                                .operations[
                                                                                key
                                                                            ];
                                                                        return (
                                                                            <td
                                                                                key={
                                                                                    key
                                                                                }
                                                                            >
                                                                                {cell ? (
                                                                                    <button
                                                                                        type="button"
                                                                                        className={
                                                                                            'access-role-cell' +
                                                                                            (selected?.code ===
                                                                                            cell.code
                                                                                                ? ' is-selected'
                                                                                                : '')
                                                                                        }
                                                                                        aria-label={
                                                                                            cell.code +
                                                                                            ': ' +
                                                                                            t(
                                                                                                stateLabels[
                                                                                                    cell
                                                                                                        .state
                                                                                                ],
                                                                                            )
                                                                                        }
                                                                                        title={
                                                                                            cell.code +
                                                                                            ': ' +
                                                                                            t(
                                                                                                stateLabels[
                                                                                                    cell
                                                                                                        .state
                                                                                                ],
                                                                                            )
                                                                                        }
                                                                                        onClick={() =>
                                                                                            select(
                                                                                                cell,
                                                                                            )
                                                                                        }
                                                                                    >
                                                                                        <StateIcon
                                                                                            cell={
                                                                                                cell
                                                                                            }
                                                                                        />
                                                                                    </button>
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
                                                                )}
                                                            </tr>
                                                        ))}
                                                </tbody>
                                            ))}
                                        </table>
                                    </div>
                                )}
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
                            ]}
                            value={tab}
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
                                <Panel title={t('What this controls')}>
                                    <p>{t(selected.description)}</p>
                                </Panel>
                                <Panel title={t('Grant source')}>
                                    <p>
                                        {t(
                                            selected.state === 'inherited'
                                                ? 'This operation is included by a registered permission on the same resource.'
                                                : selected.state === 'granted'
                                                  ? 'This permission is granted directly to the selected role.'
                                                  : 'This role does not grant this operation.',
                                        )}
                                    </p>
                                </Panel>
                                {canViewAssignments && (
                                    <Panel title={t('Who gets this')}>
                                        <Button
                                            variant="ghost"
                                            onClick={() => setTab('members')}
                                        >
                                            <UsersRound size={16} />
                                            {t('Assigned members')} ·{' '}
                                            {role.memberCount ?? 0}
                                        </Button>
                                    </Panel>
                                )}
                                <p className="access-role-note">
                                    <CircleHelp size={16} />
                                    {t(
                                        'Actual access also depends on scope and active assignments.',
                                    )}
                                </p>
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
                                                            {member.unit ??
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
        </>
    );
}
