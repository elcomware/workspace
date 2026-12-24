import { useFormat } from '@/lib/format';
import { Head, router, usePage, usePoll } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/design-system/Button';
import { useT } from '@/lib/i18n';
import { Panel } from '@/components/design-system/Panel';
import { PersonAvatar } from '@/components/design-system/PersonAvatar';
import {
    SupportThread,
    sentAt,
    type Conversation,
} from '@/components/design-system/SupportThread';
import { MemberPicker, StatusChip } from '@/components/design-system/Controls';
import { Segmented } from '@/components/design-system/charts';
type Ticket = Conversation & {
    reference?: string | null;
    summary?: string | null;
    summaryAt?: string | null;
    lastPublicAt?: string | null;
    lastPublicFromClient?: boolean | null;
    olderBefore?: string | null;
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
    projects: (Item & { client: string; accountId: string })[];
    organization: { slug: string };
    canManage: boolean;
    nativeInbox: boolean;
    ticketState: {
        selected?: string | null;
        page: number;
        perPage: number;
        total: number;
        statusCounts?: Record<string, number>;
        status?: string;
        assigned?: string;
        search?: string;
    };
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
    nativeInbox,
    ticketState,
}: Props) {
    const formatter = useFormat();
    const { t: translate } = useT();
    const statusLabel = (value: string) =>
        translate(value === 'Open' ? 'Open status' : value);
    const base = '/work/' + organization.slug;
    const url = usePage().url;
    const query = new URL(url, 'http://localhost').searchParams;
    const [q, search] = useState(
        nativeInbox
            ? (ticketState.search ?? '')
            : (projects.find((p) => p.id === query.get('project'))?.name ?? ''),
    );
    const update = (key: string, value: string) => {
        query.set(key, value);
        if (key !== 'open') query.delete('open');
        if (nativeInbox) {
            if (key !== 'open' && key !== 'page') query.delete('page');
            if (key === 'search') query.delete('project');
            router.get(
                base + '/support?' + query,
                {},
                {
                    preserveScroll: true,
                    preserveState: true,
                    replace: true,
                    only: ['tickets', 'ticketState', 'workspace'],
                },
            );
        } else {
            router.push({
                url: base + '/support?' + query,
                preserveScroll: true,
                preserveState: true,
            });
        }
    };
    const owner = nativeInbox
        ? (ticketState.assigned ?? 'Everyone')
        : query.get('assigned') || 'Everyone';
    const status = nativeInbox
        ? (ticketState.status ?? 'Open')
        : query.get('state') || 'Open';
    useEffect(() => {
        const normalized = q.trim().slice(0, 180);
        if (!nativeInbox || normalized === (ticketState.search ?? '')) return;
        const timer = window.setTimeout(
            () => update('search', normalized),
            350,
        );
        return () => window.clearTimeout(timer);
    }, [q, ticketState.search, nativeInbox, url]);
    usePoll(15000, { only: ['tickets', 'ticketState', 'workspace'] });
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
    const rows = nativeInbox
        ? tickets
        : filtered.filter((t) => matches(t, status));
    const t =
        rows.find(
            (t) =>
                t.id ===
                (nativeInbox ? ticketState.selected : query.get('open')),
        ) ?? rows[0];
    const endpoint = base + '/support/tickets/' + t?.id;
    useEffect(() => {
        if (canManage && t?.unread)
            router.post(
                endpoint + '/read',
                {},
                {
                    preserveScroll: true,
                    preserveState: true,
                    only: ['tickets', 'ticketState', 'workspace'],
                },
            );
    }, [endpoint, t?.unread, canManage, t?.replies.length]);
    const assign = (data: { assigned_to?: string; priority?: number }) =>
        router.post(endpoint + '/assign', data, { preserveScroll: true });
    const last = t?.replies.filter((m) => !m.internal).at(-1);
    const since = t?.lastPublicAt ?? last?.at ?? t?.at;
    const waitingOnClient = !(
        t?.lastPublicFromClient ??
        last?.fromClient ??
        true
    );
    const hours = Math.max(
        0,
        Math.floor((Date.now() - Date.parse(since)) / 3600000),
    );
    return (
        <>
            <Head title={translate('Support')} />
            <div className="st-inbox">
                <Panel
                    title={translate('Support')}
                    description={translate('Conversations with clients')}
                >
                    <Segmented
                        label={translate('Conversation status')}
                        items={states.map((s) => ({
                            id: s,
                            label: statusLabel(s),
                            count: nativeInbox
                                ? (ticketState.statusCounts?.[s] ?? 0)
                                : filtered.filter((r) => matches(r, s)).length,
                        }))}
                        value={status}
                        onChange={(s) => update('state', s)}
                    />
                    <Segmented
                        label={translate('Assignee')}
                        items={['Everyone', 'Mine', 'Unassigned'].map((id) => ({
                            id,
                            label: translate(id),
                        }))}
                        value={owner}
                        onChange={(s) => update('assigned', s)}
                    />
                    <div className="st-list">
                        <input
                            type="search"
                            maxLength={180}
                            placeholder={translate('Search conversations')}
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
                                            <i aria-label={translate('Unread')}>
                                                ●{' '}
                                            </i>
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
                                        {r.summary ||
                                            r.replies.at(-1)?.body ||
                                            r.body}
                                    </small>
                                    <span className="v-line">
                                        <StatusChip
                                            value={statusLabel(r.status)}
                                        />
                                        <small>
                                            {sentAt(
                                                formatter,
                                                r.summaryAt ||
                                                    r.replies.at(-1)?.at ||
                                                    r.at,
                                            )}
                                        </small>
                                    </span>
                                </span>
                            </button>
                        ))}
                        {!rows.length && (
                            <p>
                                {translate(
                                    'No conversations match these filters.',
                                )}
                            </p>
                        )}
                        {nativeInbox &&
                            ticketState.total > ticketState.perPage && (
                                <div className="v-line">
                                    <Button
                                        size="sm"
                                        disabled={ticketState.page <= 1}
                                        onClick={() =>
                                            update(
                                                'page',
                                                String(ticketState.page - 1),
                                            )
                                        }
                                    >
                                        {translate('Previous')}
                                    </Button>
                                    <span>
                                        {ticketState.page} /{' '}
                                        {Math.ceil(
                                            ticketState.total /
                                                ticketState.perPage,
                                        )}
                                    </span>
                                    <Button
                                        size="sm"
                                        disabled={
                                            ticketState.page *
                                                ticketState.perPage >=
                                            ticketState.total
                                        }
                                        onClick={() =>
                                            update(
                                                'page',
                                                String(ticketState.page + 1),
                                            )
                                        }
                                    >
                                        {translate('Next')}
                                    </Button>
                                </div>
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
                                ? translate('Resolved')
                                : translate(
                                      waitingOnClient
                                          ? 'Waiting on client'
                                          : 'Waiting for a reply',
                                  ) +
                                  ' · ' +
                                  (hours
                                      ? translate(':count hours', {
                                            count: hours,
                                        })
                                      : translate('Less than an hour'))
                        }
                        actions={
                            <StatusChip
                                label={translate('Status')}
                                value={t.status}
                                options={[
                                    'Open',
                                    'In progress',
                                    'Waiting on client',
                                    'Resolved',
                                ].map((value) => ({
                                    value,
                                    label: statusLabel(value),
                                }))}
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
                                label={translate('Assigned to')}
                                placeholder={translate('Unassigned')}
                                members={members}
                                value={t.owner}
                                disabled={!canManage}
                                onChange={(v) => assign({ assigned_to: v })}
                            />
                            <StatusChip
                                label={translate('Priority')}
                                value={priorities[t.priority - 1] || 'Normal'}
                                options={priorities.map((value) => ({
                                    value,
                                    label: translate(value),
                                }))}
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
                            key={t.id + (nativeInbox ? '-native' : '-legacy')}
                            staff
                            canReply={canManage}
                            client={project(t)?.client || translate('Client')}
                            ticket={t}
                            endpoint={endpoint + '/replies'}
                            historyEndpoint={
                                nativeInbox
                                    ? endpoint + '/reply-history'
                                    : undefined
                            }
                            olderBefore={t.olderBefore}
                            space={t.space}
                        />
                    </Panel>
                ) : (
                    <Panel title={translate('No conversation selected')}>
                        {translate(
                            'Choose another filter or clear the search to find a conversation.',
                        )}
                    </Panel>
                )}
            </div>
        </>
    );
}
