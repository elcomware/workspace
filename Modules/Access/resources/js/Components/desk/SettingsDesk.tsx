import './settings.css';
import { DataTable } from '@/components/design-system/DataTable';
import { Link, router } from '@inertiajs/react';
import { useT } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import {
    Building2,
    CalendarRange,
    Plus,
    Trash2,
    ArrowUp,
    ArrowDown,
    Globe2,
    Save,
    ShieldCheck,
    Undo2,
} from 'lucide-react';
import { useState, type FormEvent } from 'react';

import type { AccessPageProps, PublicContact } from '../types';
import { ProtectedConfigurationReviews } from './ProtectedConfigurationReviews';

const same = (a: PublicContact, b: PublicContact) =>
    a.organisation === b.organisation &&
    a.address === b.address &&
    a.email === b.email &&
    a.phone === b.phone &&
    JSON.stringify(a.socials) === JSON.stringify(b.socials);

export type SettingsTab = 'organisation' | 'access' | 'permissions';

export function settingsTab(url: string): SettingsTab {
    const tab = new URL(url, 'http://localhost').searchParams.get('tab');
    return tab === 'access' || tab === 'permissions' ? tab : 'organisation';
}

type Props = Pick<
    AccessPageProps,
    | 'organization'
    | 'approvals'
    | 'contact'
    | 'members'
    | 'invitations'
    | 'invitableRoleIds'
    | 'roles'
    | 'permissions'
    | 'memberRoles'
    | 'capabilities'
    | 'myMembershipId'
>;

export function SettingsDesk({
    active,
    ...props
}: Props & { active: SettingsTab }) {
    const { t } = useT();
    const base = `/work/${props.organization.slug}/access`;

    return (
        <div className="ws-set org-settings">
            <div className="ws-box ws-prefs">
                <div hidden={active !== 'organisation'}>
                    {props.capabilities.manageOrganisation && (
                        <Link
                            href={`${base}/calendars`}
                            className="v-button v-secondary v-size-sm"
                        >
                            <CalendarRange size={16} aria-hidden="true" />{' '}
                            {t('Calendars')}
                        </Link>
                    )}
                    <ContactSettings
                        base={base}
                        contact={props.contact}
                        can={props.capabilities.manageOrganisation}
                    />
                </div>
                {active === 'access' && (
                    <>
                        <ProtectedConfigurationReviews
                            work={`/work/${props.organization.slug}`}
                            approvals={props.approvals}
                        />
                        <TeamAccess base={base} {...props} />
                    </>
                )}
                {active === 'permissions' && (
                    <Permissions base={base} {...props} />
                )}
            </div>
        </div>
    );
}

