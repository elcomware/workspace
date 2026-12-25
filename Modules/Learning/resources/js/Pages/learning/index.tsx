import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import {
    ArrowRight,
    BookOpen,
    CalendarDays,
    ChartColumn,
    CheckCircle2,
    ChevronDown,
    ClipboardCheck,
    GraduationCap,
    Layers3,
    List,
    LayoutGrid,
    Search,
    UsersRound,
    Waypoints,
} from 'lucide-react';
import { useT } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import { Panel } from '@/components/design-system/Panel';
import { Button } from '@/components/design-system/Button';
import { TabList } from '@/components/design-system/TabList';
import { Combobox } from '@/components/design-system/Controls';
import { PersonAvatar } from '@/components/design-system/PersonAvatar';
import { LearningArtwork } from '@/components/design-system/LearningArtwork';
import { HelpTip } from '@/components/design-system/HelpTip';
import { NewNode } from '../../Components/NewNode';
import type { Organization } from '../../Components/types';
import '@Modules/Learning/resources/css/learning.css';
import '@Modules/Learning/resources/css/learning-overview.css';

type Programme = {
    id: number;
    kind: 'programme' | 'course';
    title: string | null;
    description: string;
    published: boolean;
    locales: string[];
    courses: number;
    enrolments: number;
    cohorts: number;
    progress: number | null;
    completionRate: number | null;
    coverUrl: string | null;
    path: { id: number; kind: string; title: string | null }[];
};
type Session = {
    id: number;
    title: string;
    course: string;
    offeringId: number;
    startsAt: string;
    endsAt: string;
    timezone: string;
    coverUrl: string | null;
};
type Overview = {
    roots: number;
    released: number;
    activeLearners: number;
    liveCohorts: number;
    awaitingReview: number;
    programmes: {
        rows: Programme[];
        total: number;
        page: number;
        lastPage: number;
    };
    nextSessions: Session[];
    marking: {
        id: number;
        state: string;
        submitted_at: string | null;
        title: string;
        name: string;
    }[];
    recent: {
        grant_id: number;
        learner_name: string;
        course_title: string;
        recorded_at: string;
    }[];
    search: string;
    kind: string;
    cohorts: string;
};
export default function Learning({
    organization,
    overview,
}: {
    organization: Organization;
    overview: Overview;
}) {
    const { t, tc } = useT(),
        f = useFormat(),
        base = '/work/' + organization.slug + '/learning';
    const [search, setSearch] = useState(overview.search),
        [layout, setLayout] = useState<'board' | 'list'>('board'),
        [tab, setTab] = useState<'programmes' | 'pathways'>('programmes'),
        [expanded, setExpanded] = useState<number[]>([]);
    const visit = (
        kind = overview.kind,
        cohorts = overview.cohorts,
        page = 1,
    ) =>
        router.get(
            base,
            { search, kind, cohorts, page },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    const toggle = (id: number) =>
        setExpanded((current) =>
            current.includes(id)
                ? current.filter((x) => x !== id)
                : [...current, id],
        );
    const cards = overview.programmes.rows;
    const date = (session: Session) =>
        new Intl.DateTimeFormat(f.locale, {
            dateStyle: 'medium',
            timeStyle: 'short',
            timeZone: session.timezone,
        }).format(new Date(session.startsAt)) +
        ' · ' +
        session.timezone;
    const sessionHref = (session: Session) =>
        base +
        '/sessions?offering=' +
        session.offeringId +
        '&session=' +
        session.id;
    const metrics = [
        {
            label: t('Active learners'),
            value: overview.activeLearners,
            icon: UsersRound,
            tone: 'success',
            href: base + '/records',
        },
        {
            label: t('Published curricula'),
            value: overview.released,
            icon: Layers3,
            tone: 'info',
            href: base + '/curriculum',
        },
        {
            label: t('Live cohorts'),
            value: overview.liveCohorts,
            icon: GraduationCap,
            tone: 'warning',
            href: base + '/offerings',
        },
        {
            label: t('Awaiting review'),
            value: overview.awaitingReview,
            icon: ClipboardCheck,
            tone: 'violet',
            href: base + '/marking',
        },
    ];
    return (
        <main
            data-workspace="delivery"
            className="learning-workspace op learning-desk"
        >
            <Head title={t('Learning')} />
            <div className="learning-toolbar learning-desk-toolbar">
                <span className="learning-spacer" />
                <div
                    className="learning-desk-switch"
                    role="group"
                    aria-label={t('View')}
                >
                    <Button
                        size="sm"
                        aria-pressed={layout === 'board'}
                        onClick={() => setLayout('board')}
                    >
                        <LayoutGrid size={15} />
                        {t('Board')}
                    </Button>
                    <Button
                        size="sm"
                        aria-pressed={layout === 'list'}
                        onClick={() => setLayout('list')}
                    >
                        <List size={15} />
                        {t('List')}
                    </Button>
                </div>
                <Link
                    className="v-button v-secondary v-size-sm"
                    href={base + '/records'}
                >
                    <ChartColumn size={15} />
                    {t('Learner records')}
                </Link>
                <NewNode
                    base={base}
                    locale={usePage().props.locale}
                    kind="course"
                />
            </div>
            <div className="learning-desk-top">
                <div className="learning-desk-metrics">
                    {metrics.map(({ label, value, icon: Icon, tone, href }) => (
                        <Link key={label} href={href}>
                            <span className={'v-icon-tile tone-' + tone}>
                                <Icon size={22} />
                            </span>
                            <span>
                                <small>{label}</small>
                                <strong>{f.number(value)}</strong>
                            </span>
                        </Link>
                    ))}
                </div>
                <Panel className="learning-desk-next">
                    {overview.nextSessions[0] ? (
                        <Link
                            className="learning-desk-session"
                            href={sessionHref(overview.nextSessions[0])}
                        >
                            <div>
                                <small>
                                    <CalendarDays size={14} />
                                    {t('Next session')}
                                </small>
                                <strong>
                                    {overview.nextSessions[0].title}
                                </strong>
                                <span>{date(overview.nextSessions[0])}</span>
                            </div>
                            <LearningArtwork
                                url={overview.nextSessions[0].coverUrl}
                            />
                        </Link>
                    ) : (
                        <div className="learning-desk-empty">
                            <CalendarDays size={21} />
                            <span>
                                <strong>{t('Next session')}</strong>
                                <small>{t('No upcoming sessions')}</small>
                            </span>
                            <Link
                                className="learning-link"
                                href={base + '/sessions'}
                            >
                                {t('Schedule session')} <ArrowRight size={14} />
                            </Link>
                        </div>
                    )}
                </Panel>
            </div>
            <div className="learning-desk-filters" role="search">
                <div className="learning-desk-search">
                    <Search size={17} />
                    <input
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        onKeyDown={(e) => {
                            if (e.key === 'Enter') visit();
                        }}
                        placeholder={t('Search programmes and courses')}
                        aria-label={t('Search programmes and courses')}
                    />
                </div>
                <Button size="sm" onClick={() => visit()}>
                    {t('Search')}
                </Button>
                <Combobox
                    label={t('Curriculum type')}
                    value={overview.kind}
                    options={[
                        {
                            value: 'all',
                            label: t('All programmes and courses'),
                        },
                        { value: 'programme', label: t('Programmes') },
                        { value: 'course', label: t('Courses') },
                    ]}
                    onChange={(kind) => visit(kind)}
                />
                <Combobox
                    label={t('Cohorts')}
                    value={overview.cohorts}
                    options={[
                        { value: 'all', label: t('All cohorts') },
                        { value: 'live', label: t('Live cohorts') },
                        { value: 'none', label: t('No live cohort') },
                    ]}
                    onChange={(cohorts) => visit(overview.kind, cohorts)}
                />
                <span className="learning-spacer" />
                <Button
                    size="sm"
                    onClick={() =>
                        setExpanded(
                            expanded.length ? [] : cards.map((c) => c.id),
                        )
                    }
                >
                    {expanded.length ? t('Collapse all') : t('Expand all')}
                </Button>
            </div>
            <div className="learning-desk-middle">
                <section className="ew-tab-frame learning-desk-programmes">
                    <TabList
                        id="learning-overview-tabs"
                        label={t('Learning')}
                        attached
                        value={tab}
                        onChange={setTab}
                        items={[
                            {
                                id: 'programmes',
                                label:
                                    t('Programmes & courses') +
                                    ' · ' +
                                    overview.programmes.total,
                                icon: Layers3,
                                panelId: 'learning-overview-programmes',
                            },
                            {
                                id: 'pathways',
                                label: t('Learning pathways'),
                                icon: Waypoints,
                                panelId: 'learning-overview-pathways',
                            },
                        ]}
                    />
                    <div
                        className="ew-tab-panel learning-desk-cards"
                        role="tabpanel"
                        id={'learning-overview-' + tab}
                        aria-labelledby={'learning-overview-tabs-tab-' + tab}
                        data-layout={layout}
                    >
                        {cards.map((row) => {
                            const open =
                                tab === 'pathways' || expanded.includes(row.id);
                            return (
                                <article
                                    className="learning-desk-card"
                                    key={row.id}
                                >
                                    <LearningArtwork url={row.coverUrl} />
                                    <div className="learning-desk-card-main">
                                        <Link
                                            href={
                                                base +
                                                '/curriculum?root=' +
                                                row.id
                                            }
                                            className="learning-desk-card-title"
                                        >
                                            <span
                                                className={
                                                    'v-icon-tile is-sm tone-' +
                                                    (row.kind === 'programme'
                                                        ? 'success'
                                                        : 'info')
                                                }
                                            >
                                                <BookOpen size={17} />
                                            </span>
                                            <span>
                                                <strong>
                                                    {row.title ?? t('Untitled')}
                                                </strong>
                                                <small>
                                                    {t(
                                                        row.kind === 'programme'
                                                            ? 'Programme'
                                                            : 'Course',
                                                    )}{' '}
                                                    ·{' '}
                                                    {tc(
                                                        ':count course|:count courses',
                                                        row.courses,
                                                    )}
                                                </small>
                                            </span>
                                        </Link>
                                        <p>
                                            {row.description ||
                                                t(
                                                    row.published
                                                        ? 'Published curriculum'
                                                        : 'Draft curriculum',
                                                )}
                                        </p>
                                        <div className="learning-desk-locales">
                                            {row.locales.map((locale) => (
                                                <span key={locale}>
                                                    {locale.toUpperCase()}
                                                </span>
                                            ))}
                                            {!row.published && (
                                                <span>{t('Draft')}</span>
                                            )}
                                        </div>
                                    </div>
                                    <div className="learning-desk-card-progress">
                                        <small>{t('Progress')}</small>
                                        <div className="learning-desk-progress">
                                            {row.progress !== null ? (
                                                <progress
                                                    aria-label={t('Progress')}
                                                    value={row.progress}
                                                    max={100}
                                                />
                                            ) : (
                                                <span className="learning-desk-progress-unavailable" />
                                            )}
                                            <strong>
                                                {row.progress === null
                                                    ? '—'
                                                    : row.progress + '%'}
                                            </strong>
                                        </div>
                                        <small>
                                            <UsersRound size={14} />
                                            {tc(
                                                ':count enrolment|:count enrolments',
                                                row.enrolments,
                                            )}
                                        </small>
                                        <small>
                                            <CalendarDays size={14} />
                                            {tc(
                                                ':count live cohort|:count live cohorts',
                                                row.cohorts,
                                            )}
                                        </small>
                                    </div>
                                    <Button
                                        variant="icon"
                                        className="learning-desk-expand"
                                        aria-label={t(
                                            open ? 'Collapse' : 'Expand',
                                        )}
                                        aria-expanded={open}
                                        onClick={() => toggle(row.id)}
                                        disabled={tab === 'pathways'}
                                    >
                                        <ChevronDown size={17} />
                                    </Button>
                                    {open && (
                                        <div className="learning-desk-path">
                                            {row.path.length ? (
                                                row.path.map((child, i) => (
                                                    <Link
                                                        key={child.id}
                                                        href={
                                                            base +
                                                            '/curriculum?root=' +
                                                            row.id +
                                                            '&node=' +
                                                            child.id
                                                        }
                                                    >
                                                        <span>{i + 1}</span>
                                                        {child.title ??
                                                            t('Untitled')}
                                                        <ArrowRight size={13} />
                                                    </Link>
                                                ))
                                            ) : (
                                                <small>
                                                    {t('No curriculum items')}
                                                </small>
                                            )}
                                        </div>
                                    )}
                                </article>
                            );
                        })}
                        {!cards.length && (
                            <div className="learning-desk-empty">
                                <BookOpen size={24} />
                                <span>
                                    {t('No programmes or courses found.')}
                                </span>
                            </div>
                        )}
                        {overview.programmes.lastPage > 1 && (
                            <div className="learning-desk-page">
                                <small>
                                    {f.number(overview.programmes.total)}{' '}
                                    {t('Programmes & courses')}
                                </small>
                                <Button
                                    size="sm"
                                    disabled={overview.programmes.page <= 1}
                                    onClick={() =>
                                        visit(
                                            overview.kind,
                                            overview.cohorts,
                                            overview.programmes.page - 1,
                                        )
                                    }
                                >
                                    {t('Previous')}
                                </Button>
                                <small>
                                    {overview.programmes.page} /{' '}
                                    {overview.programmes.lastPage}
                                </small>
                                <Button
                                    size="sm"
                                    disabled={
                                        overview.programmes.page >=
                                        overview.programmes.lastPage
                                    }
                                    onClick={() =>
                                        visit(
                                            overview.kind,
                                            overview.cohorts,
                                            overview.programmes.page + 1,
                                        )
                                    }
                                >
                                    {t('Next')}
                                </Button>
                            </div>
                        )}
                    </div>
                </section>
                <aside className="learning-desk-aside">
                    <Panel
                        title={
                            <>
                                <span className="v-icon-tile is-sm tone-warning">
                                    <ClipboardCheck size={15} />
                                </span>{' '}
                                {t('Grading queue')} · {overview.awaitingReview}
                            </>
                        }
                    >
                        {overview.marking.map((row) => (
                            <Link
                                key={row.id}
                                className="learning-desk-row"
                                href={base + '/marking?attempt=' + row.id}
                            >
                                <PersonAvatar name={row.name} size={30} />
                                <span>
                                    <strong>{row.name}</strong>
                                    <small>{row.title}</small>
                                </span>
                                <small className="learning-desk-badge">
                                    {t(
                                        row.state === 'pending_marking'
                                            ? 'Awaiting marking'
                                            : 'Ready to release',
                                    )}
                                </small>
                                <ArrowRight size={13} />
                            </Link>
                        ))}
                        {!overview.marking.length && (
                            <p className="learning-desk-muted">
                                {t('No assessments awaiting review')}
                            </p>
                        )}
                        <Link
                            className="learning-desk-footer-link"
                            href={base + '/marking'}
                        >
                            {t('View all')} <ArrowRight size={14} />
                        </Link>
                    </Panel>
                    <Panel
                        title={
                            <>
                                <span className="v-icon-tile is-sm tone-warning">
                                    <CalendarDays size={15} />
                                </span>{' '}
                                {t('Upcoming training')}
                            </>
                        }
                    >
                        {overview.nextSessions.slice(1).map((row) => (
                            <Link
                                key={row.id}
                                className="learning-desk-row"
                                href={sessionHref(row)}
                            >
                                <span className="v-icon-tile tone-success">
                                    <CalendarDays size={18} />
                                </span>
                                <span>
                                    <strong>{row.title}</strong>
                                    <small>{date(row)}</small>
                                </span>
                                <ArrowRight size={13} />
                            </Link>
                        ))}
                        {!overview.nextSessions.slice(1).length && (
                            <p className="learning-desk-muted">
                                {t('No additional sessions')}
                            </p>
                        )}
                        <Link
                            className="learning-desk-footer-link"
                            href={base + '/sessions'}
                        >
                            {t('View sessions')} <ArrowRight size={14} />
                        </Link>
                    </Panel>
                </aside>
            </div>
            <div className="learning-desk-bottom">
                <Panel
                    title={
                        <>
                            <span className="v-icon-tile is-sm tone-warning">
                                <ChartColumn size={15} />
                            </span>{' '}
                            {t('Course performance')} · {t('Completion rate')}{' '}
                            <HelpTip label={t('Completion rate')}>
                                {t(
                                    'Recorded completions divided by enrolments with a frozen completion policy for the programmes shown.',
                                )}
                            </HelpTip>
                        </>
                    }
                >
                    <div
                        className="learning-desk-chart"
                        aria-label={t('Completion rate')}
                    >
                        {cards
                            .filter((c) => c.completionRate !== null)
                            .slice(0, 5)
                            .map((row, i) => (
                                <Link
                                    key={row.id}
                                    href={base + '/curriculum?root=' + row.id}
                                    className="learning-desk-bar"
                                    aria-label={
                                        (row.title ?? t('Untitled')) +
                                        ' ' +
                                        row.completionRate +
                                        '%'
                                    }
                                >
                                    <div className="learning-desk-bar-axis">
                                        <div
                                            style={{
                                                height:
                                                    row.completionRate + '%',
                                                background:
                                                    'var(--chart-' +
                                                    ((i % 4) + 1) +
                                                    ')',
                                            }}
                                        >
                                            <strong>
                                                {row.completionRate}%
                                            </strong>
                                        </div>
                                    </div>
                                    <small>{row.title}</small>
                                </Link>
                            ))}
                        {!cards.some((c) => c.completionRate !== null) && (
                            <p className="learning-desk-muted">
                                {t('No completion measurements yet')}
                            </p>
                        )}
                    </div>
                </Panel>
                <Panel
                    title={
                        <>
                            <span className="v-icon-tile is-sm tone-warning">
                                <CheckCircle2 size={15} />
                            </span>{' '}
                            {t('Recent completions')} · {overview.recent.length}
                        </>
                    }
                >
                    {overview.recent.map((row) => (
                        <Link
                            className="learning-desk-row"
                            key={row.grant_id}
                            href={base + '/completions/' + row.grant_id}
                        >
                            <PersonAvatar name={row.learner_name} size={30} />
                            <span>
                                <strong>{row.learner_name}</strong>
                                <small>{row.course_title}</small>
                            </span>
                            <small>
                                {f.date(row.recorded_at.slice(0, 10))}
                            </small>
                            <span className="learning-desk-badge good">
                                {t('Completed')}
                            </span>
                        </Link>
                    ))}
                    {!overview.recent.length && (
                        <p className="learning-desk-muted">
                            {t('No recorded completions')}
                        </p>
                    )}
                </Panel>
            </div>
        </main>
    );
}
