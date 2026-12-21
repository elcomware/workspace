import { useFormat, type Formatter } from '@/lib/format';
import { Head, router, useForm } from '@inertiajs/react';
import {
    CalendarDays,
    Check,
    Globe,
    Plus,
    Send,
    X,
    type LucideIcon,
} from 'lucide-react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { DataTable } from '@/components/v11/DataTable';
import { HelpTip } from '@/components/v11/HelpTip';
import { actionIcons } from '@/components/v11/actionIcons';

type Article = {
    id: number;
    title: string;
    published: boolean;
    updated: string;
    path: string | null;
};
type Campaign = {
    id: string;
    name: string;
    channel: string;
    starts: string;
    article_id: number | null;
    version?: string;
    status: 'Planned' | 'Ready' | 'Complete';
};
type Props = {
    organization: { slug: string; name: string };
    campaigns: (Omit<Campaign, 'id'> & { id: number })[];
    articles: Article[];
    canManage: boolean;
};

const date = (formatter: Formatter, iso: string) =>
    iso ? formatter.date(iso.slice(0, 10)) : '—';
function Metrics({
    items,
}: {
    items: [string, number | string, LucideIcon][];
}) {
    return (
        <div className="op-metrics">
            {items.map(([label, n, Icon]) => (
                <div key={label}>
                    <Icon size={19} />
                    <span>{label}</span>
                    <strong>{n}</strong>
                </div>
            ))}
        </div>
    );
}
function Strip({
    children,
    caption,
    title,
}: {
    children: ReactNode;
    caption: string;
    title: string;
}) {
    return (
        <div className="op-strip">
            <p>
                <strong>{title}</strong>{' '}
                <HelpTip label={title}>{caption}</HelpTip>
            </p>
            {children}
        </div>
    );
}
function Tag({ children }: { children: string }) {
    const good = ['Approved', 'Paid', 'Published', 'Complete', 'Done'].includes(
        children,
    );
    const warm = [
        'Pending',
        'Ready',
        'Issued',
        'Review',
        'In progress',
    ].includes(children);
    return (
        <span
            className={'op-tag ' + (good ? 'op-good' : warm ? 'op-warm' : '')}
        >
            {children}
        </span>
    );
}
function Panel({
    title,
    tools,
    children,
}: {
    title: string;
    tools?: ReactNode;
    children: ReactNode;
}) {
    return (
        <section className="op-panel">
            <header>
                <h2>{title}</h2>
                {tools}
            </header>
            {children}
        </section>
    );
}
function Action({
    onClick,
    icon: Icon,
    children,
}: {
    onClick: () => void;
    icon: LucideIcon;
    children: string;
}) {
    return (
        <button className="op-btn op-main" onClick={onClick}>
            <Icon size={16} />
            {children}
        </button>
    );
}

function Editor({
    current,
    articles,
    choices,
    base,
    close,
}: {
    current: Campaign;
    articles: Article[];
    choices: string[];
    base: string;
    close: () => void;
}) {
    const title = current.id ? 'Edit campaign' : 'New campaign';
    const ref = useRef<HTMLDialogElement>(null);
    const form = useForm({
        name: current.name,
        article_id: String(current.article_id ?? articles[0]?.id ?? ''),
        channel: current.channel,
        due: current.starts,
        ...(current.version ? { version: current.version } : {}),
    });
    const pending = form.processing;
    const error = Object.values(form.errors)[0];
    useEffect(() => {
        const modal = ref.current!;
        modal.showModal();
        return () => modal.close();
    }, []);
    return (
        <dialog
            ref={ref}
            aria-label={title}
            onCancel={(e) => {
                e.preventDefault();
                if (!pending) close();
            }}
        >
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    if (!pending)
                        form.post(base + (current.id ? '/' + current.id : ''), {
                            preserveScroll: true,
                            onSuccess: close,
                        });
                }}
            >
                <header>
                    <h2>{title}</h2>
                    <button
                        type="button"
                        aria-label="Close editor"
                        disabled={pending}
                        onClick={close}
                    >
                        <X size={20} />
                    </button>
                </header>
                <label>
                    Campaign name
                    <input
                        name="name"
                        required
                        maxLength={180}
                        value={form.data.name}
                        onChange={(e) => form.setData('name', e.target.value)}
                    />
                </label>
                <label>
                    Journal article
                    <select
                        name="article_id"
                        value={form.data.article_id}
                        onChange={(e) =>
                            form.setData('article_id', e.target.value)
                        }
                        required
                    >
                        {articles.map((e) => (
                            <option key={e.id} value={e.id}>
                                {e.title}
                                {!e.published ? ' (draft)' : ''}
                            </option>
                        ))}
                    </select>
                </label>
                <label>
                    Channel
                    <select
                        required
                        name="channel"
                        value={form.data.channel}
                        onChange={(e) =>
                            form.setData('channel', e.target.value)
                        }
                    >
                        {choices.map((c) => (
                            <option key={c}>{c}</option>
                        ))}
                    </select>
                </label>
                <label>
                    Target date
                    <input
                        type="date"
                        name="due"
                        value={form.data.due}
                        onChange={(e) => form.setData('due', e.target.value)}
                        required
                    />
                </label>
                <p>
                    Saving sets the status to Planned. Publish the article in
                    the CMS before marking a campaign ready.
                </p>
                {error && (
                    <p className="op-error" role="alert">
                        {error}
                    </p>
                )}
                <footer>
                    <button
                        className="op-btn"
                        type="button"
                        onClick={close}
                        disabled={pending}
                    >
                        Cancel
                    </button>
                    <button
                        className="op-btn op-main"
                        disabled={pending}
                        type="submit"
                    >
                        {pending ? 'Saving…' : 'Save plan'}
                    </button>
                </footer>
            </form>
        </dialog>
    );
}