function ContactSettings({
    base,
    contact,
    can,
}: {
    base: string;
    contact: Props['contact'];
    can: boolean;
}) {
    const { t } = useT();
    const saved = contact.draft;
    const published = contact.published;
    const [edits, setEdits] = useState<PublicContact>();
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState('');
    const current = edits ?? saved;
    const dirty = !same(current, saved);
    const pending = !same(saved, published);
    const blocked = saving || !can;
    const socials = current.socials;
    const update = (change: Partial<PublicContact>) =>
        setEdits({ ...current, ...change });
    function move(index: number, delta: number) {
        const next = [...socials];
        next.splice(index + delta, 0, ...next.splice(index, 1));
        update({ socials: next });
    }
    function save(publish: boolean) {
        if (blocked) {
            return;
        }

        setSaving(true);
        const { organisation, address, email, phone } = current;
        router.put(
            `${base}/contact`,
            {
                contact: { organisation, address, email, phone },
                socials,
                publish,
            },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    setEdits(undefined);
                    setError('');
                },
                onError: (errors) =>
                    setError(Object.values(errors)[0] ?? t('Not saved.')),
                onFinish: () => setSaving(false),
            },
        );
    }

    return (
        <section
            className="ew-contact-settings"
            aria-labelledby="ew-contact-title"
        >
            <div className="org-heading">
                <div>
                    <h2 id="ew-contact-title">
                        <Building2 size={19} /> {t('Organisation settings')}
                    </h2>
                    <p>
                        {t(
                            'Choose what appears on the public website. Empty fields stay hidden.',
                        )}
                    </p>
                </div>
                <strong>
                    {dirty
                        ? t('Unsaved changes')
                        : pending
                          ? t('Draft saved')
                          : t('Up to date')}
                </strong>
            </div>
            <fieldset disabled={blocked} className="org-panels">
                <div className="org-card">
                    <h3>{t('Public contact details')}</h3>
                    <label>
                        {t('Company name')}
                        <input
                            value={current.organisation}
                            maxLength={90}
                            onChange={(e) =>
                                update({ organisation: e.target.value })
                            }
                        />
                    </label>
                    <label>
                        {t('Public email')}
                        <input
                            type="email"
                            value={current.email}
                            placeholder="hello@example.org"
                            onChange={(e) => update({ email: e.target.value })}
                        />
                    </label>
                    <label>
                        {t('Public phone')}
                        <input
                            type="tel"
                            value={current.phone}
                            placeholder="+228 …"
                            onChange={(e) => update({ phone: e.target.value })}
                        />
                    </label>
                    <label>
                        {t('Office or postal address')}
                        <textarea
                            rows={3}
                            maxLength={350}
                            value={current.address}
                            onChange={(e) =>
                                update({ address: e.target.value })
                            }
                        />
                    </label>
                </div>
                <div className="org-card">
                    <div className="org-heading">
                        <h3>{t('Social profiles')}</h3>
                        <button
                            disabled={socials.length >= 30}
                            onClick={() =>
                                update({
                                    socials: [
                                        ...socials,
                                        { label: '', url: '' },
                                    ],
                                })
                            }
                        >
                            <Plus size={16} />
                            {t('Add link')}
                        </button>
                    </div>
                    <p>
                        {t(
                            'Add any network with a public HTTPS link. The order here matches the footer.',
                        )}
                    </p>
                    {!socials.length && (
                        <div className="org-empty">
                            {t('No social links to display.')}
                        </div>
                    )}
                    {socials.map((row, i) => (
                        <div className="org-social" key={i}>
                            <div className="org-heading">
                                <strong>
                                    {t('Profile :number', { number: i + 1 })}
                                </strong>
                                <div className="org-tools">
                                    <button
                                        aria-label={t(
                                            'Move profile :number up',
                                            {
                                                number: i + 1,
                                            },
                                        )}
                                        disabled={!i}
                                        onClick={() => move(i, -1)}
                                    >
                                        <ArrowUp size={15} />
                                    </button>
                                    <button
                                        aria-label={t(
                                            'Move profile :number down',
                                            {
                                                number: i + 1,
                                            },
                                        )}
                                        disabled={i === socials.length - 1}
                                        onClick={() => move(i, 1)}
                                    >
                                        <ArrowDown size={15} />
                                    </button>
                                    <button
                                        aria-label={t(
                                            'Remove profile :number',
                                            {
                                                number: i + 1,
                                            },
                                        )}
                                        onClick={() =>
                                            update({
                                                socials: socials.filter(
                                                    (_, n) => n !== i,
                                                ),
                                            })
                                        }
                                    >
                                        <Trash2 size={15} />
                                    </button>
                                </div>
                            </div>
                            <div className="org-pair">
                                {(['label', 'url'] as const).map((field) => (
                                    <label key={field}>
                                        {field === 'label'
                                            ? t('Network name')
                                            : t('Profile URL')}
                                        <input
                                            type={
                                                field === 'url' ? 'url' : 'text'
                                            }
                                            placeholder={
                                                field === 'url'
                                                    ? 'https://…'
                                                    : t('Network')
                                            }
                                            value={row[field]}
                                            maxLength={
                                                field === 'url' ? 350 : 60
                                            }
                                            onChange={(e) =>
                                                update({
                                                    socials: socials.map(
                                                        (item, n) =>
                                                            n === i
                                                                ? {
                                                                      ...item,
                                                                      [field]:
                                                                          e
                                                                              .target
                                                                              .value,
                                                                  }
                                                                : item,
                                                    ),
                                                })
                                            }
                                        />
                                    </label>
                                ))}
                            </div>
                        </div>
                    ))}
                </div>
            </fieldset>
            {error && <p role="alert">{error}</p>}
            {!can && (
                <p>{t('Only organisation managers can edit these details.')}</p>
            )}
            {pending && (
                <p>{t('Saved changes are waiting for publication.')}</p>
            )}
            <div className="ew-contact-actions">
                {dirty && (
                    <button
                        onClick={() => setEdits(undefined)}
                        disabled={saving}
                    >
                        <Undo2 size={15} />
                        {t('Discard edits')}
                    </button>
                )}
                <button
                    disabled={blocked || !dirty}
                    onClick={() => save(false)}
                >
                    <Save size={16} />
                    {t('Save contact draft')}
                </button>
                <button
                    className="ws-action"
                    disabled={blocked || (!dirty && !pending)}
                    onClick={() => save(true)}
                >
                    <Globe2 size={16} />
                    {t('Publish contact details')}
                </button>
            </div>
        </section>
    );
}

