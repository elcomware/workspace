import { Link, router } from '@inertiajs/react';
import {
    Award,
    ArrowRight,
    BookOpen,
    CalendarDays,
    CheckCircle2,
    ClipboardList,
    Clock3,
    GraduationCap,
    PlayCircle,
    Search,
    Video,
    FileText,
} from 'lucide-react';
import { useState } from 'react';
import { ClientShell } from '../../Components/ClientShell';
import { Button } from '@/components/design-system/Button';
import { Panel } from '@/components/design-system/Panel';
import { TabList } from '@/components/design-system/TabList';
import { Combobox } from '@/components/design-system/Controls';
import { LearningArtwork } from '@/components/design-system/LearningArtwork';
import { useT, msg } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import '@Modules/Portal/resources/css/learning-player.css';
import '@Modules/Portal/resources/css/learner-library.css';

type LearningRow = {
    id: number;
    title: string;
    locale: string;
    mode: 'self_paced' | 'cohort';
    state: string;
    grantId: number | null;
    courseNodeId: number;
    coverUrl: string | null;
    transcriptGrantId: number | null;
    registrationKey: string;
    lessonCount: number | null;
    completedLessons: number | null;
    startsAt: string | null;
    endsAt: string | null;
    completionRecordId: number | null;
    completionAt: string | null;
    lastActivity: string | null;
    description?: string;
    certificateUrl?: string;
    certificateBytes?: number;
};
type Entry = {
    title: string;
    course: string | null;
    date: string;
    kind: string;
    startUtc: string | null;
    endUtc: string | null;
    deadlineUtc?: string | null;
    timezone: string;
    href: string | null;
    mode: string | null;
    icsHref: string | null;
};
type Filter = 'current' | 'completed' | 'all';
type Learning = {
    rows: LearningRow[];
    total: number;
    page: number;
    lastPage: number;
    filters: { filter: Filter; search: string; locale: string; sort: string };
    locales: string[];
    summary: {
        inProgress: number;
        completed: number;
        upcoming: number;
        truncated?: boolean;
        timezone?: string;
    };
    featured: LearningRow | null;
    completed: LearningRow | null;
    expired: LearningRow | null;
    nextSession: Entry | null;
    nextDeadline: Entry | null;
    nextLesson: { title: string; nodeId: number } | null;
    results: {
        released: number;
        passed: number;
        latestScore: number | null;
        releasedAt: string | null;
    } | null;
};
type Props = {
    learning: Learning;
    projects: { url: string; name: string }[];
    commerceOrdersUrl: string | null;
};
const states: Record<string, string> = {
    requested: msg('Awaiting approval'),
    approved: msg('Approved'),
    rejected: msg('Rejected'),
    active: msg('In progress'),
    suspended: msg('Suspended'),
    revoked: msg('Revoked'),
    expired: msg('Expired'),
    not_started: msg('Not started'),
    payment_check: msg('Access checked on opening'),
};
const dateAt = (value: string, locale: string, zone: string) =>
    new Intl.DateTimeFormat(locale, {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone: zone,
    }).format(new Date(value));