export default function MarketingIndex({
    organization,
    campaigns,
    articles,
    canManage,
}: Props) {
    const formatter = useFormat();
    const root = '/work/' + organization.slug;
    const base = root + '/marketing/campaigns';
    const [edit, setEdit] = useState<Campaign>();
    const [error, setError] = useState('');
    const today = new Date().toISOString().slice(0, 10);
    const choices = Array.from(
        new Set([
            'LinkedIn',
            'Email',
            'WhatsApp',
            'Website',
            ...campaigns.map((c) => c.channel),
        ]),
    );
    const shown = campaigns
        .map((c) => ({ ...c, id: String(c.id) }))
        .sort((a, b) => a.starts.localeCompare(b.starts));
    const byId = new Map(articles.map((a) => [a.id, a]));
    const article = (c: Campaign) => byId.get(c.article_id ?? 0);
    const cms = (id?: number | null) =>
        router.visit(root + '/publishing' + (id ? '?open=' + id : ''));
    const plan = (a?: Article) =>
        setEdit({
            id: '',
            name: a?.title ?? '',
            channel: 'LinkedIn',
            article_id: a?.id ?? null,
            starts: today,
            status: 'Planned',
        });
    const post = (
        path: string,
        data: { ids: string[] } | { status: string } | Record<string, never>,
    ) => {
        setError('');
        router.post(base + path, data, {
            preserveScroll: true,
            onError: (errors) =>
                setError(
                    Object.values(errors)[0] ?? 'Unable to update campaign.',
                ),
        });
    };
    const move = (c: Campaign, status: Campaign['status']) =>
        post('/' + c.id + '/status', { status: status.toLowerCase() });
    return (
        <div className="op">
            <Head title={`Marketing — ${organization.name}`} />
            <Strip
                title="Campaign planning"
                caption="Plan campaigns around journal articles. Updating a campaign here does not publish it on another platform."
            >
                {canManage && articles.length ? (
                    <Action icon={Plus} onClick={() => plan()}>
                        New campaign
                    </Action>
                ) : (
                    <Action icon={Plus} onClick={() => cms()}>
                        Open CMS
                    </Action>
                )}
            </Strip>
            <Metrics
                items={[
                    [
                        'Planned',
                        campaigns.filter((c) => c.status === 'Planned').length,
                        CalendarDays,
                    ],
                    [
                        'Ready to publish',
                        campaigns.filter((c) => c.status === 'Ready').length,
                        Send,
                    ],
                    [
                        'Completed',
                        campaigns.filter((c) => c.status === 'Complete').length,
                        Check,
                    ],
                ]}
            />
            <h2>Campaign schedule</h2>
            {error && (
                <p role="alert" className="op-error">
                    {error}
                </p>
            )}
            <DataTable
                title="Campaigns"
                rows={shown}
                empty="Choose an article below and plan a campaign."
                columns={[
                    {
                        key: 'name',
                        label: 'Campaign',
                        value: (c) => c.name,
                        render: (c) => (
                            <div>
                                <strong>{c.name}</strong>
                                {c.status !== 'Complete' &&
                                    c.starts < today && (
                                        <small className="op-error">
                                            Overdue
                                        </small>
                                    )}
                            </div>
                        ),
                    },
                    {
                        key: 'channel',
                        label: 'Channel',
                        value: (c) => c.channel,
                        filter: true,
                    },
                    {
                        key: 'date',
                        label: 'Target date',
                        value: (c) => c.starts,
                        render: (c) => date(formatter, c.starts),
                    },
                    {
                        key: 'stage',
                        label: 'Status',
                        filter: true,
                        value: (c) => c.status,
                        render: (c) => <Tag>{c.status}</Tag>,
                    },
                    {
                        key: 'article',
                        label: 'Article',
                        value: (c) =>
                            (article(c)?.published && article(c)?.title) ||
                            'Draft',
                        render: (c) => (
                            <button
                                className="op-link"
                                onClick={() => cms(c.article_id)}
                            >
                                {(article(c)?.published && article(c)?.title) ||
                                    'Review draft'}
                            </button>
                        ),
                    },
                ]}
                actions={
                    !canManage
                        ? undefined
                        : (c) => {
                              const a = article(c);
                              return [
                                  ...(c.status !== 'Complete'
                                      ? [
                                            {
                                                icon: actionIcons.edit,
                                                label: 'Edit campaign',
                                                run: () => setEdit(c),
                                            },
                                        ]
                                      : []),
                                  ...(a?.published
                                      ? [
                                            {
                                                icon: actionIcons.open,
                                                label: 'View article',
                                                run: () => {
                                                    window.open(
                                                        '/site/' +
                                                            organization.slug +
                                                            '/en/' +
                                                            (
                                                                a.path ?? ''
                                                            ).replace(
                                                                /^\//,
                                                                '',
                                                            ),
                                                        '_blank',
                                                        'noopener,noreferrer',
                                                    );
                                                },
                                            },
                                            {
                                                icon: actionIcons.duplicate,
                                                label: 'Create branded copy',
                                                run: () =>
                                                    post(
                                                        '/' + c.id + '/draft',
                                                        {},
                                                    ),
                                            },
                                        ]
                                      : []),
                                  ...(c.status === 'Complete'
                                      ? [
                                            {
                                                icon: actionIcons.reopen,
                                                label: 'Reopen',
                                                run: () => move(c, 'Planned'),
                                            },
                                        ]
                                      : !a?.published
                                        ? [
                                              {
                                                  icon: actionIcons.review,
                                                  label: 'Review article',
                                                  run: () => cms(c.article_id),
                                              },
                                          ]
                                        : [
                                              {
                                                  icon:
                                                      c.status === 'Planned'
                                                          ? actionIcons.approve
                                                          : actionIcons.close,
                                                  label:
                                                      c.status === 'Planned'
                                                          ? 'Mark ready'
                                                          : 'Mark complete',
                                                  run: () =>
                                                      move(
                                                          c,
                                                          c.status === 'Planned'
                                                              ? 'Ready'
                                                              : 'Complete',
                                                      ),
                                              },
                                          ]),
                              ];
                          }
                }
                bulk={
                    !canManage
                        ? undefined
                        : [
                              {
                                  icon: actionIcons.approve,
                                  label: 'Mark published articles ready',
                                  run: (rows) => {
                                      const ids = rows
                                          .filter(
                                              (c) =>
                                                  c.status === 'Planned' &&
                                                  article(c)?.published,
                                          )
                                          .map((c) => c.id);
                                      if (ids.length) post('/ready', { ids });
                                  },
                              },
                          ]
                }
            />
            <Panel
                title="Journal content"
                tools={
                    <button className="op-link" onClick={() => cms()}>
                        Open content manager
                    </button>
                }
            >
                {articles.map((e) => (
                    <div key={e.id} className="op-row">
                        <div className="op-detail">
                            <Globe />
                            <div>
                                <button
                                    className="op-link"
                                    onClick={() => cms(e.id)}
                                >
                                    {e.title}
                                </button>
                                <small>
                                    Updated {date(formatter, e.updated)}
                                </small>
                            </div>
                        </div>
                        <Tag>{e.published ? 'Published' : 'Draft'}</Tag>
                        {canManage && (
                            <button className="op-btn" onClick={() => plan(e)}>
                                <Plus size={14} />
                                Plan campaign
                            </button>
                        )}
                    </div>
                ))}
                {!articles.length && (
                    <p className="op-empty">
                        Create an article in the CMS first.
                    </p>
                )}
            </Panel>
            {edit && (
                <Editor
                    current={edit}
                    base={base}
                    articles={articles}
                    choices={choices}
                    close={() => setEdit(undefined)}
                />
            )}
        </div>
    );
}
