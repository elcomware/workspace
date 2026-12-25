import { EnquiryLinkDialog } from './EnquiryLinkDialog';
import { ArticleThumb, CampaignPlanner, ChannelMark } from './CampaignPlanner';
import {
    mondayOf,
    periodDays,
    shiftPeriod,
    sourceBarWidth,
} from './calendar-window';
import { useFormat, type Formatter } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { Head, router, useForm } from '@inertiajs/react';
import {
    BookOpen,
    CalendarDays,
    ChevronLeft,
    ChevronRight,
    Clock,
    Check,
    Globe,
    ArrowUpRight,
    Megaphone,
    Plus,
    Send,
    X,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Button } from '@/components/design-system/Button';
import { Panel } from '@/components/design-system/Panel';
import { DataTable } from '@/components/design-system/DataTable';
import { HelpTip } from '@/components/design-system/HelpTip';
import { actionIcons } from '@/components/design-system/actionIcons';
import '@Modules/Marketing/resources/css/marketing.css';

type Article = {
    id: number;
    title: string;
    published: boolean;
    summary: string;
    thumbnail: string | null;
    updated: string;
    path: string | null;
};
type Campaign = {
    id: string;
    name: string;
    channel: string;
    starts: string;
    ends: string | null;
    article_id: number | null;
    version?: string;
    status: 'Planned' | 'Ready' | 'Complete';
    canShareEnquiryLink?: boolean;
};
type Props = {
    organization: { slug: string; name: string };
    campaigns: (Omit<Campaign, 'id'> & {
        id: number;
        enquiries_count: number | null;
        converted_count: number | null;
        proposal_enquiries_count: number | null;
        linked_projects_count: number | null;
        signed_results?:
            | { currency: string; contracts: number; value: string | null }[]
            | null;
    })[];
    articles: Article[];
    today: string;
    canManage: boolean;
    attributionAvailable: boolean;
    canSeeSignedResults: boolean;
    canSeeLinkedProjects: boolean;
    pageResults:
        | { page: string | null; enquiries: number; opportunities: number }[]
        | null;
};

const date = (formatter: Formatter, iso: string) =>
    iso ? formatter.date(iso.slice(0, 10)) : '—';
const channelLabel = (channel: string, t: (key: string) => string) => {
    switch (channel) {
        case 'Email':
            return t('Campaign channel: Email');
        case 'Website':
            return t('Campaign channel: Website');
        default:
            return channel;
    }
};