function TeamAccess({
    base,
    organization,
    members,
    invitations,
    invitableRoleIds,
    roles,
    memberRoles,
    capabilities,
    myMembershipId,
}: Props & { base: string }) {
    const { t } = useT();
    const formatter = useFormat();
    const [busy, setBusy] = useState(false);
    const pending = invitations.filter((i) => !i.accepted_at && !i.expired);
    const inviteRoles = roles.filter((role) =>
        invitableRoleIds.includes(role.id),
    );
    const [error, setError] = useState('');
    const roleOf = (id: number) => memberRoles[id];

    function change(memberId: number, roleId: number) {
        router.put(
            `${base}/members/${memberId}/role`,
            { role_id: roleId },
            {
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => setError(''),
                onError: (errors) =>
                    setError(Object.values(errors)[0] ?? t('Not saved.')),
            },
        );
    }

    function add(e: FormEvent<HTMLFormElement>) {
        e.preventDefault();
        const form = e.currentTarget;
        const data = new FormData(form);
        const email = data.get('email');
        const role = data.get('role');

        if (typeof email !== 'string' || typeof role !== 'string') {
            return;
        }

        router.post(
            `${base}/invitations`,
            { email: email.trim(), role_id: +role, send: true },
            {
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    form.reset();
                    setError('');
                },
                onError: (errors) =>
                    setError(Object.values(errors)[0] ?? t('Not saved.')),
            },
        );
    }

    return (
        <section>
            <div className="org-heading">
                <div>
                    <h2>{t('Team access')}</h2>
                    <p>
                        {t(
                            'Manage organisation roles. Changes take effect immediately.',
                        )}
                    </p>
                </div>
                <strong>
                    {t(':count active', {
                        count: formatter.number(
                            members.filter((m) => m.status === 'active').length,
                        ),
                    })}
                </strong>
            </div>
            {error && <p role="alert">{error}</p>}
            {capabilities.manageInvitations && inviteRoles.length > 0 && (
                <form className="org-invite" onSubmit={add}>
                    <input
                        disabled={busy}
                        aria-label={t('Member email')}
                        name="email"
                        type="email"
                        required
                        maxLength={254}
                        placeholder={t('Member email')}
                    />
                    <select aria-label={t('Role')} name="role" required>
                        {inviteRoles.map((r) => (
                            <option key={r.id} value={r.id}>
                                {r.title}
                            </option>
                        ))}
                    </select>
                    <button disabled={busy} className="ws-action">
                        {t('Send staff invitation')}
                    </button>
                </form>
            )}
            {pending.length > 0 && (
                <details className="org-pending">
                    <summary>
                        {t('Pending invitations')} ·{' '}
                        {formatter.number(pending.length)}
                    </summary>
                    {pending.map((i) => (
                        <p key={i.id}>
                            {i.email} · {i.role_title} ·{' '}
                            {t('Expires :date', {
                                date: formatter.date(i.expires_at),
                            })}
                        </p>
                    ))}
                </details>
            )}
            <DataTable
                id={'team-access-' + organization.slug}
                title={t('Members')}
                rows={members.map((m) => ({
                    ...m,
                    id: String(m.id),
                    role: roleOf(m.id)?.role_title ?? t('No role'),
                }))}
                columns={[
                    {
                        key: 'name',
                        label: t('Team member'),
                        value: (m) => m.name,
                        render: (m) => (
                            <strong>
                                {m.name}
                                {Number(m.id) === myMembershipId
                                    ? ' (' + t('you') + ')'
                                    : ''}
                            </strong>
                        ),
                    },
                    { key: 'email', label: t('Email'), value: (m) => m.email },
                    {
                        key: 'status',
                        label: t('Status'),
                        value: (m) => t(m.status),
                        filter: true,
                    },
                    {
                        key: 'role',
                        label: t('Organisation role'),
                        value: (m) => m.role,
                        filter: true,
                        render: (m) =>
                            Number(m.id) === myMembershipId ||
                            !capabilities.replaceRoles ||
                            m.status !== 'active' ||
                            (roleOf(Number(m.id)) &&
                                !roles.find(
                                    (r) =>
                                        r.id === roleOf(Number(m.id))?.role_id,
                                )?.assignable) ? (
                                m.role
                            ) : (
                                <select
                                    aria-label={t('Role for :name', {
                                        name: m.name,
                                    })}
                                    disabled={busy}
                                    value={roleOf(Number(m.id))?.role_id ?? ''}
                                    onChange={(e) =>
                                        change(
                                            Number(m.id),
                                            Number(e.target.value),
                                        )
                                    }
                                >
                                    {!roleOf(Number(m.id)) && (
                                        <option value="" disabled>
                                            {t('No role')}
                                        </option>
                                    )}
                                    {roles
                                        .filter((r) => r.assignable)
                                        .map((r) => (
                                            <option key={r.id} value={r.id}>
                                                {r.title}
                                            </option>
                                        ))}
                                </select>
                            ),
                    },
                ]}
            />
        </section>
    );
}

