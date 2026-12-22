import { useFormat } from '@/lib/format';
import { Head, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Panel } from '@/components/v11/Panel';
import { PersonAvatar } from '@/components/v11/PersonAvatar';
import {
    ConversationPoll,
    SupportThread,
    sentAt,
    type Conversation,
} from '@/components/v11/SupportThread';
import { MemberPicker, StatusChip } from '@/components/v11/Controls';
import { Segmented } from '@/components/v11/charts';
type Ticket = Conversation & {
    reference?: string | null;
    owner: string;
    projectId: string;
    space: string;
    unread: boolean;
    priority: number;
};
type Item = { id: string; name: string };
type Props = {
    me: string;
    tickets: Ticket[];
    members: Item[];
    projects: (Item & { client: string })[];
    organization: { slug: string };
    canManage: boolean;
};
const states = ['Open', 'Waiting on client', 'Resolved'];
const priorities = ['Urgent', 'High', 'Normal', 'Low', 'Lowest'];
export default function Support({
    tickets,
    me,
    projects,
    members,
    organization,
    canManage,
}: Props) {
    const formatter = useFormat();
    const base = '/work/' + organization.slug;
    const query = new URL(usePage().url, 'http://localhost').searchParams;
    const [q, search] = useState(
        projects.find((p) => p.id === query.get('project'))?.name ?? '',
    );
    const update = (key: string, value: string) => {
        query.set(key, value);
        if (key !== 'open') query.delete('open');
        router.push({
            url: base + '/support?' + query,
            preserveScroll: true,
            preserveState: true,
        });
    };
    const owner = query.get('assigned') || 'Everyone';
    const status = query.get('state') || 'Open';
    const project = (t: Ticket) => projects.find((p) => p.id === t.projectId);
    const filtered = tickets.filter(
        (t) =>
            [
                t.reference,
                t.title,
                t.body,
                project(t)?.client,
                project(t)?.name,
                ...t.replies.map((m) => m.body),
            ]
                .join(' ')
                .toLowerCase()
                .includes(q.toLowerCase()) &&
            (owner === 'Everyone' || t.owner === (owner === 'Mine' ? me : '')),
    );
    const matches = (t: Ticket, s: string) =>
        s === 'Open'
            ? ['Open', 'In progress'].includes(t.status)
            : t.status === s;
    const rows = filtered.filter((t) => matches(t, status));
    const t = rows.find((t) => t.id === query.get('open')) ?? rows[0];
    const endpoint = base + '/support/tickets/' + t?.id;
    useEffect(() => {
        if (canManage && t?.unread)
            router.post(
                endpoint + '/read',
                {},
                {
                    preserveScroll: true,
                    preserveState: true,
                    only: ['tickets', 'workspace'],
                },
            );
    }, [endpoint, t?.unread, canManage, t?.replies.length]);
    const assign = (data: { assigned_to?: string; priority?: number }) =>
        router.post(endpoint + '/assign', data, { preserveScroll: true });
    const last = t?.replies.filter((m) => !m.internal).at(-1);
    const since = last?.at ?? t?.at;
    const hours = Math.max(
        0,
        Math.floor((Date.now() - Date.parse(since)) / 3600000),
    );
    return (
        <>
            <Head title="Support" />
            <ConversationPoll />
            <div className="st-inbox">
                <Panel title="Support" description="Conversations with clients">
                    <Segmented
                        label="Conversation status"
                        items={states.map((s) => ({
                            id: s,
                            label: s,
                            count: filtered.filter((r) => matches(r, s)).length,
                        }))}
                        value={status}
                        onChange={(s) => update('state', s)}
                    />
                    <Segmented
                        label="Assignee"
                        items={['Everyone', 'Mine', 'Unassigned'].map((id) => ({
                            id,
                            label: id,
                        }))}
                        value={owner}
                        onChange={(s) => update('assigned', s)}
                    />
                    <div className="st-list">
                        <input
                            type="search"
                            placeholder="Search conversations"
                            value={q}
                            onChange={(e) => search(e.target.value)}
                        />
                        {rows.map((r) => (
                            <button
                                className="st-row"
                                key={r.id}
                                aria-current={r.id === t?.id}
                                onClick={() => update('open', r.id)}
                            >
                                <PersonAvatar name={project(r)?.client} />
                                <span>
                                    <b>
                                        {r.unread && (
                                            <i aria-label="Unread">● </i>
                                        )}
                                        {r.reference && (
                                            <small>{r.reference} · </small>
                                        )}
                                        {r.title}
                                    </b>
                                    <small>
                                        {project(r)?.client} ·{' '}
                                        {project(r)?.name}
                                    </small>
                                    <small>
                                        {r.replies.at(-1)?.body || r.body}
                                    </small>
                                    <span className="v-line">
                                        <StatusChip value={r.status} />
                                        <small>
                                            {sentAt(
                                                formatter,
                                                r.replies.at(-1)?.at || r.at,
                                            )}
                                        </small>
                                    </span>
                                </span>
                            </button>
                        ))}
                        {!rows.length && (
                            <p>No conversations match these filters.</p>
                        )}
                    </div>
                </Panel>
                {t ? (
                    <Panel
                        title={
                            <span>
                                {t.reference && <small>{t.reference} · </small>}
                                {t.title}
                            </span>
                        }
                        description={
                            t.status === 'Resolved'
                                ? 'Resolved'
                                : (last && !last.fromClient
                                      ? 'Waiting on client'
                                      : 'Waiting for a reply') +
                                  ' · ' +
                                  (hours
                                      ? hours + ' hours'
                                      : 'Less than an hour')
                        }
                        actions={
                            <StatusChip
                                label="Status"
                                value={t.status}
                                options={[
                                    'Open',
                                    'In progress',
                                    'Waiting on client',
                                    'Resolved',
                                ]}
                                onChange={
                                    canManage
                                        ? (s) =>
                                              router.post(
                                                  endpoint + '/status',
                                                  {
                                                      status:
                                                          s ===
                                                          'Waiting on client'
                                                              ? 'waiting'
                                                              : s
                                                                    .toLowerCase()
                                                                    .replace(
                                                                        ' ',
                                                                        '_',
                                                                    ),
                                                  },
                                                  { preserveScroll: true },
                                              )
                                        : undefined
                                }
                            />
                        }
                    >
                        <div className="v-line">
                            <a href={base + '/delivery?project=' + t.projectId}>
                                {project(t)?.name}
                            </a>
                            <MemberPicker
                                label="Assigned to"
                                members={members}
                                value={t.owner}
                                disabled={!canManage}
                                onChange={(v) => assign({ assigned_to: v })}
                            />
                            <StatusChip
                                label="Priority"
                                value={priorities[t.priority - 1] || 'Normal'}
                                options={priorities}
                                onChange={
                                    canManage
                                        ? (v) =>
                                              assign({
                                                  priority:
                                                      priorities.indexOf(v) + 1,
                                              })
                                        : undefined
                                }
                            />
                        </div>
                        <SupportThread
                            key={t.id}
                            staff
                            canReply={canManage}
                            client={project(t)?.client || 'Client'}
                            ticket={t}
                            endpoint={endpoint + '/replies'}
                            space={t.space}
                        />
                    </Panel>
                ) : (
                    <Panel title="No conversation selected">
                        Choose another filter or clear the search to find a
                        conversation.
                    </Panel>
                )}
            </div>
        </>
    );
}