function Tag({
    state,
    label,
}: {
    state: Campaign['status'] | 'Published' | 'Draft';
    label: string;
}) {
    const tone =
        state === 'Published' || state === 'Complete'
            ? 'op-good'
            : state === 'Ready'
              ? 'op-warm'
              : '';
    return <span className={'op-tag ' + tone}>{label}</span>;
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
    const { t } = useT();
    const title = current.id ? t('Edit campaign') : t('New campaign');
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
            className="mk-plan-dialog"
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
                        aria-label={t('Close')}
                        disabled={pending}
                        onClick={close}
                    >
                        <X size={20} />
                    </button>
                </header>
                <label>
                    {t('Campaign name')}
                    <input
                        name="name"
                        required
                        maxLength={180}
                        value={form.data.name}
                        onChange={(e) => form.setData('name', e.target.value)}
                    />
                </label>
                <label>
                    {t('Journal article')}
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
                                {!e.published ? ' (' + t('Draft') + ')' : ''}
                            </option>
                        ))}
                    </select>
                </label>
                <label>
                    {t('Channel')}
                    <select
                        required
                        name="channel"
                        value={form.data.channel}
                        onChange={(e) =>
                            form.setData('channel', e.target.value)
                        }
                    >
                        {choices.map((c) => (
                            <option key={c} value={c}>
                                {channelLabel(c, t)}
                            </option>
                        ))}
                    </select>
                </label>
                <label>
                    {t('Target date')}
                    <input
                        type="date"
                        name="due"
                        value={form.data.due}
                        onChange={(e) => form.setData('due', e.target.value)}
                        required
                    />
                </label>
                <p>
                    {t(
                        'Saving sets the status to Planned. Publish the article in the CMS before marking a campaign ready.',
                    )}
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
                        {t('Cancel')}
                    </button>
                    <button
                        className="op-btn op-main"
                        disabled={pending}
                        type="submit"
                    >
                        {pending ? t('Saving…') : t('Save campaign')}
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
    today,
    canManage,
    attributionAvailable,
    canSeeSignedResults,
    canSeeLinkedProjects,
    pageResults,
}: Props) {
    const formatter = useFormat();
    const { t } = useT();
    const signedSummary = (
        campaign: Pick<Props['campaigns'][number], 'signed_results'>,
    ) => {
        const rows = campaign.signed_results;
        if (!rows?.length)
            return (
                <span>{formatter.number(rows?.length === 0 ? 0 : null)}</span>
            );
        return (
            <div className="mk-signed-results">
                <strong>
                    {formatter.number(
                        rows.reduce((count, row) => count + row.contracts, 0),
                    )}
                </strong>
                {rows.map((row) => (
                    <small key={row.currency}>
                        {row.value === null
                            ? `${row.currency} · ${t('Value unavailable')}`
                            : `${formatter.decimal(row.value.replace(/(\.\d*?[1-9])0+$/, '$1').replace(/\.0+$/, ''))} ${row.currency}`}
                    </small>
                ))}
            </div>
        );
    };
    const linkedProjects = (count: number | null) =>
        canSeeLinkedProjects && (
            <small className="mk-linked-count">
                {count === null
                    ? t('Linked projects unavailable')
                    : t('Linked projects: :count', {
                          count: formatter.number(count),
                      })}
            </small>
        );
    const root = '/work/' + organization.slug;
    const base = root + '/marketing/campaigns';
    const [edit, setEdit] = useState<Campaign>();
    const [sharing, setSharing] = useState<Campaign>();
    const [error, setError] = useState('');
    const [period, setPeriod] = useState(() => mondayOf(today));
    const visibleDays = periodDays(period);
    const highestEnquiryCount =
        pageResults?.reduce(
            (highest, row) => Math.max(highest, row.enquiries),
            0,
        ) ?? 0;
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
    const isOverdue = (campaign: Campaign) =>
        campaign.status !== 'Complete' && campaign.starts < today;
    const overdue = shown.filter(isOverdue);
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
            ends: null,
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
                    Object.values(errors)[0] ?? t('Unable to update campaign.'),
                ),
        });
    };
    const statusLabel = (value: string) => {
        switch (value) {
            case 'Planned':
                return t('Campaign planned');
            case 'Ready':
                return t('Campaign ready');
            case 'Complete':
                return t('Campaign complete');
            default:
                return value;
        }
    };
    const move = (c: Campaign, status: Campaign['status']) =>
        post('/' + c.id + '/status', { status: status.toLowerCase() });
    return (
        <div className="op mk-overview" data-workspace="marketing">
            <Head title={`${t('Marketing')} — ${organization.name}`} />
            <header className="mk-head">
                <div>
                    <span className="v-icon-tile is-sm">
                        <Megaphone size={17} aria-hidden="true" />
                    </span>
                    <h1>{t('Campaign planning')}</h1>
                    <HelpTip label={t('Campaign planning')}>
                        {t(
                            'Plan campaigns around journal articles. Updating a campaign here does not publish it on another platform.',
                        )}
                    </HelpTip>
                </div>
                <div className="mk-head-actions">
                    <div className="mk-period-controls">
                        <Button
                            size="sm"
                            variant="icon"
                            aria-label={t('Previous period')}
                            title={t('Previous period')}
                            onClick={() => setPeriod(shiftPeriod(period, -1))}
                        >
                            <ChevronLeft size={15} aria-hidden="true" />
                        </Button>
                        <span className="mk-period-label" role="status">
                            {formatter.dateShort(visibleDays[0])} –{' '}
                            {formatter.date(
                                visibleDays[visibleDays.length - 1],
                            )}
                        </span>
                        <Button
                            size="sm"
                            variant="icon"
                            aria-label={t('Next period')}
                            title={t('Next period')}
                            onClick={() => setPeriod(shiftPeriod(period, 1))}
                        >
                            <ChevronRight size={15} aria-hidden="true" />
                        </Button>
                        <Button
                            size="sm"
                            variant="ghost"
                            onClick={() => setPeriod(mondayOf(today))}
                        >
                            {t('Today')}
                        </Button>
                    </div>
                    {canManage && articles.length > 0 && (
                        <Button
                            size="sm"
                            variant="primary"
                            onClick={() => plan()}
                        >
                            <Plus size={16} aria-hidden="true" />
                            {t('New campaign')}
                        </Button>
                    )}
                    <Button size="sm" onClick={() => cms()}>
                        <ArrowUpRight size={15} aria-hidden="true" />
                        {t('Open CMS')}
                    </Button>
                </div>
            </header>
            <div className="mk-summary">
                <div className="mk-metrics v-panel" aria-live="polite">
                    {[
                        {
                            label: t('Overdue campaigns'),
                            icon: Clock,
                            count: overdue.length,
                            tone: overdue.length ? 'tone-warning' : '',
                        },
                        {
                            label: t('Planned'),
                            icon: CalendarDays,
                            count: campaigns.filter(
                                (c) => c.status === 'Planned',
                            ).length,
                        },
                        {
                            label: t('Ready to publish'),
                            icon: Send,
                            count: campaigns.filter((c) => c.status === 'Ready')
                                .length,
                        },
                        {
                            label: t('Completed'),
                            icon: Check,
                            count: campaigns.filter(
                                (c) => c.status === 'Complete',
                            ).length,
                            tone: 'tone-success',
                        },
                    ].map(({ label, icon: Icon, count, tone }) => (
                        <div className="mk-metric" key={label}>
                            <span className={`v-icon-tile is-sm ${tone ?? ''}`}>
                                <Icon size={17} aria-hidden="true" />
                            </span>
                            <div>
                                <p>{label}</p>
                                <strong>{formatter.number(count)}</strong>
                            </div>
                        </div>
                    ))}
                </div>
                <Panel
                    className="mk-attention"
                    title={
                        <>
                            <span className="v-icon-tile is-sm tone-warning">
                                <Clock size={16} aria-hidden="true" />
                            </span>
                            {t('Review overdue campaigns')}
                        </>
                    }
                >
                    {overdue.length === 0 ? (
                        <p className="op-empty">{t('No overdue campaigns.')}</p>
                    ) : (
                        <ul>
                            {overdue.slice(0, 3).map((c) => (
                                <li key={c.id}>
                                    <div>
                                        <strong id={`mk-overdue-${c.id}`}>
                                            {c.name}
                                        </strong>
                                        <small>
                                            {channelLabel(c.channel, t)} ·{' '}
                                            {date(formatter, c.starts)}
                                        </small>
                                    </div>
                                    {canManage && (
                                        <Button
                                            size="sm"
                                            aria-describedby={`mk-overdue-${c.id}`}
                                            onClick={() => setEdit(c)}
                                        >
                                            {t('Edit campaign')}
                                        </Button>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                </Panel>
            </div>
            {error && (
                <p role="alert" className="op-error">
                    {error}
                </p>
            )}
            {!attributionAvailable && (
                <p className="mk-results-unavailable">
                    {t('Sales results unavailable.')}
                    {canSeeLinkedProjects && (
                        <> {t('Linked projects unavailable')}</>
                    )}
                </p>
            )}
            <div className="mk-workbench">
                <div className="mk-workbench-main">
                    <CampaignPlanner
                        campaigns={shown}
                        today={today}
                        period={period}
                        article={article}
                        statusLabel={statusLabel}
                        channelLabel={(value) => channelLabel(value, t)}
                        onEdit={canManage ? setEdit : undefined}
                    />
                    <div className="mk-results">
                        <DataTable
                            title={t('Campaign schedule')}
                            help={
                                canSeeSignedResults
                                    ? t(
                                          'Enquiries, opportunities, and enquiries with proposals (including drafts). Signed values exclude tax and are not payments.',
                                      )
                                    : t(
                                          'Enquiries attributed to each campaign and the opportunities they became.',
                                      )
                            }
                            rows={shown}
                            empty={t(
                                shown.length
                                    ? 'No matching campaigns'
                                    : canManage
                                      ? 'Choose an article below and plan a campaign.'
                                      : 'No campaigns have been planned yet.',
                            )}
                            columns={[
                                {
                                    key: 'name',
                                    label: t('Campaign'),
                                    value: (c) => c.name,
                                    render: (c) => (
                                        <div className="mk-schedule-title">
                                            <ArticleThumb
                                                article={article(c)}
                                            />
                                            <div>
                                                <strong>{c.name}</strong>
                                                <span className="mk-record-subtitle">
                                                    {channelLabel(c.channel, t)}{' '}
                                                    ·{' '}
                                                    {date(formatter, c.starts)}
                                                </span>
                                                {canSeeSignedResults && (
                                                    <div className="mk-signed-phone">
                                                        <small>
                                                            {t(
                                                                'Enquiries with proposals',
                                                            )}
                                                            :{' '}
                                                            {formatter.number(
                                                                c.proposal_enquiries_count,
                                                            )}
                                                        </small>
                                                        <small>
                                                            {t(
                                                                'Signed contracts',
                                                            )}
                                                        </small>
                                                        {signedSummary(c)}
                                                        {linkedProjects(
                                                            c.linked_projects_count,
                                                        )}
                                                    </div>
                                                )}
                                                {isOverdue(c) && (
                                                    <small className="op-error">
                                                        {t('Overdue')}
                                                    </small>
                                                )}
                                            </div>
                                        </div>
                                    ),
                                },
                                {
                                    key: 'channel',
                                    label: t('Channel'),
                                    value: (c) => c.channel,
                                    filter: true,
                                    facetLabel: (value) =>
                                        channelLabel(value, t),
                                    render: (c) => (
                                        <span className="mk-channel-label">
                                            <ChannelMark channel={c.channel} />
                                            {channelLabel(c.channel, t)}
                                        </span>
                                    ),
                                },
                                {
                                    key: 'date',
                                    label: t('Target date'),
                                    value: (c) => c.starts,
                                    render: (c) => date(formatter, c.starts),
                                },
                                {
                                    key: 'stage',
                                    label: t('Status'),
                                    filter: true,
                                    phone: 'meta',
                                    value: (c) => c.status,
                                    facetLabel: statusLabel,
                                    render: (c) => (
                                        <Tag
                                            state={c.status}
                                            label={statusLabel(c.status)}
                                        />
                                    ),
                                },
                                {
                                    key: 'enquiries_count',
                                    label: t('Enquiries'),
                                    value: (c) => c.enquiries_count ?? '',
                                    render: (c) =>
                                        formatter.number(c.enquiries_count),
                                    align: 'right',
                                    phone: 'meta',
                                    sortable: attributionAvailable,
                                },
                                {
                                    key: 'converted_count',
                                    label: t('Opportunities'),
                                    value: (c) => c.converted_count ?? '',
                                    render: (c) =>
                                        formatter.number(c.converted_count),
                                    align: 'right',
                                    phone: 'meta',
                                    sortable: attributionAvailable,
                                },
                                ...(canSeeSignedResults
                                    ? [
                                          {
                                              key: 'proposal_enquiries_count',
                                              label: t('With proposal'),
                                              hidden: true,
                                              value: (
                                                  c: (typeof shown)[number],
                                              ) =>
                                                  c.proposal_enquiries_count ??
                                                  '',
                                              render: (
                                                  c: (typeof shown)[number],
                                              ) =>
                                                  formatter.number(
                                                      c.proposal_enquiries_count,
                                                  ),
                                              align: 'right' as const,
                                              phone: 'hide' as const,
                                          },
                                          {
                                              key: 'signed_results',
                                              label: t('Signed contracts'),
                                              hidden: true,
                                              value: (
                                                  c: (typeof shown)[number],
                                              ) =>
                                                  c.signed_results
                                                      ?.map(
                                                          (row) =>
                                                              `${row.contracts} · ${row.value ?? t('Value unavailable')} ${row.currency}`,
                                                      )
                                                      .join('; ') ?? '',
                                              render: (
                                                  c: (typeof shown)[number],
                                              ) => (
                                                  <div>
                                                      {signedSummary(c)}
                                                      {linkedProjects(
                                                          c.linked_projects_count,
                                                      )}
                                                  </div>
                                              ),
                                              sortable: false,
                                              phone: 'hide' as const,
                                          },
                                      ]
                                    : []),
                                {
                                    key: 'article',
                                    label: t('Article'),
                                    hidden: true,
                                    value: (c) =>
                                        (article(c)?.published &&
                                            article(c)?.title) ||
                                        'Draft',
                                    render: (c) => (
                                        <button
                                            className="op-link"
                                            onClick={() => cms(c.article_id)}
                                        >
                                            {(article(c)?.published &&
                                                article(c)?.title) ||
                                                t('Review draft')}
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
                                                            label: t(
                                                                'Edit campaign',
                                                            ),
                                                            run: () =>
                                                                setEdit(c),
                                                        },
                                                    ]
                                                  : []),
                                              ...(c.canShareEnquiryLink
                                                  ? [
                                                        {
                                                            icon: actionIcons.duplicate,
                                                            label: t(
                                                                'Public enquiry link',
                                                            ),
                                                            run: () =>
                                                                setSharing(c),
                                                        },
                                                    ]
                                                  : []),
                                              ...(a?.published
                                                  ? [
                                                        {
                                                            icon: actionIcons.open,
                                                            label: t(
                                                                'View article',
                                                            ),
                                                            run: () => {
                                                                window.open(
                                                                    '/site/' +
                                                                        organization.slug +
                                                                        '/en/' +
                                                                        (
                                                                            a.path ??
                                                                            ''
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
                                                            label: t(
                                                                'Create branded copy',
                                                            ),
                                                            run: () =>
                                                                post(
                                                                    '/' +
                                                                        c.id +
                                                                        '/draft',
                                                                    {},
                                                                ),
                                                        },
                                                    ]
                                                  : []),
                                              ...(c.status === 'Complete'
                                                  ? [
                                                        {
                                                            icon: actionIcons.reopen,
                                                            label: t('Reopen'),
                                                            run: () =>
                                                                move(
                                                                    c,
                                                                    'Planned',
                                                                ),
                                                        },
                                                    ]
                                                  : !a?.published
                                                    ? [
                                                          {
                                                              icon: actionIcons.review,
                                                              label: t(
                                                                  'Review article',
                                                              ),
                                                              run: () =>
                                                                  cms(
                                                                      c.article_id,
                                                                  ),
                                                          },
                                                      ]
                                                    : [
                                                          {
                                                              icon:
                                                                  c.status ===
                                                                  'Planned'
                                                                      ? actionIcons.approve
                                                                      : actionIcons.close,
                                                              label:
                                                                  c.status ===
                                                                  'Planned'
                                                                      ? t(
                                                                            'Mark campaign ready',
                                                                        )
                                                                      : t(
                                                                            'Mark campaign complete',
                                                                        ),
                                                              run: () =>
                                                                  move(
                                                                      c,
                                                                      c.status ===
                                                                          'Planned'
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
                                              label: t(
                                                  'Mark published articles ready',
                                              ),
                                              run: (rows) => {
                                                  const ids = rows
                                                      .filter(
                                                          (c) =>
                                                              c.status ===
                                                                  'Planned' &&
                                                              article(c)
                                                                  ?.published,
                                                      )
                                                      .map((c) => c.id);
                                                  if (ids.length)
                                                      post('/ready', { ids });
                                              },
                                          },
                                      ]
                            }
                        />
                    </div>
                </div>
                <div className="mk-workbench-aside">
                    <Panel
                        className="mk-journal"
                        title={
                            <>
                                <span className="v-icon-tile is-sm">
                                    <BookOpen size={16} aria-hidden="true" />
                                </span>
                                {t('Journal content')}
                            </>
                        }
                        actions={
                            <Button
                                size="sm"
                                variant="ghost"
                                onClick={() => cms()}
                            >
                                {t('Open content manager')}{' '}
                                <ArrowUpRight size={14} aria-hidden="true" />
                            </Button>
                        }
                    >
                        {articles.length > 0 ? (
                            <ul className="mk-journal-list">
                                {articles.map((entry) => (
                                    <li
                                        key={entry.id}
                                        className="mk-journal-row"
                                    >
                                        <ArticleThumb article={entry} />
                                        <div className="mk-journal-copy">
                                            <button
                                                type="button"
                                                className="op-link"
                                                onClick={() => cms(entry.id)}
                                            >
                                                {entry.title}
                                            </button>
                                            <Tag
                                                state={
                                                    entry.published
                                                        ? 'Published'
                                                        : 'Draft'
                                                }
                                                label={
                                                    entry.published
                                                        ? t('Published')
                                                        : t('Draft')
                                                }
                                            />
                                            {entry.summary && (
                                                <p>{entry.summary}</p>
                                            )}
                                            <small>
                                                {t('Updated :date', {
                                                    date: date(
                                                        formatter,
                                                        entry.updated,
                                                    ),
                                                })}
                                            </small>
                                        </div>
                                        {canManage && (
                                            <Button
                                                size="sm"
                                                onClick={() => plan(entry)}
                                            >
                                                <Plus
                                                    size={14}
                                                    aria-hidden="true"
                                                />
                                                {t('Plan campaign')}
                                            </Button>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        ) : (
                            <p className="op-empty">
                                {t('Create an article in the CMS first.')}
                            </p>
                        )}
                    </Panel>
                    {canManage && (
                        <Panel
                            className="mk-page-results"
                            title={
                                <>
                                    <span className="v-icon-tile tone-info is-sm">
                                        <Globe size={16} aria-hidden="true" />
                                    </span>
                                    {t('Website enquiries')}
                                </>
                            }
                            actions={
                                <HelpTip label={t('About website enquiries')}>
                                    {t(
                                        'From submitted forms only. A referring page is recorded when available.',
                                    )}
                                </HelpTip>
                            }
                        >
                            {pageResults === null ? (
                                <p className="op-empty">
                                    {t(
                                        'Website enquiry results are unavailable.',
                                    )}
                                </p>
                            ) : (
                                <>
                                    <div className="mk-page-summary">
                                        <div>
                                            <span>
                                                {t('Submitted on Contact')}
                                            </span>
                                            <strong>
                                                {formatter.number(
                                                    pageResults.reduce(
                                                        (sum, row) =>
                                                            sum + row.enquiries,
                                                        0,
                                                    ),
                                                )}
                                            </strong>
                                        </div>
                                        <div>
                                            <span>
                                                {t('Converted opportunities')}
                                            </span>
                                            <strong>
                                                {formatter.number(
                                                    pageResults.reduce(
                                                        (sum, row) =>
                                                            sum +
                                                            row.opportunities,
                                                        0,
                                                    ),
                                                )}
                                            </strong>
                                        </div>
                                    </div>
                                    {pageResults.length === 0 ? (
                                        <p className="op-empty">
                                            {t(
                                                'No Contact submissions recorded yet.',
                                            )}
                                        </p>
                                    ) : (
                                        <table className="mk-page-breakdown">
                                            <thead>
                                                <tr>
                                                    <th scope="col">
                                                        {t(
                                                            'Recorded referring page',
                                                        )}
                                                    </th>
                                                    <th scope="col">
                                                        {t('Enquiries')}
                                                    </th>
                                                    <th scope="col">
                                                        {t('Opportunities')}
                                                    </th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {pageResults.map((row) => (
                                                    <tr
                                                        key={
                                                            row.page ??
                                                            'not-recorded'
                                                        }
                                                    >
                                                        <th scope="row">
                                                            {row.page === null
                                                                ? t(
                                                                      'Referring page not recorded',
                                                                  )
                                                                : row.page ===
                                                                    'home'
                                                                  ? t('Home')
                                                                  : '/' +
                                                                    row.page}
                                                            <span
                                                                className="mk-source-meter"
                                                                aria-hidden="true"
                                                            >
                                                                <span
                                                                    style={{
                                                                        width:
                                                                            sourceBarWidth(
                                                                                row.enquiries,
                                                                                highestEnquiryCount,
                                                                            ) +
                                                                            '%',
                                                                    }}
                                                                />
                                                            </span>
                                                        </th>
                                                        <td>
                                                            {formatter.number(
                                                                row.enquiries,
                                                            )}
                                                        </td>
                                                        <td>
                                                            {formatter.number(
                                                                row.opportunities,
                                                            )}
                                                        </td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    )}
                                </>
                            )}
                        </Panel>
                    )}
                </div>
            </div>
            {sharing && (
                <EnquiryLinkDialog
                    endpoint={base + '/' + sharing.id + '/enquiry-link'}
                    name={sharing.name}
                    onClose={() => setSharing(undefined)}
                />
            )}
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