function Permissions({
    roles,
    permissions,
    base,
    capabilities,
    memberRoles,
    myMembershipId,
}: Props & { base: string }) {
    const { t, tc } = useT();
    const [search, setSearch] = useState('');
    const [selected, select] = useState(roles[0]?.id);
    const role = roles.find((r) => r.id === selected);
    const [draft, edit] = useState<number[]>();
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [heldOnly, limit] = useState(false);
    const ids = draft ?? role?.permission_ids ?? [];
    const dirty = Boolean(
        role &&
        (ids.length !== role.permission_ids.length ||
            ids.some((id) => !role.permission_ids.includes(id))),
    );
    const own = memberRoles[myMembershipId]?.role_id === selected;
    const can = capabilities.manageRoles && !own && Boolean(role?.editable);
    const visible = permissions.filter(
        (p) =>
            (!heldOnly || ids.includes(p.id)) &&
            (p.code + ' ' + p.description)
                .toLowerCase()
                .includes(search.toLowerCase().trim()),
    );
    const options = {
        preserveScroll: true,
        onStart: () => setBusy(true),
        onFinish: () => setBusy(false),
        onError: (errors: Record<string, string>) =>
            setError(Object.values(errors)[0]),
        onSuccess: () => {
            setError('');
            edit(undefined);
        },
    };
    return (
        <section>
            <div className="org-heading">
                <div>
                    <h2>{t('Permissions')}</h2>
                    <p>
                        {' '}
                        {t(
                            'Select a role to review its permissions across the workspace.',
                        )}
                    </p>
                </div>
                <strong>{tc(':count role|:count roles', roles.length)}</strong>
            </div>
            {capabilities.manageRoles && (
                <details className="org-pending">
                    <summary> {t('Create a role')}</summary>
                    <form
                        className="org-invite"
                        onSubmit={(e) => {
                            e.preventDefault();
                            const form = e.currentTarget;
                            const data = new FormData(form);
                            const title = data.get('title');
                            const code = data.get('code');
                            if (
                                typeof title !== 'string' ||
                                typeof code !== 'string'
                            )
                                return;
                            router.post(
                                base + '/roles',
                                {
                                    title,
                                    code,
                                },
                                {
                                    ...options,
                                    onSuccess: (page) => {
                                        form.reset();
                                        setError('');
                                        const created = (
                                            page.props.roles as Props['roles']
                                        ).find(
                                            (r) => r.code === data.get('code'),
                                        );
                                        if (created) select(created.id);
                                        edit(undefined);
                                        limit(false);
                                        setSearch('');
                                    },
                                },
                            );
                        }}
                    >
                        <input
                            aria-label={t('Role title')}
                            name="title"
                            required
                            placeholder={t('Role title')}
                            maxLength={120}
                        />
                        <input
                            aria-label={t('Role code')}
                            name="code"
                            required
                            pattern="[a-z0-9_]+"
                            placeholder="role_code"
                            maxLength={60}
                        />
                        <button disabled={dirty || busy} className="ws-action">
                            {' '}
                            {t('Create role')}
                        </button>
                    </form>
                </details>
            )}
            {error && <p role="alert">{error}</p>}
            <div className="org-roles">
                <div className="org-card">
                    {roles.map((r) => (
                        <button
                            key={r.id}
                            aria-pressed={selected === r.id}
                            disabled={busy || (dirty && selected !== r.id)}
                            onClick={() => {
                                select(r.id);
                                edit(undefined);
                                setError('');
                            }}
                        >
                            <ShieldCheck size={15} />
                            {r.title}
                            <small>{r.permission_ids.length}</small>
                        </button>
                    ))}
                </div>
                {role && (
                    <div className="org-card">
                        <div className="org-heading">
                            <h3>{role.title}</h3>
                            <strong>
                                {tc(
                                    ':count of :total granted|:count of :total granted',
                                    ids.length,
                                    {
                                        total: permissions.length,
                                    },
                                )}
                            </strong>
                        </div>
                        {own && (
                            <p>
                                {' '}
                                {t(
                                    'Ask another administrator to change your own role.',
                                )}
                            </p>
                        )}
                        <div className="org-tools">
                            <input
                                type="search"
                                aria-label={t('Find permission')}
                                placeholder={t('Find a permission')}
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                            />
                            <button
                                aria-pressed={heldOnly}
                                onClick={() => limit(!heldOnly)}
                            >
                                {' '}
                                {t('Granted only')}
                            </button>
                        </div>
                        {dirty && (
                            <div className="org-heading">
                                <button
                                    disabled={busy}
                                    onClick={() => edit(undefined)}
                                >
                                    {' '}
                                    {t('Discard changes')}
                                </button>
                                <button
                                    className="ws-action"
                                    disabled={!can || busy}
                                    onClick={() =>
                                        router.put(
                                            base +
                                                '/roles/' +
                                                role.id +
                                                '/permissions',
                                            {
                                                permission_ids: ids,
                                                expected_revision:
                                                    role.permission_revision,
                                            },
                                            options,
                                        )
                                    }
                                >
                                    {' '}
                                    {t('Save permissions')}
                                </button>
                            </div>
                        )}
                        {!visible.length && (
                            <p> {t('No matching permissions.')}</p>
                        )}
                        <div className="org-perms">
                            {visible.map((p) => (
                                <label key={p.id}>
                                    <input
                                        type="checkbox"
                                        checked={ids.includes(p.id)}
                                        disabled={
                                            busy || !can || !p.can_delegate
                                        }
                                        onChange={(e) =>
                                            edit(
                                                e.target.checked
                                                    ? [...ids, p.id]
                                                    : ids.filter(
                                                          (id) => id !== p.id,
                                                      ),
                                            )
                                        }
                                    />
                                    <span>
                                        <b>{p.code}</b>
                                        <small>{p.description}</small>
                                    </span>
                                </label>
                            ))}
                        </div>
                    </div>
                )}
            </div>
        </section>
    );
}
