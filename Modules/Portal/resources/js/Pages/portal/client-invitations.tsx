import { Head, router } from '@inertiajs/react';
import {
    CalendarClock,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    Mail,
    Search,
    ShieldOff,
    Clock3,
} from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/design-system/Button';
import { Combobox } from '@/components/design-system/Controls';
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

export default function ClientInvitations({
    organization,
    register,
}: {
    organization: { slug: string; name: string };
    register: Register;
}) {
    const { t } = useT(),
        format = useFormat();
    const [search, setSearch] = useState(register.search);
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
                        </Panel>
                    )}
                </div>
            </div>
        </>
    );
}
