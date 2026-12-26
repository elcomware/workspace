import { TabList } from '@/components/design-system/TabList';
import { useFormat, type Formatter } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { Head, router, usePage } from '@inertiajs/react';
import {
    CheckCheck,
    ContactRound,
    Inbox,
    ListFilter,
    Mail,
    MessagesSquare,
    PencilLine,
    Phone,
    Search,
    Send,
    UsersRound,
    X,
} from 'lucide-react';
import { Fragment, useEffect, useRef, useState, type FormEvent } from 'react';
import {
    DataTable,
    type DataColumn,
    type DataQuery,
    type DataServerState,
} from '@/components/design-system/DataTable';
import { actionIcons } from '@/components/design-system/actionIcons';
import { HelpTip } from '@/components/design-system/HelpTip';

type Message = {
    id: number;
    direction: 'client' | 'team';
    body: string;
    sent_at: string;
    read: boolean;
};

type Conversation = {
    id: number;
    title: string;
    contact_name: string;
    channel: string;
    contact: string;
    topic: string | null;
    stage: string | null;
    summary: string | null;
    next_action: string | null;
    owner: string | null;
    created_at: string;
    messages: Message[];
};

type ThreadRow = {
    id: number;
    title: string;
    contact_name: string;
    contact: string;
    channel: string;
    topic: string;
    stage: string;
    owner: string;
    messages: number;
    unread: number;
    read_state: string;
    snippet: string;
    updated: string;
};

type MailQueueRow = {
    id: number;
    document_title: string;
    revision: number;
    recipient: string;
    status: string;
    provider_ref: string;
    send_after: string;
    sent_at: string | null;
};

type TablePayload<T> = {
    rows: T[];
    serverState: DataServerState;
};

type Props = {
    organization: { id: number; name: string; slug: string };
    conversations: Conversation[];
    canManage: boolean;
    canViewConversations: boolean;
    canViewMail: boolean;
    stats: { queued: number; sent: number };
    view?: 'inbox' | 'threads' | 'queue';
    threadTable?: TablePayload<ThreadRow>;
    mailQueueTable?: TablePayload<MailQueueRow>;
};

const shortDate = (formatter: Formatter, iso: string, dateOnly = false) => {
    return !Number.isFinite(Date.parse(iso))
        ? ''
        : dateOnly
          ? formatter.date(iso)
          : formatter.dateTime(iso);
};
const initials = (text: string) =>
    text
        .trim()
        .split(/\s+/)
        .slice(0, 2)
        .map((word) => word[0])
        .join('')
        .toUpperCase();

function threads(conversations: Conversation[]) {
    return conversations
        .map((c) => {
            const messages = [...c.messages].sort((a, b) =>
                a.sent_at.localeCompare(b.sent_at),
            );
            const unread = messages.filter(
                (m) => m.direction === 'client' && !m.read,
            ).length;
            const latest = messages.at(-1);
            return {
                c,
                messages,
                unread,
                latest,
                stamp: latest?.sent_at ?? c.created_at,
            };
        })
        .sort((a, b) => b.stamp.localeCompare(a.stamp));
}

function openParam(): number | null {
    if (typeof window === 'undefined') return null;
    const raw = new URLSearchParams(window.location.search).get('open');
    return raw ? Number(raw) || null : null;
}

