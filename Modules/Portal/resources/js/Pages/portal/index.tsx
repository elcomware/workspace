import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { Head, router, Link } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/v11/Button';
import { Panel } from '@/components/v11/Panel';
import { PersonAvatar } from '@/components/v11/PersonAvatar';
import { Combobox, StatusChip } from '@/components/v11/Controls';
import { DateField } from '@/components/v11/DateField';
import { Editor } from '@/components/v11/OperationsKit';
import { ProjectBrandingEditor } from '../../Components/ProjectBrandingEditor';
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
    contacts: (Item & { accountId: string; email: string | null })[];
    pendingInvitations: {
        id: number;
        projectId: string;
        contact: string;
        email: string;
        expiresAt: string;
    }[];
    grants: Grant[];
    canManage: boolean;
    decisions: Record<string, { title: string; url: string }[]>;
    open: Record<string, number>;
};
export default function Spaces({
    organization,
    projects,
    contacts,
    pendingInvitations,
    grants,
    canManage,
    decisions,
    open,
}: Props) {
    const formatter = useFormat();
    const { t } = useT();
    const base = '/work/' + organization.slug;
    const path = base + '/portal/grants';
    const [selected, choose] = useState('');
    const [contact, setContact] = useState('');
    const [preview, setPreview] = useState<Grant>();
    const [branding, setBranding] = useState<Item>();
    const [brandingStatus, setBrandingStatus] = useState('');
    const project = projects.find((p) => p.id === selected);
    const eligible = contacts.filter(
        (c) => c.accountId === project?.accountId && !!c.email?.trim(),
    );
    const selectedContact = eligible.find(
        (candidate) => candidate.id === contact,
    );
    const currentGrant = selectedContact?.email
        ? grants.find(
              (grant) =>
                  grant.active &&
                  grant.projectId === selected &&
                  grant.email.trim().toLowerCase() ===
                      selectedContact.email?.trim().toLowerCase(),
          )
        : undefined;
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
            {brandingStatus && <p role="status">{brandingStatus}</p>}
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
                                        {canManage && (
                                            <div className="cs-brand-actions">
                                                <Button
                                                    onClick={() => {
                                                        setBrandingStatus('');
                                                        setBranding(p);
                                                    }}
                                                >
                                                    {t('Project branding')}
                                                </Button>
                                                {p.clientAccess && (
                                                    <Button
                                                        variant="primary"
                                                        onClick={() =>
                                                            invite(p.id)
                                                        }
                                                    >
                                                        {t('Invite contact')}
                                                    </Button>
                                                )}
                                            </div>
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
                                    {canManage &&
                                        pendingInvitations
                                            .filter(
                                                (pending) =>
                                                    pending.projectId === p.id,
                                            )
                                            .map((pending) => (
                                                <div
                                                    className="cs-row cs-contact"
                                                    key={pending.id}
                                                >
                                                    <div className="cs-identity">
                                                        <div>
                                                            <strong>
                                                                {
                                                                    pending.contact
                                                                }
                                                            </strong>
                                                            <span>
                                                                {pending.email}
                                                            </span>
                                                        </div>
                                                    </div>
                                                    <div>
                                                        <strong>
                                                            {t(
                                                                'Pending invitation',
                                                            )}
                                                        </strong>
                                                        <span>
                                                            {t(
                                                                'Link expires :date',
                                                                {
                                                                    date: formatter.dateTime(
                                                                        pending.expiresAt,
                                                                    ),
                                                                },
                                                            )}
                                                        </span>
                                                    </div>
                                                    <Button
                                                        size="sm"
                                                        variant="secondary"
                                                        onClick={() =>
                                                            router.post(
                                                                base +
                                                                    '/portal/invitations/' +
                                                                    pending.id +
                                                                    '/revoke',
                                                                {},
                                                                {
                                                                    preserveScroll: true,
                                                                },
                                                            )
                                                        }
                                                    >
                                                        {t('Cancel invitation')}
                                                    </Button>
                                                </div>
                                            ))}
                                    {people.map((g) => (
                                        <div
                                            key={g.id}
                                            className="cs-row cs-contact"
                                            id={'portal-grant-' + g.id}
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
                    title={t('Invite to :project', { project: project.name })}
                    button={t('Send invitation')}
                    close={() => invite('')}
                    save={(f) =>
                        currentGrant
                            ? Promise.reject(
                                  new Error(
                                      t(
                                          'This contact already has project access. Manage the existing grant in Client spaces.',
                                      ),
                                  ),
                              )
                            : !selectedContact
                              ? Promise.reject(
                                    new Error(
                                        t(
                                            'Choose a contact with an email address on this shared project.',
                                        ),
                                    ),
                                )
                              : new Promise((resolve, reject) =>
                                    router.post(
                                        base + '/portal/invitations',
                                        {
                                            project_id: selected,
                                            contact_id: contact,
                                            can_approve: f.has('approve'),
                                            expires_at: field(f, 'expires_at'),
                                        },
                                        {
                                            preserveScroll: true,
                                            onSuccess: () => resolve(true),
                                            onError: (e) =>
                                                reject(
                                                    new Error(
                                                        Object.values(e).join(
                                                            ' ',
                                                        ),
                                                    ),
                                                ),
                                            onCancel: () => resolve(false),
                                        },
                                    ),
                                )
                    }
                >
                    <p>
                        {t(
                            'The invitation goes to the contact’s saved email address.',
                        )}
                    </p>
                    <label>
                        {t('Contact')}
                        <Combobox
                            label={t('Contact')}
                            options={eligible.map((c) => ({
                                value: c.id,
                                label: c.name + ' · ' + c.email,
                            }))}
                            value={contact}
                            onChange={setContact}
                            required
                        />
                    </label>
                    {currentGrant && (
                        <p role="status">
                            <Link
                                href={
                                    base +
                                    '/portal#portal-grant-' +
                                    currentGrant.id
                                }
                                onClick={() => invite('')}
                            >
                                {t('Manage existing access')}
                            </Link>
                        </p>
                    )}
                    {!eligible.length && (
                        <p>
                            {t(
                                'Add a client contact with an email address in Sales first.',
                            )}
                        </p>
                    )}
                    <label>
                        <input type="checkbox" name="approve" />{' '}
                        {t('Allow this contact to approve work')}
                    </label>
                    <label>
                        {t('Access ends (optional)')}
                        <DateField name="expires_at" />
                    </label>
                </Editor>
            )}
            {branding && (
                <ProjectBrandingEditor
                    key={branding.id}
                    endpoint={base + '/portal/branding/' + branding.id}
                    project={branding.name}
                    close={() => setBranding(undefined)}
                    saved={() =>
                        setBrandingStatus(t('Project branding saved.'))
                    }
                />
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