export default function LearningHome({
    learning,
    projects,
    commerceOrdersUrl,
}: Props) {
    const { t } = useT(),
        f = useFormat(),
        [search, setSearch] = useState(learning.filters.search);
    const filters = learning.filters;
    const visit = (changes: Partial<typeof filters> = {}, page = 1) =>
        router.get(
            '/portal/learning',
            { ...filters, search, ...changes, page },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    const names = new Intl.DisplayNames([f.locale], { type: 'language' });
    const language = (locale: string) => {
        try {
            return names.of(locale) ?? locale.toUpperCase();
        } catch {
            return locale.toUpperCase();
        }
    };
    const badge = (row: LearningRow) => (
        <span
            className={
                'learner-badge ' +
                (row.completionRecordId !== null || row.state === 'active'
                    ? 'good'
                    : row.state === 'expired'
                      ? 'muted'
                      : '')
            }
        >
            {t(
                row.completionRecordId !== null
                    ? 'Completed'
                    : (states[row.state] ?? 'Registration'),
            )}
        </span>
    );
    const nextLink = (href: string, label: string) => (
        <Link href={href} className="learner-library-link">
            {label}
            <ArrowRight size={14} />
        </Link>
    );
    const courseUrl = (row: LearningRow) => '/portal/learning/' + row.grantId;
    const outline = (row: LearningRow) =>
        courseUrl(row) + '?node=' + row.courseNodeId;
    const progress = (row: LearningRow) =>
        row.lessonCount !== null &&
        row.lessonCount > 0 &&
        row.completedLessons !== null ? (
            <div className="learner-library-progress">
                <progress
                    max={row.lessonCount}
                    value={row.completedLessons}
                    aria-label={t('Lessons completed')}
                />
                <small>
                    {row.completedLessons} / {row.lessonCount}{' '}
                    {t('Lessons completed')}
                </small>
            </div>
        ) : null;
    const mode = (row: LearningRow) =>
        t(row.mode === 'cohort' ? 'Cohort learning' : 'Self-paced learning');
    const result = (row: LearningRow) =>
        row.completionRecordId !== null
            ? '/portal/learning/records/' + row.completionRecordId
            : row.transcriptGrantId !== null
              ? '/portal/learning/' + row.transcriptGrantId + '/transcript'
              : '/portal/learning/register/' + row.registrationKey;
    const hero = filters.filter === 'current' ? learning.featured : null;
    const rows = learning.rows.filter((row) => row.id !== hero?.id);
    const session = learning.nextSession,
        deadline = learning.nextDeadline;
    return (
        <ClientShell
            title={t('My learning')}
            projects={projects}
            commerceOrdersUrl={commerceOrdersUrl}
            learningUrl="/portal/learning"
        >
            <div className="client-learning-workspace learner-library">
                <Panel className="learner-library-heading">
                    <div className="learner-library-title">
                        <span className="v-icon-tile tone-violet">
                            <GraduationCap size={26} />
                        </span>
                        <div>
                            <h1>{t('My learning')}</h1>
                            <p>
                                {t(
                                    'Your courses, progress and upcoming learning activities.',
                                )}
                            </p>
                        </div>
                    </div>
                    <div className="learner-library-summary">
                        {[
                            {
                                name: t('In progress'),
                                value: learning.summary.inProgress,
                                Icon: BookOpen,
                                tone: 'success',
                            },
                            {
                                name: t('Completed'),
                                value: learning.summary.completed,
                                Icon: Award,
                                tone: 'warning',
                            },
                            {
                                name: t('Upcoming sessions'),
                                value: learning.summary.upcoming,
                                Icon: CalendarDays,
                                tone: 'info',
                            },
                        ].map(({ name, value, Icon, tone }) => (
                            <span className="learner-library-stat" key={name}>
                                <span className={'v-icon-tile tone-' + tone}>
                                    <Icon size={21} />
                                </span>
                                <span>
                                    <strong>
                                        {f.number(value)}
                                        {name === t('Upcoming sessions') &&
                                        learning.summary.truncated
                                            ? '+'
                                            : ''}
                                    </strong>
                                    <small>{name}</small>
                                </span>
                            </span>
                        ))}
                    </div>
                </Panel>
                <div className="learner-library-grid">
                    <section className="learner-library-main ew-tab-frame">
                        <div className="learner-library-filters">
                            <TabList
                                id="my-learning-filters"
                                label={t('My learning')}
                                attached
                                value={filters.filter}
                                onChange={(filter) => visit({ filter })}
                                items={[
                                    {
                                        id: 'current',
                                        label: t('Current'),
                                        panelId: 'my-learning-current',
                                    },
                                    {
                                        id: 'completed',
                                        label: t('Completed'),
                                        panelId: 'my-learning-completed',
                                    },
                                    {
                                        id: 'all',
                                        label: t('All'),
                                        panelId: 'my-learning-all',
                                    },
                                ]}
                            />
                            <Combobox
                                label={t('Content language')}
                                options={[
                                    { value: 'all', label: t('All languages') },
                                    ...learning.locales.map((locale) => ({
                                        value: locale,
                                        label: language(locale),
                                    })),
                                ]}
                                value={filters.locale}
                                onChange={(locale) => visit({ locale })}
                            />
                            <div
                                className="learner-library-search"
                                role="search"
                            >
                                <Search size={16} />
                                <input
                                    aria-label={t('Search my learning')}
                                    placeholder={t('Search my learning')}
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    onKeyDown={(e) => {
                                        if (e.key === 'Enter') visit();
                                    }}
                                />
                                <Button
                                    variant="icon"
                                    aria-label={t('Search')}
                                    onClick={() => visit()}
                                >
                                    <ArrowRight size={15} />
                                </Button>
                            </div>
                        </div>
                        <div
                            role="tabpanel"
                            id={'my-learning-' + filters.filter}
                            aria-labelledby={
                                'my-learning-filters-tab-' + filters.filter
                            }
                            className="ew-tab-panel learner-library-panel"
                        >
                            {hero && (
                                <Panel
                                    className="learner-library-hero"
                                    title={
                                        <>
                                            <span className="v-icon-tile tone-success">
                                                <PlayCircle size={22} />
                                            </span>
                                            {t('Continue learning')}
                                        </>
                                    }
                                    actions={
                                        hero.grantId
                                            ? nextLink(
                                                  outline(hero),
                                                  t('Course outline'),
                                              )
                                            : undefined
                                    }
                                >
                                    <div className="learner-library-hero-content">
                                        <LearningArtwork url={hero.coverUrl} />
                                        <div>
                                            <div className="learner-library-course-heading">
                                                <h2>{hero.title}</h2>
                                                {badge(hero)}
                                            </div>
                                            <small>
                                                {mode(hero)} ·{' '}
                                                {hero.lessonCount !== null
                                                    ? hero.lessonCount +
                                                      ' ' +
                                                      t('Lessons')
                                                    : language(hero.locale)}
                                            </small>
                                            {hero.description && (
                                                <p>{hero.description}</p>
                                            )}
                                            {progress(hero)}
                                            <div className="learner-library-hero-next">
                                                {learning.nextLesson && (
                                                    <div>
                                                        <small>
                                                            <PlayCircle
                                                                size={15}
                                                            />
                                                            {t('Next lesson')}
                                                        </small>
                                                        <strong>
                                                            {
                                                                learning
                                                                    .nextLesson
                                                                    .title
                                                            }
                                                        </strong>
                                                    </div>
                                                )}
                                                <Link
                                                    className="v-button v-primary v-size-sm"
                                                    href={courseUrl(hero)}
                                                >
                                                    {t('Continue learning')}
                                                    <ArrowRight size={15} />
                                                </Link>
                                            </div>
                                        </div>
                                    </div>
                                </Panel>
                            )}
                            <Panel
                                className="learner-library-course-list"
                                title={
                                    <>
                                        <span className="v-icon-tile tone-violet">
                                            <BookOpen size={19} />
                                        </span>
                                        {t('Your courses')} · {learning.total}
                                    </>
                                }
                                actions={
                                    <Combobox
                                        label={t('Sort')}
                                        value={filters.sort}
                                        options={[
                                            {
                                                value: 'recent',
                                                label: t('Recent activity'),
                                            },
                                            { value: 'name', label: t('Name') },
                                            {
                                                value: 'enrolment',
                                                label: t('Recent enrolment'),
                                            },
                                        ]}
                                        onChange={(sort) => visit({ sort })}
                                    />
                                }
                            >
                                {rows.map((row) => (
                                    <article
                                        className="learner-library-row"
                                        key={row.id}
                                    >
                                        <LearningArtwork url={row.coverUrl} />
                                        <div className="learner-library-row-text">
                                            <div className="learner-library-course-heading">
                                                <h3>{row.title}</h3>
                                                {badge(row)}
                                            </div>
                                            <small>
                                                {mode(row)} ·{' '}
                                                {language(row.locale)}
                                                {row.startsAt &&
                                                    ' · ' +
                                                        f.date(
                                                            row.startsAt.slice(
                                                                0,
                                                                10,
                                                            ),
                                                        )}
                                            </small>
                                            {progress(row)}
                                        </div>
                                        <div className="learner-library-row-actions">
                                            {row.grantId !== null &&
                                            row.completionRecordId === null ? (
                                                <>
                                                    {nextLink(
                                                        outline(row),
                                                        t('Course outline'),
                                                    )}
                                                    <Link
                                                        className="v-button v-primary v-size-sm"
                                                        href={courseUrl(row)}
                                                    >
                                                        {t(
                                                            row.completedLessons ===
                                                                0
                                                                ? 'Start course'
                                                                : 'Continue',
                                                        )}
                                                        <ArrowRight size={14} />
                                                    </Link>
                                                </>
                                            ) : (
                                                <>
                                                    {nextLink(
                                                        result(row),
                                                        row.completionRecordId !==
                                                            null
                                                            ? t('View record')
                                                            : row.transcriptGrantId !==
                                                                null
                                                              ? t('Transcript')
                                                              : t(
                                                                    'Registration details',
                                                                ),
                                                    )}
                                                    {row.grantId !== null &&
                                                        nextLink(
                                                            outline(row),
                                                            t('Course outline'),
                                                        )}
                                                </>
                                            )}
                                        </div>
                                    </article>
                                ))}
                                {!rows.length && (
                                    <p className="learner-library-muted">
                                        {hero && learning.rows.length > 0
                                            ? t(
                                                  'No other courses on this page.',
                                              )
                                            : t(
                                                  'No courses match these filters.',
                                              )}
                                    </p>
                                )}
                                {learning.lastPage > 1 && (
                                    <div className="learner-library-pagination">
                                        <small>
                                            {f.number(learning.total)}{' '}
                                            {t('Registrations')}
                                        </small>
                                        <Button
                                            size="sm"
                                            disabled={learning.page <= 1}
                                            onClick={() =>
                                                visit({}, learning.page - 1)
                                            }
                                        >
                                            {t('Previous')}
                                        </Button>
                                        <small>
                                            {learning.page} /{' '}
                                            {learning.lastPage}
                                        </small>
                                        <Button
                                            size="sm"
                                            disabled={
                                                learning.page >=
                                                learning.lastPage
                                            }
                                            onClick={() =>
                                                visit({}, learning.page + 1)
                                            }
                                        >
                                            {t('Next')}
                                        </Button>
                                    </div>
                                )}
                            </Panel>
                        </div>
                    </section>
                    <aside className="learner-library-aside">
                        <Panel
                            title={
                                <>
                                    <span className="v-icon-tile is-sm tone-info">
                                        <CalendarDays size={19} />
                                    </span>
                                    {t('My learning agenda')}
                                </>
                            }
                        >
                            {session ? (
                                <section className="learner-library-agenda">
                                    <small>
                                        <Video size={15} />
                                        {t('Live cohort session')}
                                    </small>
                                    <div className="learner-library-session">
                                        <div className="learner-library-date">
                                            <small>
                                                {new Intl.DateTimeFormat(
                                                    f.locale,
                                                    {
                                                        weekday: 'short',
                                                        timeZone: 'UTC',
                                                    },
                                                ).format(
                                                    new Date(
                                                        session.date +
                                                            'T12:00:00Z',
                                                    ),
                                                )}
                                            </small>
                                            <strong>
                                                {Number(
                                                    session.date.slice(8, 10),
                                                )}
                                            </strong>
                                            <small>
                                                {new Intl.DateTimeFormat(
                                                    f.locale,
                                                    {
                                                        month: 'short',
                                                        timeZone: 'UTC',
                                                    },
                                                ).format(
                                                    new Date(
                                                        session.date +
                                                            'T12:00:00Z',
                                                    ),
                                                )}
                                            </small>
                                        </div>
                                        <div>
                                            <strong>{session.title}</strong>
                                            <small>{session.course}</small>
                                            <small>
                                                {dateAt(
                                                    session.startUtc!,
                                                    f.locale,
                                                    session.timezone,
                                                )}
                                            </small>
                                        </div>
                                    </div>
                                    <div className="learner-library-aside-actions">
                                        {session.icsHref && (
                                            <a
                                                className="learner-library-link"
                                                href={session.icsHref}
                                                title={t(
                                                    'Downloaded calendar events do not update automatically.',
                                                )}
                                            >
                                                {t('Add to calendar')}
                                            </a>
                                        )}
                                        {session.href &&
                                            nextLink(
                                                session.href,
                                                t('View session'),
                                            )}
                                    </div>
                                </section>
                            ) : (
                                <p className="learner-library-muted">
                                    {t('No upcoming sessions')}
                                </p>
                            )}
                            {deadline && (
                                <section className="learner-library-agenda">
                                    <small>
                                        <ClipboardList size={15} />
                                        {t('Upcoming task')}
                                    </small>
                                    <strong>{deadline.title}</strong>
                                    <small>
                                        {deadline.deadlineUtc
                                            ? dateAt(
                                                  deadline.deadlineUtc,
                                                  f.locale,
                                                  learning.summary.timezone ??
                                                      'UTC',
                                              )
                                            : deadline.date}
                                    </small>
                                    {deadline.href &&
                                        nextLink(
                                            deadline.href,
                                            t('Open assessment'),
                                        )}
                                </section>
                            )}
                            {nextLink(
                                '/portal/learning/calendar',
                                t('Calendar'),
                            )}
                        </Panel>
                        <Panel
                            title={
                                <>
                                    <span className="v-icon-tile is-sm tone-info">
                                        <ClipboardList size={19} />
                                    </span>
                                    {t('Results')}
                                </>
                            }
                            actions={nextLink(
                                '/portal/learning/results',
                                t('Learning results'),
                            )}
                        >
                            {learning.results && learning.featured ? (
                                <>
                                    <strong>{learning.featured.title}</strong>
                                    {learning.results.released > 0 ? (
                                        <div className="learner-library-result">
                                            <span>
                                                <small>
                                                    {t('Latest released score')}
                                                </small>
                                                <strong>
                                                    {learning.results
                                                        .latestScore !== null
                                                        ? learning.results
                                                              .latestScore /
                                                              100 +
                                                          '%'
                                                        : '—'}
                                                </strong>
                                            </span>
                                            <span>
                                                <small>
                                                    {t('Released attempts')}
                                                </small>
                                                <strong>
                                                    {learning.results.released}
                                                </strong>
                                            </span>
                                            <span>
                                                <small>
                                                    {t('Passed attempts')}
                                                </small>
                                                <strong>
                                                    {learning.results.passed}
                                                </strong>
                                            </span>
                                        </div>
                                    ) : (
                                        <p className="learner-library-muted">
                                            {t('No released results')}
                                        </p>
                                    )}
                                    {learning.featured.transcriptGrantId &&
                                        nextLink(
                                            '/portal/learning/' +
                                                learning.featured
                                                    .transcriptGrantId +
                                                '/transcript',
                                            t('View detailed results'),
                                        )}
                                </>
                            ) : (
                                <p className="learner-library-muted">
                                    {t('No released results')}
                                </p>
                            )}
                        </Panel>
                        <Panel
                            title={
                                <>
                                    <span className="v-icon-tile is-sm tone-success">
                                        <CheckCircle2 size={19} />
                                    </span>
                                    {t('Completed')}
                                </>
                            }
                        >
                            {learning.completed ? (
                                <div className="learner-library-aside-course">
                                    <LearningArtwork
                                        url={learning.completed.coverUrl}
                                        icon={Award}
                                    />
                                    <span>
                                        <strong>
                                            {learning.completed.title}
                                        </strong>
                                        <small>
                                            {learning.completed.completionAt &&
                                                f.date(
                                                    learning.completed.completionAt.slice(
                                                        0,
                                                        10,
                                                    ),
                                                )}
                                        </small>
                                        {learning.completed.certificateUrl && (
                                            <a
                                                className="learner-library-link"
                                                href={
                                                    learning.completed
                                                        .certificateUrl
                                                }
                                            >
                                                <Award size={14} />
                                                {t('Download certificate')}
                                            </a>
                                        )}
                                        {nextLink(
                                            result(learning.completed),
                                            t('View record'),
                                        )}
                                    </span>
                                </div>
                            ) : (
                                <p className="learner-library-muted">
                                    {t('No recorded completions')}
                                </p>
                            )}
                        </Panel>
                        <Panel
                            title={
                                <>
                                    <span className="v-icon-tile is-sm tone-danger">
                                        <Clock3 size={19} />
                                    </span>
                                    {t('Expired')}
                                </>
                            }
                        >
                            {learning.expired ? (
                                <div className="learner-library-aside-course">
                                    <LearningArtwork icon={FileText} />
                                    <span>
                                        <strong>
                                            {learning.expired.title}
                                        </strong>
                                        <small>
                                            {learning.expired.endsAt &&
                                                f.date(
                                                    learning.expired.endsAt.slice(
                                                        0,
                                                        10,
                                                    ),
                                                )}{' '}
                                            · {t('Access expired')}
                                        </small>
                                        {nextLink(
                                            result(learning.expired),
                                            t('View record'),
                                        )}
                                    </span>
                                </div>
                            ) : (
                                <p className="learner-library-muted">
                                    {t('No expired access')}
                                </p>
                            )}
                        </Panel>
                    </aside>
                </div>
            </div>
        </ClientShell>
    );
}