export default function CommunicationsIndex({
    organization,
    conversations,
    canManage,
    canViewConversations,
    canViewMail,
    stats,
    view: initialView = 'inbox',
    threadTable,
    mailQueueTable,
}: Props) {
    const formatter = useFormat();
    const { workspace } = usePage().props;
    const canViewCRM =
        workspace.navigation?.canViewSalesPipeline ||
        workspace.navigation?.canViewSalesContacts;
    const { t, tc } = useT();
    const channelLabel = (value: string): string => {
        switch (value) {
            case 'email':
                return t('Email');
            case 'phone':
                return t('Phone');
            case 'whatsapp':
                return t('WhatsApp');
            default:
                return value;
        }
    };
    const readLabel = (value: string): string =>
        value === 'Read' ? t('Read') : value === 'Unread' ? t('Unread') : value;
    const mailStatusLabel = (value: string): string => {
        switch (value) {
            case 'queued':
                return t('Queued');
            case 'sent':
                return t('Sent');
            case 'failed':
                return t('Failed');
            case 'cancelled':
                return t('Cancelled');
            default:
                return value;
        }
    };
    const base = `/work/${organization.slug}/communications`;
    const [selectedTab, setTab] = useState<'inbox' | 'threads' | 'queue'>(
        initialView,
    );
    const tab = (selectedTab === 'queue' ? canViewMail : canViewConversations)
        ? selectedTab
        : canViewConversations
          ? 'inbox'
          : 'queue';
    const [id, setId] = useState<number | null>(openParam);
    const [query, setQuery] = useState('');
    const [unreadOnly, setUnreadOnly] = useState(false);
    const [choosing, setChoosing] = useState(false);
    const [preview, setPreview] = useState(false);
    const [busy, setBusy] = useState(false);
    const [drafts, setDrafts] = useState<Record<string, string>>({});
    const threadBody = useRef<HTMLDivElement>(null);

    const switchTab = (next: 'inbox' | 'threads' | 'queue') => {
        if (!(next === 'queue' ? canViewMail : canViewConversations)) return;
        setTab(next);
        router.get(base, next === 'inbox' ? {} : { view: next }, {
            preserveScroll: true,
            preserveState: true,
            replace: true,
        });
    };

    const queryTable = (nextView: 'threads' | 'queue', q: DataQuery) => {
        router.get(
            base,
            {
                view: nextView,
                page: q.page,
                per_page: q.perPage,
                ...(q.search ? { search: q.search } : {}),
                ...(q.sort ? { sort: q.sort.key, dir: q.sort.dir } : {}),
                ...(Object.keys(q.filters).length
                    ? { filters: q.filters }
                    : {}),
            },
            { preserveScroll: true, preserveState: true, replace: true },
        );
    };

    const threadColumns: DataColumn<ThreadRow>[] = [
        {
            key: 'title',
            label: t('Conversation'),
            value: (r) => r.title,
            render: (r) => (
                <button
                    type="button"
                    className="dt-link"
                    onClick={() => {
                        setId(r.id);
                        setTab('inbox');
                        window.history.replaceState(
                            window.history.state,
                            '',
                            `${base}?open=${r.id}`,
                        );
                    }}
                >
                    <strong>{r.title}</strong>
                </button>
            ),
        },
        {
            key: 'contact',
            label: t('Contact'),
            value: (r) => r.contact_name,
        },
        {
            key: 'channel',
            label: t('Channel'),
            filter: true,
            value: (r) => r.channel,
            facetLabel: channelLabel,
            render: (r) => channelLabel(r.channel),
        },
        {
            key: 'read_state',
            label: t('State'),
            filter: true,
            sortable: false,
            value: (r) => r.read_state,
            facetLabel: readLabel,
            render: (r) => (
                <span className={r.unread > 0 ? 'comm-count' : 'dt-muted'}>
                    {r.unread > 0
                        ? tc(':formatted unread|:formatted unread', r.unread, {
                              formatted: formatter.number(r.unread),
                          })
                        : t('Read')}
                </span>
            ),
        },
        {
            key: 'messages',
            label: t('Messages'),
            align: 'right',
            value: (r) => r.messages,
        },
        {
            key: 'owner',
            label: t('Owner'),
            sortable: false,
            hidden: true,
            value: (r) => r.owner,
        },
        {
            key: 'updated',
            label: t('Updated'),
            value: (r) => r.updated,
            render: (r) => shortDate(formatter, r.updated),
        },
    ];

    const mailColumns: DataColumn<MailQueueRow>[] = [
        {
            key: 'recipient',
            label: t('Recipient'),
            value: (r) => r.recipient,
        },
        {
            key: 'document_title',
            label: t('Document'),
            sortable: false,
            value: (r) => `${r.document_title} rev ${r.revision}`,
            render: (r) => (
                <>
                    {r.document_title} ·{' '}
                    {t('Revision :number', {
                        number: formatter.number(r.revision),
                    })}
                </>
            ),
        },
        {
            key: 'status',
            label: t('Status'),
            filter: true,
            value: (r) => r.status,
            facetLabel: mailStatusLabel,
            render: (r) => mailStatusLabel(r.status),
        },
        {
            key: 'provider_ref',
            label: t('Reference'),
            sortable: false,
            value: (r) => r.provider_ref,
        },
        {
            key: 'send_after',
            label: t('Scheduled'),
            value: (r) => r.send_after,
            render: (r) => shortDate(formatter, r.send_after),
        },
        {
            key: 'sent_at',
            label: t('Sent'),
            value: (r) => r.sent_at ?? '',
            render: (r) => (r.sent_at ? shortDate(formatter, r.sent_at) : '—'),
        },
    ];

    const list = threads(conversations);
    const total = list.reduce((n, t) => n + t.unread, 0);
    const needle = query.trim().toLocaleLowerCase();
    const results = list.filter(
        ({ c, messages, unread }) =>
            (!unreadOnly || unread > 0) &&
            [
                c.contact_name,
                c.title,
                c.contact,
                c.summary ?? '',
                ...messages.map((m) => m.body),
            ].some((t) => t.toLocaleLowerCase().includes(needle)),
    );
    const active = id ? list.find((t) => t.c.id === id) : results[0];
    const lead = active?.c;
    const key = (lead?.id ?? '') + (preview ? ':client' : ':team');
    const body = drafts[key] ?? '';
    const side = preview ? 'client' : 'team';

    const go = (next: number | null) => {
        setId(next);
        const target = new URL(window.location.href);
        if (next) target.searchParams.set('open', String(next));
        else target.searchParams.delete('open');
        window.history.replaceState(window.history.state, '', target);
    };
    const select = (next: number | null) => {
        setPreview(false);
        setChoosing(false);
        go(next);
    };

    useEffect(() => {
        if (threadBody.current)
            threadBody.current.scrollTop = threadBody.current.scrollHeight;
    }, [lead?.id, active?.latest?.id]);

    const markRead = () => {
        if (!lead || busy) return;
        router.post(
            `${base}/conversations/${lead.id}/read`,
            {},
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
            },
        );
    };

    const send = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (!lead || !body.trim() || busy) return;
        const wasPreview = preview;
        router.post(
            `${base}/conversations/${lead.id}/messages`,
            { body: body.trim(), direction: side },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                onSuccess: () => {
                    setDrafts((d) => ({ ...d, [key]: '' }));
                    if (!id) go(lead.id);
                    if (wasPreview) setPreview(false);
                },
            },
        );
    };

    return (
        <>
            <Head title={t('Inbox')} />
            <div className="comm-root comm-review ew-tab-frame">
                <TabList
                    id="inbox-views"
                    label={t('Inbox views')}
                    items={(
                        [
                            {
                                id: 'inbox',
                                label: t('Inbox view'),
                                icon: Inbox,
                                panelId: 'inbox-views-panel',
                            },
                            {
                                id: 'threads',
                                label: t('All threads'),
                                icon: ListFilter,
                                panelId: 'inbox-views-panel',
                            },
                            {
                                id: 'queue',
                                label: t('Mail queue'),
                                icon: Mail,
                                panelId: 'inbox-views-panel',
                            },
                        ] as const
                    ).filter((item) =>
                        item.id === 'queue'
                            ? canViewMail
                            : canViewConversations,
                    )}
                    value={tab}
                    onChange={switchTab}
                    currentPage
                    attached
                />
                <div
                    id="inbox-views-panel"
                    role="tabpanel"
                    aria-labelledby={'inbox-views-tab-' + tab}
                    className="ew-tab-panel comm-view-panel"
                >
                    <div className="comm-toolbar">
                        {tab === 'queue' ? (
                            <p className="comm-summary" aria-live="polite">
                                <span>
                                    <Mail size={17} />
                                    <strong>
                                        {formatter.number(stats.queued)}
                                    </strong>{' '}
                                    {t('Queued')}
                                </span>
                                <span>
                                    <CheckCheck size={17} />
                                    <strong>
                                        {formatter.number(stats.sent)}
                                    </strong>{' '}
                                    {t('Sent')}
                                </span>
                            </p>
                        ) : (
                            <p className="comm-summary" aria-live="polite">
                                <span>
                                    <Mail size={17} />
                                    <strong>
                                        {formatter.number(total)}
                                    </strong>{' '}
                                    {tc('unread|unread', total)}
                                </span>
                                <span>
                                    <MessagesSquare size={17} />
                                    <strong>
                                        {formatter.number(list.length)}
                                    </strong>{' '}
                                    {tc(
                                        'conversation|conversations',
                                        list.length,
                                    )}
                                </span>
                            </p>
                        )}
                        {tab === 'inbox' &&
                            (list.length
                                ? canManage && (
                                      <button
                                          className="comm-button comm-primary"
                                          disabled={busy}
                                          onClick={() => {
                                              setChoosing(true);
                                              setQuery('');
                                              setUnreadOnly(false);
                                              setPreview(false);
                                          }}
                                      >
                                          <PencilLine size={16} />
                                          {t('New message')}
                                      </button>
                                  )
                                : canViewCRM && (
                                      <button
                                          className="comm-button comm-primary"
                                          onClick={() =>
                                              router.visit(
                                                  `/work/${organization.slug}/sales`,
                                              )
                                          }
                                      >
                                          <PencilLine size={16} />
                                          {t('Go to CRM')}
                                      </button>
                                  ))}
                    </div>
                    {tab === 'threads' && threadTable && (
                        <DataTable<ThreadRow>
                            id="communications-threads"
                            allowExport={canManage}
                            title={t('All conversations')}
                            rows={threadTable.rows}
                            columns={threadColumns}
                            serverState={threadTable.serverState}
                            onQueryChange={(q) => queryTable('threads', q)}
                            empty={t('No conversations match these filters.')}
                            actions={(row) => [
                                {
                                    label: t('Open thread'),
                                    icon: actionIcons.open,
                                    run: () => {
                                        setId(row.id);
                                        setTab('inbox');
                                        window.history.replaceState(
                                            window.history.state,
                                            '',
                                            `${base}?open=${row.id}`,
                                        );
                                    },
                                },
                                ...(canManage && row.unread > 0
                                    ? [
                                          {
                                              label: t('Mark read'),
                                              icon: actionIcons.approve,
                                              run: () =>
                                                  router.post(
                                                      `${base}/conversations/${row.id}/read`,
                                                      {},
                                                      {
                                                          preserveScroll: true,
                                                          preserveState: true,
                                                      },
                                                  ),
                                          },
                                      ]
                                    : []),
                            ]}
                            bulk={
                                canManage
                                    ? [
                                          {
                                              label: t('Mark read'),
                                              icon: actionIcons.approve,
                                              run: (selected) =>
                                                  router.post(
                                                      `${base}/conversations/bulk-read`,
                                                      {
                                                          ids: selected.map(
                                                              (r) => r.id,
                                                          ),
                                                      },
                                                      {
                                                          preserveScroll: true,
                                                          preserveState: true,
                                                      },
                                                  ),
                                          },
                                      ]
                                    : undefined
                            }
                        />
                    )}
                    {tab === 'queue' && mailQueueTable && (
                        <DataTable<MailQueueRow>
                            id="communications-mail-queue"
                            allowExport={canManage}
                            title={t('Outbound mail queue')}
                            rows={mailQueueTable.rows}
                            columns={mailColumns}
                            serverState={mailQueueTable.serverState}
                            onQueryChange={(q) => queryTable('queue', q)}
                            empty={t('No queued messages match these filters.')}
                            actions={(row) =>
                                canManage && row.status === 'queued'
                                    ? [
                                          {
                                              label: t('Mark sent'),
                                              icon: actionIcons.approve,
                                              run: () =>
                                                  router.post(
                                                      `${base}/mail/${row.id}/sent`,
                                                      {},
                                                      {
                                                          preserveScroll: true,
                                                          preserveState: true,
                                                      },
                                                  ),
                                          },
                                      ]
                                    : []
                            }
                        />
                    )}
                    {tab === 'inbox' && (
                        <div
                            className={
                                'comm-shell comm-inbox ' +
                                (id && !choosing
                                    ? 'comm-conversation'
                                    : 'comm-browse')
                            }
                        >
                            <section
                                className="comm-list"
                                aria-label={t('Enquiries')}
                            >
                                <div className="comm-tools">
                                    <div className="comm-row">
                                        <h2>
                                            {choosing
                                                ? t('Choose a contact')
                                                : t('Conversations')}
                                        </h2>
                                        {choosing ? (
                                            <button
                                                className="comm-button"
                                                onClick={() =>
                                                    setChoosing(false)
                                                }
                                                aria-label={t(
                                                    'Close contact picker',
                                                )}
                                            >
                                                <X size={17} />
                                            </button>
                                        ) : (
                                            <button
                                                className="comm-filter"
                                                aria-pressed={unreadOnly}
                                                onClick={() =>
                                                    setUnreadOnly(!unreadOnly)
                                                }
                                            >
                                                {t('Unread')}
                                            </button>
                                        )}
                                    </div>
                                    <label className="comm-search">
                                        <Search size={17} />
                                        <input
                                            type="search"
                                            value={query}
                                            onChange={(e) =>
                                                setQuery(e.target.value)
                                            }
                                            placeholder={t(
                                                'Search conversations',
                                            )}
                                            aria-label={t(
                                                'Search conversations',
                                            )}
                                        />
                                    </label>
                                </div>
                                <div className="comm-threads">
                                    {results.map((thread) => (
                                        <button
                                            className="comm-choice"
                                            type="button"
                                            disabled={busy}
                                            key={thread.c.id}
                                            onClick={() => select(thread.c.id)}
                                            aria-current={
                                                !choosing &&
                                                lead?.id === thread.c.id
                                                    ? 'true'
                                                    : undefined
                                            }
                                        >
                                            <span
                                                className="comm-avatar"
                                                aria-hidden="true"
                                            >
                                                {initials(thread.c.title)}
                                            </span>
                                            <span className="comm-title">
                                                <span className="comm-row">
                                                    <strong>
                                                        {thread.c.title}
                                                    </strong>
                                                    <time
                                                        dateTime={thread.stamp}
                                                    >
                                                        {shortDate(
                                                            formatter,
                                                            thread.stamp,
                                                            true,
                                                        )}
                                                    </time>
                                                </span>
                                                {!choosing && (
                                                    <span className="comm-row comm-thread-meta">
                                                        <small>
                                                            {
                                                                thread.c
                                                                    .contact_name
                                                            }
                                                        </small>
                                                        <small className="comm-channel">
                                                            {thread.c
                                                                .channel ===
                                                            'phone' ? (
                                                                <Phone
                                                                    size={12}
                                                                    aria-hidden="true"
                                                                />
                                                            ) : thread.c
                                                                  .channel ===
                                                              'whatsapp' ? (
                                                                <MessagesSquare
                                                                    size={12}
                                                                    aria-hidden="true"
                                                                />
                                                            ) : (
                                                                <Mail
                                                                    size={12}
                                                                    aria-hidden="true"
                                                                />
                                                            )}
                                                            {channelLabel(
                                                                thread.c
                                                                    .channel,
                                                            )}
                                                        </small>
                                                    </span>
                                                )}
                                                <span className="comm-row">
                                                    <small>
                                                        {choosing
                                                            ? thread.c
                                                                  .contact_name
                                                            : (thread.latest
                                                                  ?.direction ===
                                                              'team'
                                                                  ? t('Team') +
                                                                    ' · '
                                                                  : '') +
                                                              (thread.latest
                                                                  ?.body ||
                                                                  thread.c
                                                                      .summary ||
                                                                  '')}
                                                    </small>
                                                    {thread.unread > 0 && (
                                                        <span
                                                            className="comm-count"
                                                            aria-label={tc(
                                                                ':formatted unread message|:formatted unread messages',
                                                                thread.unread,
                                                                {
                                                                    formatted:
                                                                        formatter.number(
                                                                            thread.unread,
                                                                        ),
                                                                },
                                                            )}
                                                        >
                                                            {formatter.number(
                                                                thread.unread,
                                                            )}
                                                        </span>
                                                    )}
                                                </span>
                                            </span>
                                        </button>
                                    ))}
                                    {!results.length && (
                                        <div className="comm-empty">
                                            <Inbox size={26} />
                                            <p>
                                                {!list.length
                                                    ? t(
                                                          'A new website brief will appear here.',
                                                      )
                                                    : t(
                                                          'No matching conversations.',
                                                      )}
                                            </p>
                                            {list.length > 0 && (
                                                <button
                                                    className="comm-button"
                                                    onClick={() => {
                                                        setQuery('');
                                                        setUnreadOnly(false);
                                                    }}
                                                >
                                                    {t('Clear filters')}
                                                </button>
                                            )}
                                        </div>
                                    )}
                                </div>
                            </section>
                            <section
                                className="comm-detail"
                                aria-label={t('Conversation')}
                            >
                                <button
                                    className="comm-back"
                                    onClick={() => select(null)}
                                    disabled={busy}
                                >
                                    <Inbox size={16} />
                                    {t('All conversations')}
                                </button>
                                {!lead || !active || choosing ? (
                                    <div className="comm-empty">
                                        <UsersRound size={32} />
                                        <p>
                                            {list.length
                                                ? t(
                                                      'Choose a contact to open their conversation.',
                                                  )
                                                : t(
                                                      'Create an enquiry to start a conversation.',
                                                  )}
                                        </p>
                                    </div>
                                ) : (
                                    <>
                                        <header className="comm-header">
                                            <div className="comm-row">
                                                <div>
                                                    <h2>
                                                        {preview
                                                            ? t(
                                                                  'Client preview',
                                                              )
                                                            : lead.title}
                                                    </h2>
                                                    <small>
                                                        {preview
                                                            ? lead.contact_name +
                                                              ' · ' +
                                                              lead.title
                                                            : [
                                                                  lead.contact_name,
                                                                  channelLabel(
                                                                      lead.channel,
                                                                  ),
                                                                  lead.contact,
                                                              ]
                                                                  .filter(
                                                                      Boolean,
                                                                  )
                                                                  .join(' · ')}
                                                    </small>
                                                </div>
                                                {!preview &&
                                                    workspace.navigation
                                                        ?.canViewSalesContacts && (
                                                        <button
                                                            className="comm-button"
                                                            disabled={busy}
                                                            onClick={() =>
                                                                router.visit(
                                                                    `/work/${organization.slug}/sales?view=contacts`,
                                                                )
                                                            }
                                                        >
                                                            <ContactRound
                                                                size={16}
                                                            />
                                                            {t('Open CRM')}
                                                        </button>
                                                    )}
                                            </div>
                                            <div className="comm-row">
                                                {canManage && (
                                                    <button
                                                        className="comm-switch"
                                                        role="switch"
                                                        aria-label={t(
                                                            'Client preview',
                                                        )}
                                                        aria-checked={preview}
                                                        disabled={busy}
                                                        onClick={() =>
                                                            setPreview(!preview)
                                                        }
                                                    >
                                                        <span aria-hidden="true" />
                                                        {t('Client preview')}
                                                    </button>
                                                )}
                                                {!preview &&
                                                    active.unread > 0 &&
                                                    canManage && (
                                                        <button
                                                            className="comm-read"
                                                            disabled={busy}
                                                            onClick={markRead}
                                                        >
                                                            <CheckCheck
                                                                size={16}
                                                            />
                                                            {t('Mark as read')}
                                                        </button>
                                                    )}
                                            </div>
                                        </header>
                                        {!preview && (
                                            <details
                                                className="comm-brief"
                                                key={lead.id}
                                                open
                                            >
                                                <summary>
                                                    {[lead.topic, lead.stage]
                                                        .filter(
                                                            (
                                                                label,
                                                            ): label is string =>
                                                                typeof label ===
                                                                    'string' &&
                                                                label.length >
                                                                    0,
                                                        )
                                                        .map((label) =>
                                                            t(label),
                                                        )
                                                        .join(' · ') ||
                                                        t('Conversation')}
                                                </summary>
                                                {lead.summary && (
                                                    <p>{lead.summary}</p>
                                                )}
                                                <dl className="comm-brief-meta">
                                                    <div>
                                                        <dt>{t('Owner')}</dt>
                                                        <dd>
                                                            {lead.owner ??
                                                                t('Unassigned')}
                                                        </dd>
                                                    </div>
                                                    {lead.next_action && (
                                                        <div>
                                                            <dt>
                                                                {t(
                                                                    'Next action',
                                                                )}
                                                            </dt>
                                                            <dd>
                                                                {
                                                                    lead.next_action
                                                                }
                                                            </dd>
                                                        </div>
                                                    )}
                                                </dl>
                                            </details>
                                        )}
                                        <div
                                            className="comm-stream"
                                            ref={threadBody}
                                            role="log"
                                            aria-label={t('Message history')}
                                            tabIndex={0}
                                        >
                                            {!active.messages.length && (
                                                <div className="comm-empty">
                                                    <Mail size={26} />
                                                    <p>
                                                        {t(
                                                            'No messages yet. Start the conversation below.',
                                                        )}
                                                    </p>
                                                </div>
                                            )}
                                            {active.messages.map((m, index) => {
                                                const day = shortDate(
                                                    formatter,
                                                    m.sent_at,
                                                    true,
                                                );
                                                const previous =
                                                    active.messages[index - 1];
                                                const newDay =
                                                    !previous ||
                                                    shortDate(
                                                        formatter,
                                                        previous.sent_at,
                                                        true,
                                                    ) !== day;
                                                const sender =
                                                    m.direction === 'team'
                                                        ? 'Elcomware'
                                                        : lead.contact_name;
                                                return (
                                                    <Fragment key={m.id}>
                                                        {newDay && (
                                                            <div className="comm-day-rule">
                                                                <span>
                                                                    {day}
                                                                </span>
                                                            </div>
                                                        )}
                                                        <article
                                                            className={
                                                                m.direction ===
                                                                side
                                                                    ? 'comm-outgoing'
                                                                    : 'comm-incoming'
                                                            }
                                                        >
                                                            <span
                                                                className="comm-avatar comm-message-avatar"
                                                                aria-hidden="true"
                                                            >
                                                                {initials(
                                                                    sender,
                                                                )}
                                                            </span>
                                                            <div className="comm-message-content">
                                                                <small className="comm-message-meta">
                                                                    <strong>
                                                                        {sender}
                                                                    </strong>
                                                                </small>
                                                                <div className="comm-bubble">
                                                                    <span className="comm-message-text">
                                                                        {m.body}
                                                                    </span>
                                                                    <time
                                                                        className="comm-message-time"
                                                                        dateTime={
                                                                            m.sent_at
                                                                        }
                                                                    >
                                                                        {shortDate(
                                                                            formatter,
                                                                            m.sent_at,
                                                                        )}
                                                                    </time>
                                                                </div>
                                                            </div>
                                                        </article>
                                                    </Fragment>
                                                );
                                            })}
                                        </div>
                                        {canManage && (
                                            <form
                                                className="comm-compose"
                                                onSubmit={send}
                                            >
                                                <label htmlFor="comm-draft">
                                                    {preview
                                                        ? t('Reply as :name', {
                                                              name: lead.contact_name,
                                                          })
                                                        : t(
                                                              'Reply as Elcomware',
                                                          )}
                                                </label>
                                                <textarea
                                                    id="comm-draft"
                                                    rows={2}
                                                    placeholder={t(
                                                        'Write a message…',
                                                    )}
                                                    disabled={
                                                        busy || !canManage
                                                    }
                                                    value={body}
                                                    maxLength={2000}
                                                    onChange={(e) =>
                                                        setDrafts({
                                                            ...drafts,
                                                            [key]: e.target
                                                                .value,
                                                        })
                                                    }
                                                    onKeyDown={(e) => {
                                                        if (
                                                            e.key === 'Enter' &&
                                                            (e.ctrlKey ||
                                                                e.metaKey)
                                                        ) {
                                                            e.preventDefault();
                                                            e.currentTarget.form?.requestSubmit();
                                                        }
                                                    }}
                                                />
                                                <div className="comm-row">
                                                    <small>
                                                        {t(
                                                            'Ctrl + Enter to send',
                                                        )}{' '}
                                                        <HelpTip
                                                            label={t(
                                                                'Sending replies',
                                                            )}
                                                        >
                                                            {t(
                                                                'Press Ctrl + Enter or ⌘ + Enter to send a reply within this workspace. External messages are disabled.',
                                                            )}
                                                        </HelpTip>
                                                    </small>
                                                    <button
                                                        className="comm-button comm-primary"
                                                        type="submit"
                                                        disabled={
                                                            !body.trim() ||
                                                            busy ||
                                                            !canManage
                                                        }
                                                    >
                                                        <Send size={16} />
                                                        {preview
                                                            ? t(
                                                                  'Add client reply',
                                                              )
                                                            : t('Send reply')}
                                                    </button>
                                                </div>
                                            </form>
                                        )}
                                    </>
                                )}
                            </section>
                        </div>
                    )}
                </div>
            </div>
        </>
    );
}
