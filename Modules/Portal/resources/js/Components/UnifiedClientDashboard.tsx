import { Link } from '@inertiajs/react';
import {
    ArrowRight,
    CalendarDays,
    CheckCircle2,
    ClipboardCheck,
    Download,
    FileText,
    FolderKanban,
    GraduationCap,
    LifeBuoy,
    ShoppingBag,
    UserRound,
    Video,
} from 'lucide-react';
import { Panel } from '@/components/design-system/Panel';
import { LearningArtwork } from '@/components/design-system/LearningArtwork';
import { useT } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import type { Summary } from './ClientShell';
import { ProductCover } from '@/pages/site/components/ProductCover';
import { useMediaSlots } from '@/lib/media-slots';
import '@styles/site/catalogue.css';
import '@Modules/Portal/resources/css/unified-dashboard.css';

type Project = Summary & {
    url: string;
    pending: number;
    canApprove: boolean;
    openTickets: number;
    decisions: { title: string; url: string }[];
};
type CurrentLearning = {
    id: number;
    title: string;
    locale: string;
    mode: string;
    state: string;
    grantId: number | null;
    courseNodeId: number;
    lessonCount: number | null;
    completedLessons: number | null;
    coverUrl: string | null;
};
export type PortalHighlights = {
    project: {
        summary: Project;
        coverUrl: string | null;
        files: {
            id: number;
            title: string;
            status: string;
            url: string;
            native: boolean;
            created: string;
        }[];
    } | null;
    learning: CurrentLearning | null;
    nextSession: {
        title: string;
        date: string;
        course: string | null;
        timezone: string;
        startUtc: string;
        endUtc: string;
        mode: string;
        href: string;
        icsHref: string | null;
    } | null;
    latestOrder: {
        reference: string;
        title: string;
        image: string | null;
        icon: string;
        fulfilment: string;
        acceptedOn: string;
        url: string;
        downloadAvailable: boolean;
        downloadUrl: string | null;
        edition: string | null;
    } | null;
    support: {
        id: number;
        title: string;
        status: string;
        at: string;
        url: string;
    } | null;
};

