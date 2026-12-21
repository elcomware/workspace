import { useFormat } from '@/lib/format';
import { Head, router, Link } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/v11/Button';
import { Panel } from '@/components/v11/Panel';
import { PersonAvatar } from '@/components/v11/PersonAvatar';
import { Combobox, StatusChip } from '@/components/v11/Controls';
import { DateField } from '@/components/v11/DateField';
import { Editor } from '@/components/v11/OperationsKit';
import './spaces.css';
function field(data: FormData, key: string) {
    const v = data.get(key);
    return typeof v === 'string' ? v : '';
}
type Grant = {
    id: string;
    projectId: string;
    contact: string;
    email: string;
    avatar?: string;
    canApprove: boolean;
    active: boolean;
    revoked: string;
    expires: string;
    lastVisit?: string;
};
type Item = { id: string; name: string };
type Props = {
    organization: { slug: string };
    projects: (Item & {
        accountId: string;
        client: string;
        clientAccess: boolean;
    })[];
    contacts: (Item & { accountId: string; email: string })[];
    users: (Item & { email: string })[];
    grants: Grant[];
    canManage: boolean;
    decisions: Record<string, { title: string; url: string }[]>;
    open: Record<string, number>;
};
export default function Spaces({
    organization,
    projects,
    contacts,
    users,
    grants,
    canManage,
    decisions,
    open,
}: Props) {
    const formatter = useFormat();
    const base = '/work/' + organization.slug;
    const path = base + '/portal/grants';
    const [selected, choose] = useState('');
    const [contact, setContact] = useState('');
    const [preview, setPreview] = useState<Grant>();
    const project = projects.find((p) => p.id === selected);
    const eligible = contacts.filter((c) => c.accountId === project?.accountId);
    const matched = users.find(
        (u) =>
            u.email.toLowerCase() ===
            eligible.find((c) => c.id === contact)?.email?.toLowerCase(),
    );
    const clients = new Map(projects.map((p) => [p.accountId, p.client]));
    function invite(id: string) {
        choose(id);
        setContact('');
    }
    return (
        <main className="cs-spaces op">
            <Head title="Client spaces" />
            <header>
                <h1>Client spaces</h1>
                <span>
                    Manage who can read updates and approve work for each
                    project.
                </span>
            </header>
            {!clients.size && (
                <Panel
                    title="No client projects yet"
                    description="Connect a project to a client before inviting their contacts."
                />
            )}
            {Array.from(clients, ([id, name]) => (
                <Panel key={id} title={name || 'No client linked'}>
                    {projects
                        .filter((p) => p.accountId === id)
                        .map((p) => {
                            const people = grants.filter(
                                (g) => g.projectId === p.id,
                            );
                            const waiting = decisions[p.id] ?? [];
                            const count = open[p.id] ?? 0;
                            return (
                                <section className="cs-project" key={p.id}>
                                    <div className="cs-row">
                                        <div>
                                            <h3>
                                                <Link
                                                    href={
                                                        base +
                                                        '/delivery?project=' +
                                                        p.id +
                                                        '&tab=client'
                                                    }
                                                >
                                                    {p.name}
                                                </Link>
                                            </h3>
                                            <span>
                                                {waiting.length} awaiting the
                                                client ·{' '}
                                                <Link
                                                    href={
                                                        base +
                                                        '/support?project=' +
                                                        p.id
                                                    }
                                                >
                                                    {count} open conversation
                                                    {count === 1 ? '' : 's'}
                                                </Link>
                                            </span>
                                        </div>
                                        {canManage && p.clientAccess && (
                                            <Button
                                                variant="primary"
                                                onClick={() => invite(p.id)}
                                            >
                                                Invite contact
                                            </Button>
                                        )}
                                    </div>
                                    {waiting.length > 0 && (
                                        <ul>
                                            {waiting.map((d) => (
                                                <li key={d.url + d.title}>
                                                    <Link
                                                        href={
                                                            base +
                                                            '/delivery?project=' +
                                                            p.id +
                                                            '&tab=' +
                                                            (d.url.startsWith(
                                                                '?view=files',
                                                            )
                                                                ? 'files&files=reviews'
                                                                : d.url.startsWith(
                                                                        '#change-',
                                                                    )
                                                                  ? 'registers&kind=Change&record=' +
                                                                    d.url.slice(
                                                                        8,
                                                                    )
                                                                  : 'client')
                                                        }
                                                    >
                                                        {d.title}
                                                    </Link>
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                    {!p.clientAccess ? (
                                        <p>
                                            Sharing is off. Enable client access
                                            in the project settings.
                                        </p>
                                    ) : (
                                        !people.some((g) => g.active) && (
                                            <p>
                                                No one has access. Invite a
                                                contact to share project
                                                updates.
                                            </p>
                                        )
                                    )}
                                    {people.map((g) => (
                                        <div
                                            key={g.id}
                                            className="cs-row cs-contact"
                                        >
                                            <div className="cs-identity">
                                                <PersonAvatar
                                                    person={{
                                                        name: g.contact,
                                                        avatar: g.avatar,
                                                        id: g.email,
                                                    }}
                                                    size={32}
                                                />
                                                <div>
                                                    <strong>{g.contact}</strong>
                                                    <span>{g.email}</span>
                                                </div>
                                            </div>
                                            <div>
                                                <StatusChip
                                                    value={
                                                        g.revoked
                                                            ? 'Revoked'
                                                            : !g.active
                                                              ? 'Expired'
                                                              : g.canApprove
                                                                ? 'Approver'
                                                                : 'Reader'
                                                    }
                                                />
                                                <span>
                                                    {g.lastVisit
                                                        ? 'Last visit ' +
                                                          formatter.date(
                                                              g.lastVisit,
                                                          )
                                                        : 'No visits yet'}{' '}
                                                    ·{' '}
                                                    {g.revoked
                                                        ? 'Access ended ' +
                                                          formatter.date(
                                                              g.revoked,
                                                          )
                                                        : g.expires
                                                          ? (g.active
                                                                ? 'Expires '
                                                                : 'Expired ') +
                                                            formatter.date(
                                                                g.expires,
                                                            )
                                                          : 'No expiry'}
                                                </span>
                                            </div>
                                            {canManage && g.active && (
                                                <div className="cs-actions">
                                                    {p.clientAccess && (
                                                        <>
                                                            <Button
                                                                size="sm"
                                                                onClick={() =>
                                                                    setPreview(
                                                                        g,
                                                                    )
                                                                }
                                                            >
                                                                Preview as this
                                                                client
                                                            </Button>
                                                            <Button
                                                                size="sm"
                                                                variant="ghost"
                                                                onClick={() =>
                                                                    router.post(
                                                                        path +
                                                                            '/' +
                                                                            g.id,
                                                                        {
                                                                            action: 'resend',
                                                                        },
                                                                        {
                                                                            preserveScroll: true,
                                                                        },
                                                                    )
                                                                }
                                                            >
                                                                Resend invite
                                                            </Button>
                                                        </>
                                                    )}
                                                    <Button
                                                        size="sm"
                                                        variant="ghost"
                                                        onClick={() => {
                                                            if (
                                                                confirm(
                                                                    'Change ' +
                                                                        g.contact +
                                                                        ' to ' +
                                                                        (g.canApprove
                                                                            ? 'reader'
                                                                            : 'approver') +
                                                                        '?',
                                                                )
                                                            )
                                                                router.post(
                                                                    path +
                                                                        '/' +
                                                                        g.id,
                                                                    {
                                                                        action: 'role',
                                                                        can_approve:
                                                                            !g.canApprove,
                                                                    },
                                                                    {
                                                                        preserveScroll: true,
                                                                    },
                                                                );
                                                        }}
                                                    >
                                                        Change role
                                                    </Button>
                                                    <Button
                                                        size="sm"
                                                        variant="danger"
                                                        onClick={() => {
                                                            if (
                                                                confirm(
                                                                    'End access for ' +
                                                                        g.contact +
                                                                        '?',
                                                                )
                                                            )
                                                                router.post(
                                                                    path +
                                                                        '/' +
                                                                        g.id +
                                                                        '/revoke',
                                                                    {},
                                                                    {
                                                                        preserveScroll: true,
                                                                    },
                                                                );
                                                        }}
                                                    >
                                                        Revoke
                                                    </Button>
                                                </div>
                                            )}
                                            {!g.active && (
                                                <span>
                                                    Invite again to restore
                                                    access.
                                                </span>
                                            )}
                                        </div>
                                    ))}
                                </section>
                            );
                        })}
                </Panel>
            ))}
            {project && (
                <Editor
                    title={'Invite to ' + project.name}
                    button="Send invitation"
                    close={() => invite('')}
                    save={(f) =>
                        new Promise((resolve, reject) =>
                            router.post(
                                path,
                                {
                                    project_id: selected,
                                    contact_id: contact,
                                    user_id: field(f, 'user_id'),
                                    can_approve: f.has('approve'),
                                    expires_at: field(f, 'expires_at'),
                                    invite: true,
                                },
                                {
                                    preserveScroll: true,
                                    onSuccess: () => resolve(true),
                                    onError: (e) =>
                                        reject(
                                            new Error(
                                                Object.values(e).join(' '),
                                            ),
                                        ),
                                    onCancel: () => resolve(false),
                                },
                            ),
                        )
                    }
                >
                    <p>
                        Choose a contact at {project.client}, then confirm the
                        account that will receive the invitation.
                    </p>
                    <label>
                        Contact
                        <Combobox
                            label="Contact"
                            options={eligible.map((c) => ({
                                value: c.id,
                                label: c.name,
                            }))}
                            value={contact}
                            onChange={setContact}
                            required
                        />
                    </label>
                    {!eligible.length && (
                        <p>Add a contact to this client in Sales first.</p>
                    )}
                    <label>
                        Sign-in account
                        <Combobox
                            key={contact}
                            label="Sign-in account"
                            name="user_id"
                            defaultValue={matched?.id ?? ''}
                            options={users.map((u) => ({
                                value: u.id,
                                label: u.name + ' · ' + u.email,
                            }))}
                            required
                        />
                    </label>
                    <label>
                        <input type="checkbox" name="approve" /> Allow this
                        person to approve work as well as read updates
                    </label>
                    <label>
                        Access ends (optional)
                        <DateField name="expires_at" />
                    </label>
                </Editor>
            )}
            {preview && (
                <dialog
                    className="cs-preview"
                    ref={(el) => {
                        if (el && !el.open) el.showModal();
                    }}
                    onCancel={() => setPreview(undefined)}
                >
                    <div className="cs-row">
                        <strong>Preview for {preview.contact}</strong>
                        <Button onClick={() => setPreview(undefined)}>
                            Close
                        </Button>
                    </div>
                    <iframe
                        className="v-preview"
                        title="Client preview"
                        src={
                            base +
                            '/portal/preview/' +
                            preview.projectId +
                            '?grant=' +
                            preview.id
                        }
                    />
                </dialog>
            )}
        </main>
    );
}