export function UnifiedClientDashboard({
    highlights,
    firstName,
    projectCount,
    learningCount,
    ordersUrl,
}: {
    highlights: PortalHighlights;
    firstName: string;
    projectCount: number;
    learningCount: number;
    ordersUrl?: string | null;
}) {
    const { t } = useT(),
        f = useFormat();
    useMediaSlots();
    const p = highlights.project,
        l = highlights.learning,
        s = highlights.nextSession,
        o = highlights.latestOrder,
        support = highlights.support;
    const action =
        p && p.summary.pending > 0
            ? {
                  title: t('Review changes for :name', {
                      name: p.summary.name,
                  }),
                  href: p.summary.url + '?view=files&filter=pending',
                  label: t('Review now'),
              }
            : s
              ? { title: s.title, href: s.href, label: t('View session') }
              : l?.grantId
                ? {
                      title: l.title,
                      href: '/portal/learning/' + l.grantId,
                      label: t('Continue learning'),
                  }
                : o
                  ? {
                        title: o.title,
                        href:
                            o.downloadAvailable && o.downloadUrl
                                ? o.downloadUrl
                                : o.url,
                        label: t(
                            o.downloadAvailable
                                ? 'Open download'
                                : 'View order',
                        ),
                    }
                  : p
                    ? {
                          title: p.summary.name,
                          href: p.summary.url,
                          label: t('View project'),
                      }
                    : null;
    const dateSession = (s: NonNullable<PortalHighlights['nextSession']>) =>
        new Intl.DateTimeFormat(f.locale, {
            timeStyle: 'short',
            timeZone: s.timezone,
        }).format(new Date(s.startUtc)) +
        ' – ' +
        new Intl.DateTimeFormat(f.locale, {
            timeStyle: 'short',
            timeZone: s.timezone,
        }).format(new Date(s.endUtc)) +
        ' · ' +
        s.timezone;
    const badge = (text: string, good = false) => (
        <span className={'unified-badge' + (good ? ' good' : '')}>{text}</span>
    );
    const link = (href: string, label: string) => (
        <Link className="unified-link" href={href}>
            {label}
            <ArrowRight size={14} />
        </Link>
    );
    return (
        <main className="unified-portal">
            <Panel className="unified-welcome">
                <div className="unified-welcome-person">
                    <span className="v-icon-tile tone-warning">
                        <UserRound size={27} />
                    </span>
                    <div>
                        <h1>{t('Welcome, :name', { name: firstName })}</h1>
                        <p>
                            {t(
                                'Your projects, learning and orders in one place.',
                            )}
                        </p>
                    </div>
                </div>
                {action && (
                    <div className="unified-next-action">
                        <span className="v-icon-tile tone-warning">
                            <ClipboardCheck size={24} />
                        </span>
                        <div>
                            <strong>{t('Next action')}</strong>
                            <small>{action.title}</small>
                        </div>
                        <Link
                            className="v-button v-primary v-size-sm"
                            href={action.href}
                        >
                            {action.label}
                            <ArrowRight size={15} />
                        </Link>
                    </div>
                )}
            </Panel>
            <div className="unified-grid">
                <div className="unified-primary">
                    <Panel
                        title={
                            <>
                                <span className="v-icon-tile tone-violet">
                                    <FolderKanban size={19} />
                                </span>
                                {t('Active project')}
                            </>
                        }
                        actions={
                            projectCount > 0
                                ? link(
                                      '/portal?view=projects',
                                      t('All projects'),
                                  )
                                : undefined
                        }
                        className="unified-card"
                    >
                        {p ? (
                            <>
                                <div
                                    className="unified-content"
                                    data-cover={Boolean(p.coverUrl)}
                                >
                                    <LearningArtwork
                                        url={p.coverUrl}
                                        icon={FolderKanban}
                                    />
                                    <div className="unified-content-info">
                                        <div className="unified-heading">
                                            <h2>{p.summary.name}</h2>
                                            {badge(
                                                p.summary.pending > 0
                                                    ? t('Review pending')
                                                    : t(p.summary.stage),
                                            )}
                                        </div>
                                        <small>
                                            {p.summary.code} ·{' '}
                                            {p.summary.client}
                                        </small>
                                        {p.summary.pending > 0 && (
                                            <p>
                                                {t(
                                                    'Shared work is ready for your review.',
                                                )}
                                            </p>
                                        )}
                                        <div className="unified-files">
                                            {p.files.map((file) =>
                                                file.native ? (
                                                    <a
                                                        key={file.id}
                                                        href={file.url}
                                                    >
                                                        <FileText size={17} />
                                                        <span>
                                                            {file.title}
                                                        </span>
                                                        <Download size={15} />
                                                    </a>
                                                ) : (
                                                    <Link
                                                        key={file.id}
                                                        href={file.url}
                                                    >
                                                        <FileText size={17} />
                                                        <span>
                                                            {file.title}
                                                        </span>
                                                        <ArrowRight size={15} />
                                                    </Link>
                                                ),
                                            )}
                                        </div>
                                    </div>
                                </div>
                                <div className="unified-card-foot">
                                    <span>{t('Progress')}</span>
                                    {p.summary.tasksTotal > 0 ? (
                                        <>
                                            <progress
                                                max={p.summary.tasksTotal}
                                                value={p.summary.tasksDone}
                                                aria-label={t('Progress')}
                                            />
                                            <strong>
                                                {Math.round(
                                                    (p.summary.tasksDone /
                                                        p.summary.tasksTotal) *
                                                        100,
                                                )}
                                                %
                                            </strong>
                                        </>
                                    ) : (
                                        <small>{t('No tasks tracked')}</small>
                                    )}
                                    <span className="unified-spacer" />
                                    {link(p.summary.url, t('View project'))}
                                </div>
                            </>
                        ) : (
                            <div className="unified-empty">
                                <FolderKanban size={28} />
                                <p>{t('No active project yet.')}</p>
                            </div>
                        )}
                    </Panel>
                    <Panel
                        className="unified-card"
                        title={
                            <>
                                <span className="v-icon-tile tone-success">
                                    <GraduationCap size={19} />
                                </span>
                                {t('Current learning')}
                            </>
                        }
                        actions={
                            learningCount > 0
                                ? link('/portal/learning', t('My learning'))
                                : undefined
                        }
                    >
                        {l ? (
                            <div
                                className="unified-content"
                                data-cover={Boolean(l.coverUrl)}
                            >
                                <LearningArtwork url={l.coverUrl} />
                                <div className="unified-content-info">
                                    <div className="unified-heading">
                                        <h2>{l.title}</h2>
                                        {badge(
                                            l.state === 'payment_check'
                                                ? t('Access checked on opening')
                                                : t('In progress'),
                                            l.state === 'active',
                                        )}
                                    </div>
                                    <small>
                                        {t(
                                            l.mode === 'cohort'
                                                ? 'Cohort learning'
                                                : 'Self-paced learning',
                                        )}{' '}
                                        · {l.locale.toUpperCase()}
                                    </small>
                                    {l.completedLessons !== null &&
                                        l.lessonCount !== null &&
                                        l.lessonCount > 0 && (
                                            <>
                                                <p>
                                                    {t(
                                                        'Continue at your own pace.',
                                                    )}
                                                </p>
                                                <div className="unified-card-foot">
                                                    <progress
                                                        max={l.lessonCount}
                                                        value={
                                                            l.completedLessons
                                                        }
                                                        aria-label={t(
                                                            'Lessons completed',
                                                        )}
                                                    />
                                                    <strong>
                                                        {l.completedLessons} /{' '}
                                                        {l.lessonCount}
                                                    </strong>
                                                </div>
                                            </>
                                        )}
                                    <div className="unified-actions">
                                        <Link
                                            className="v-button v-primary v-size-sm"
                                            href={
                                                '/portal/learning/' + l.grantId
                                            }
                                        >
                                            {t('Continue learning')}
                                            <ArrowRight size={15} />
                                        </Link>
                                        {l.grantId &&
                                            link(
                                                '/portal/learning/' +
                                                    l.grantId +
                                                    '?node=' +
                                                    l.courseNodeId,
                                                t('Course details'),
                                            )}
                                    </div>
                                </div>
                            </div>
                        ) : (
                            <div className="unified-empty">
                                <GraduationCap size={30} />
                                <p>{t('No current learning')}</p>
                                {learningCount > 0 &&
                                    link('/portal/learning', t('My learning'))}
                            </div>
                        )}
                    </Panel>
                </div>
                <aside className="unified-secondary">
                    <Panel
                        className="unified-card"
                        title={
                            <>
                                <span className="v-icon-tile tone-info">
                                    <CalendarDays size={19} />
                                </span>
                                {t('Upcoming live session')}
                            </>
                        }
                    >
                        {s ? (
                            <>
                                <div className="unified-session">
                                    <div className="unified-day">
                                        <small>
                                            {new Intl.DateTimeFormat(f.locale, {
                                                weekday: 'short',
                                                timeZone: 'UTC',
                                            }).format(
                                                new Date(s.date + 'T12:00:00Z'),
                                            )}
                                        </small>
                                        <strong>
                                            {Number(s.date.slice(8, 10))}
                                        </strong>
                                        <small>
                                            {new Intl.DateTimeFormat(f.locale, {
                                                month: 'short',
                                                timeZone: 'UTC',
                                            }).format(
                                                new Date(s.date + 'T12:00:00Z'),
                                            )}
                                        </small>
                                    </div>
                                    <div>
                                        <h2>{s.title}</h2>
                                        <small>
                                            <CalendarDays size={13} />
                                            {dateSession(s)}
                                        </small>
                                        <small>
                                            <Video size={14} />
                                            {t(
                                                s.mode === 'online'
                                                    ? 'Online session'
                                                    : 'In-person session',
                                            )}
                                        </small>
                                    </div>
                                </div>
                                <div className="unified-card-foot">
                                    {s.icsHref && (
                                        <a
                                            className="unified-link"
                                            href={s.icsHref}
                                            title={t(
                                                'Downloaded calendar events do not update automatically.',
                                            )}
                                        >
                                            <Download size={15} />
                                            {t('Add to calendar')}
                                        </a>
                                    )}
                                    <span className="unified-spacer" />
                                    {link(s.href, t('View details'))}
                                </div>
                            </>
                        ) : (
                            <div className="unified-empty">
                                <CalendarDays size={24} />
                                <p>{t('No upcoming sessions')}</p>
                            </div>
                        )}
                    </Panel>
                    <Panel
                        className="unified-card"
                        title={
                            <>
                                <span className="v-icon-tile tone-warning">
                                    <ShoppingBag size={19} />
                                </span>
                                {t('Latest order')}
                            </>
                        }
                        actions={
                            ordersUrl
                                ? link(ordersUrl, t('All orders'))
                                : undefined
                        }
                    >
                        {o ? (
                            <div className="unified-content unified-order">
                                <ProductCover image={o.image} icon={o.icon} />
                                <div className="unified-content-info">
                                    <h2>{o.title}</h2>
                                    <small>
                                        {o.reference}
                                        {o.edition ? ' · ' + o.edition : ''}
                                    </small>
                                    {badge(
                                        t(
                                            o.downloadAvailable
                                                ? 'Ready to download'
                                                : 'Order accepted',
                                        ),
                                        o.downloadAvailable,
                                    )}
                                    <div className="unified-actions">
                                        {o.downloadAvailable &&
                                            o.downloadUrl && (
                                                <Link
                                                    className="v-button v-primary v-size-sm"
                                                    href={o.downloadUrl}
                                                >
                                                    <Download size={15} />
                                                    {t('Open download')}
                                                </Link>
                                            )}
                                        {link(o.url, t('View order'))}
                                    </div>
                                </div>
                            </div>
                        ) : (
                            <div className="unified-empty">
                                <ShoppingBag size={24} />
                                <p>{t('No accepted orders')}</p>
                            </div>
                        )}
                    </Panel>
                    <Panel
                        className="unified-card"
                        title={
                            <>
                                <span className="v-icon-tile tone-violet">
                                    <LifeBuoy size={19} />
                                </span>
                                {t('Support conversation')}
                            </>
                        }
                        actions={
                            p
                                ? link(
                                      p.summary.url + '?view=support',
                                      t('All conversations'),
                                  )
                                : undefined
                        }
                    >
                        {support ? (
                            <Link
                                className="unified-support"
                                href={support.url}
                            >
                                <span className="v-icon-tile tone-warning">
                                    <LifeBuoy size={17} />
                                </span>
                                <span>
                                    <strong>{support.title}</strong>
                                    <small>
                                        {t(support.status)} ·{' '}
                                        {f.dateTime(support.at)}
                                    </small>
                                </span>
                                <ArrowRight size={15} />
                            </Link>
                        ) : (
                            <div className="unified-empty">
                                <CheckCircle2 size={24} />
                                <p>{t('No support requests')}</p>
                                {p &&
                                    link(
                                        p.summary.url + '?view=support',
                                        t('Support'),
                                    )}
                            </div>
                        )}
                    </Panel>
                </aside>
            </div>
        </main>
    );
}
