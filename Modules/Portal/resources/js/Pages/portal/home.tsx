import { msg, useT } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import { Combobox } from '@/components/design-system/Controls';
import { Link, usePage } from '@inertiajs/react';
import {
    CalendarDays,
    ArrowLeft,
    Check,
    ChevronDown,
    ChevronRight,
    ChevronUp,
    CircleCheck,
    FileCheck2,
    FolderKanban,
    GraduationCap,
    LifeBuoy,
    ListChecks,
    MessageSquare,
    Plus,
    ShieldCheck,
    type LucideIcon,
} from 'lucide-react';
import { useId, useState } from 'react';
import { KpiTile, Ring, Segmented } from '@/components/design-system/charts';
import { HelpTip } from '@/components/design-system/HelpTip';
import { DashboardSwitch } from '@/pages/dashboard/layout';
import { ratio } from '@/pages/dashboard/types';
import {
    ClientShell,
    date,
    initials,
    type Summary,
} from '../../Components/ClientShell';
import '@/components/design-system/charts.css';
import {
    UnifiedClientDashboard,
    type PortalHighlights,
} from '../../Components/UnifiedClientDashboard';

type Shared = Summary & {
    url: string;
    organization: string;
    pending: number;
    decisions: { title: string; url: string }[];
    openTickets: number;
    canApprove: boolean;
    expires: string | null;
};

type Row = {
    key: string;
    p: Shared;
    kind: 'Reviews' | 'Support' | 'Delivery';
    title: string;
    detail: string;
    when: string;
    Icon: LucideIcon;
    href: string;
};

const stages = [
    msg('Discover'),
    msg('Develop'),
    msg('Deploy'),
    msg('Complete'),
];

function daysUntil(iso: string | null) {
    if (!iso) return null;
    const target = new Date(iso.slice(0, 10) + 'T12:00:00Z').getTime();
    return Math.round((target - Date.now()) / 86_400_000);
}

function Priorities({ rows: all }: { rows: Row[] }) {
    const { t } = useT();
    const formatter = useFormat();
    const [filter, setFilter] = useState('All');
    const [expanded, setExpanded] = useState(false);
    const kinds = [msg('Reviews'), msg('Support'), msg('Delivery')];
    const rows = all.filter((r) => filter === 'All' || r.kind === filter);
    const limit = 4;

    return (
        <section
            className="vz-card dpx"
            id="priorities"
            aria-labelledby="client-priorities"
        >
            <header className="vz-head">
                <div className="db-caption">
                    <h2 id="client-priorities">{t('Priorities')}</h2>
                    <HelpTip
                        label={t('About priorities')}
                        ariaLabel={t('About priorities')}
                    >
                        {t(
                            'Shared files awaiting feedback, open requests and upcoming delivery dates across your projects.',
                        )}
                    </HelpTip>
                </div>
                <time className="dpx-date">
                    <CalendarDays size={14} aria-hidden="true" />
                    {formatter.weekday(new Date()) +
                        ', ' +
                        formatter.dateShort(new Date())}
                </time>
            </header>
            <div className="dpx-scroll">
                <Segmented
                    label={t('Filter priorities')}
                    value={filter}
                    onChange={(id) => {
                        setFilter(id);
                        setExpanded(false);
                    }}
                    items={[
                        { id: 'All', label: t('All'), count: all.length },
                        ...kinds.map((k) => ({
                            id: k,
                            label: k === 'Reviews' ? t('For review') : t(k),
                            count: all.filter((r) => r.kind === k).length,
                            urgent:
                                k === 'Reviews' &&
                                all.some((r) => r.kind === k),
                        })),
                    ]}
                />
            </div>
            <div
                className="dpx-rows"
                aria-live="polite"
                data-expanded={expanded}
                key={filter}
            >
                {rows.slice(0, expanded ? undefined : limit).map((r) => (
                    <Link
                        key={r.key}
                        href={r.href}
                        className="dpx-item"
                        data-state={r.kind === 'Reviews' ? 'review' : 'open'}
                    >
                        <span className="dpx-icon">
                            <r.Icon size={16} aria-hidden="true" />
                        </span>
                        <span className="dpx-text">
                            <strong>{r.title}</strong>
                            <small>{r.detail}</small>
                        </span>
                        <small className="dpx-when">{r.when}</small>
                        <ChevronRight size={15} aria-hidden="true" />
                    </Link>
                ))}
                {!rows.length && (
                    <p className="dpx-empty">
                        <CircleCheck size={17} aria-hidden="true" />
                        {t('Nothing outstanding here.')}
                    </p>
                )}
            </div>
            {rows.length > limit && (
                <footer className="dpx-foot">
                    <button
                        type="button"
                        className="vz-link"
                        aria-expanded={expanded}
                        onClick={() => setExpanded(!expanded)}
                    >
                        {expanded ? (
                            <>
                                {t('Show less')} <ChevronUp size={14} />
                            </>
                        ) : (
                            <>
                                {t('Show all :count', {
                                    count: formatter.number(rows.length),
                                })}{' '}
                                <ChevronDown size={14} />
                            </>
                        )}
                    </button>
                </footer>
            )}
        </section>
    );
}

function Delivery({
    projects,
    query,
    setQuery,
}: {
    projects: Shared[];
    query: string;
    setQuery: (v: string) => void;
}) {
    const { t, tc } = useT();
    const formatter = useFormat();
    const visible = projects.filter((p) =>
        [p.code, p.name, p.client, p.organization]
            .join(' ')
            .toLowerCase()
            .includes(query.trim().toLowerCase()),
    );

    return (
        <section
            className="vz-card dpx cpx-delivery"
            id="delivery"
            aria-labelledby="client-delivery"
        >
            <header className="vz-head">
                <div className="db-caption">
                    <h2 id="client-delivery">{t('Project delivery')}</h2>
                    <HelpTip
                        label={t('About project delivery')}
                        ariaLabel={t('About project delivery')}
                    >
                        {t(
                            'Completion is the share of finished tasks in each project. Open a project to see its files, messages and invoices.',
                        )}
                    </HelpTip>
                </div>
                {projects.length > 1 && (
                    <input
                        type="search"
                        className="cpx-search"
                        aria-label={t('Search projects')}
                        placeholder={t('Search projects')}
                        value={query}
                        onChange={(e) => setQuery(e.target.value)}
                    />
                )}
            </header>
            <div className="dpx-rows">
                {visible.map((p) => {
                    const percent = ratio(p.tasksDone, p.tasksTotal);
                    return (
                        <Link
                            key={p.url}
                            href={p.url}
                            className="dpx-item cpx-project"
                            title={tc(
                                ':count task done|:count tasks done',
                                p.tasksDone,
                            )}
                        >
                            <span className="dpx-icon">
                                <FolderKanban size={16} aria-hidden="true" />
                            </span>
                            <span className="dpx-text">
                                <strong>{p.name}</strong>
                                <small>
                                    {p.code} · {p.client}
                                </small>
                            </span>
                            <span className="cpx-stage" data-phase={p.stage}>
                                {t(p.stage)}
                            </span>
                            <span className="cpx-pct">
                                <span className="cpx-bar" aria-hidden="true">
                                    <i style={{ width: percent + '%' }} />
                                </span>
                                {p.tasksTotal
                                    ? formatter.percent(percent / 100)
                                    : t('Planning')}
                            </span>
                            <ChevronRight size={15} aria-hidden="true" />
                        </Link>
                    );
                })}
                {!visible.length && (
                    <p className="dpx-empty">{t('No matching projects.')}</p>
                )}
            </div>
        </section>
    );
}

function DeliveryCard({ p }: { p: Shared }) {
    const { t, tc } = useT();
    const formatter = useFormat();
    const percent = ratio(p.tasksDone, p.tasksTotal);
    const current = stages.indexOf(p.stage);
    const left = daysUntil(p.due);

    return (
        <section className="vz-card cpx-card" aria-labelledby="client-progress">
            <header className="vz-head">
                <div className="db-caption">
                    <h2 id="client-progress">{t('Delivery')}</h2>
                    <HelpTip
                        label={t('About delivery progress')}
                        ariaLabel={t('About delivery progress')}
                    >
                        {t(
                            'Completed tasks as a share of the project’s total tasks, and where the project is in its delivery stages.',
                        )}
                    </HelpTip>
                </div>
                <Link className="vz-link" href={p.url}>
                    {t('Open')} <ChevronRight size={14} aria-hidden="true" />
                </Link>
            </header>
            <div className="cpx-hero">
                <Ring
                    value={p.tasksTotal ? percent : null}
                    size={76}
                    stroke={7}
                    label={t(':percent of tasks complete', {
                        percent: formatter.percent(percent / 100),
                    })}
                >
                    <strong>
                        {p.tasksTotal ? formatter.percent(percent / 100) : '–'}
                    </strong>
                </Ring>
                <div>
                    <strong className="cpx-name">{p.name}</strong>
                    <small>
                        {p.tasksTotal
                            ? t(':done of :total tasks complete', {
                                  done: formatter.number(p.tasksDone),
                                  total: formatter.number(p.tasksTotal),
                              })
                            : t('Planning under way')}
                    </small>
                    <span className="cpx-due">
                        <CalendarDays size={14} aria-hidden="true" />
                        {p.due
                            ? t('Target :date', {
                                  date: date(formatter, p.due),
                              })
                            : t('Target to be agreed')}
                        {left !== null &&
                            left >= 0 &&
                            p.stage !== 'Complete' && (
                                <b>
                                    {left === 0
                                        ? t('today')
                                        : tc(
                                              ':count day to go|:count days to go',
                                              left,
                                          )}
                                </b>
                            )}
                    </span>
                </div>
            </div>
            <ol className="cpx-stages" aria-label={t('Delivery stages')}>
                {stages.map((stage, i) => (
                    <li
                        key={stage}
                        data-state={
                            i < current || p.stage === 'Complete'
                                ? 'past'
                                : i === current
                                  ? 'current'
                                  : 'next'
                        }
                        aria-current={i === current ? 'step' : undefined}
                    >
                        <span>
                            {i < current || p.stage === 'Complete' ? (
                                <Check size={12} aria-hidden="true" />
                            ) : (
                                i + 1
                            )}
                        </span>
                        {t(stage)}
                    </li>
                ))}
            </ol>
        </section>
    );
}

function Decisions({ projects }: { projects: Shared[] }) {
    const { t } = useT();
    const formatter = useFormat();
    const waiting = projects.filter((p) => p.pending);
    const total = waiting.reduce((n, p) => n + p.pending, 0);

    return (
        <section className="vz-card cpx-card" aria-labelledby="client-decide">
            <header className="vz-head">
                <div className="db-caption">
                    <h2 id="client-decide">
                        {waiting.length && waiting.every((p) => p.canApprove)
                            ? t('Awaiting your decision')
                            : t('Ready for review')}
                    </h2>
                    <HelpTip
                        label={t('About decisions')}
                        ariaLabel={t('About decisions')}
                    >
                        {t('Shared files, phase gates and change requests.')}
                    </HelpTip>
                </div>
                {total > 0 && (
                    <span className="cpx-count">{formatter.number(total)}</span>
                )}
            </header>
            <div className="dpx-rows">
                {waiting.flatMap((p) =>
                    p.decisions.map((d) => (
                        <Link
                            key={p.url + d.url}
                            href={p.url + d.url}
                            className="dpx-item cpx-decision"
                            data-state="review"
                        >
                            <span className="dpx-icon">
                                <FileCheck2 size={16} aria-hidden="true" />
                            </span>
                            <span className="dpx-text">
                                <strong>{d.title}</strong>
                                <small>{p.name}</small>
                            </span>
                            <span className="cpx-action">
                                {p.canApprove ? t('Review') : t('Comment')}
                                <ChevronRight size={14} aria-hidden="true" />
                            </span>
                        </Link>
                    )),
                )}
                {!waiting.length && (
                    <p className="dpx-empty">
                        <CircleCheck size={17} aria-hidden="true" />
                        {t('Nothing is waiting on you.')}
                    </p>
                )}
            </div>
        </section>
    );
}

function Team({ projects }: { projects: Shared[] }) {
    const { t } = useT();
    const people = new Map<
        string,
        { name: string; role: string; url: string }
    >();
    for (const p of projects) {
        const name = p.owner || p.organization;
        const known = people.get(name);
        if (!known) {
            people.set(name, {
                name,
                role: p.owner ? t('Project lead') : t('Elcomware team'),
                url: p.url,
            });
        }
    }

    return (
        <section className="vz-card cpx-card" aria-labelledby="client-team">
            <header className="vz-head">
                <h2 id="client-team">{t('Project team')}</h2>
            </header>
            <div className="dpx-rows">
                {[...people.values()].map((m) => (
                    <div key={m.name} className="dpx-item cpx-person">
                        <span className="cpx-avatar" aria-hidden="true">
                            {initials(m.name)}
                        </span>
                        <span className="dpx-text">
                            <strong>{m.name}</strong>
                            <small>{m.role}</small>
                        </span>
                        <Link
                            className="cpx-action"
                            href={m.url + '?view=messages'}
                            aria-label={t('Message :name', { name: m.name })}
                        >
                            <MessageSquare size={14} aria-hidden="true" />
                            {t('Message')}
                        </Link>
                    </div>
                ))}
            </div>
        </section>
    );
}

function Access({ projects }: { projects: Shared[] }) {
    const { t } = useT();
    const formatter = useFormat();
    return (
        <section className="vz-card cpx-card" aria-labelledby="client-access">
            <header className="vz-head">
                <h2 id="client-access">{t('Your access')}</h2>
            </header>
            <div className="dbx-well">
                {projects.map((p) => {
                    const left = daysUntil(p.expires);
                    return (
                        <Link
                            key={p.url}
                            href={p.url + '?view=files'}
                            className="cpx-grant"
                        >
                            <ShieldCheck size={16} aria-hidden="true" />
                            <span className="dpx-text">
                                <strong>
                                    {p.canApprove
                                        ? t('Approver')
                                        : t('Reviewer')}
                                </strong>
                                <small>{p.name}</small>
                            </span>
                            <small
                                className="dpx-when"
                                data-soon={left !== null && left <= 14}
                            >
                                {p.expires
                                    ? t('Until :date', {
                                          date: date(formatter, p.expires),
                                      })
                                    : t('No expiry')}
                            </small>
                        </Link>
                    );
                })}
            </div>
        </section>
    );
}

export default function Home({
    projects,
    commerceOrdersUrl,
    learning = [],
    highlights,
}: {
    projects: Shared[];
    commerceOrdersUrl?: string | null;
    highlights?: PortalHighlights;
    learning?: {
        id: number;
        title: string;
        state: string;
        grantId: number | null;
        registrationKey: string;
        lessonCount: number | null;
        completedLessons: number | null;
    }[];
}) {
    const { t, tc, locale } = useT();
    const formatter = useFormat();
    const user = usePage().props.auth.user;
    const [query, setQuery] = useState('');
    const [selected, setSelected] = useState('');
    const [insights, setInsights] = useState(false);
    const id = useId();
    const active = projects.filter((p) => p.stage !== 'Complete');
    const target =
        projects.find((p) => p.url === selected) ?? active[0] ?? projects[0];
    const done = projects.reduce((n, p) => n + p.tasksDone, 0);
    const total = projects.reduce((n, p) => n + p.tasksTotal, 0);
    const reviews = projects.filter((p) => p.pending);
    const requests = projects.filter((p) => p.openTickets);

    const agenda: Row[] = [
        ...reviews.map((p) => ({
            key: 'r' + p.url,
            p,
            kind: 'Reviews' as const,
            title: tc(
                ':count item ready for review|:count items ready for review',
                p.pending,
            ),
            detail:
                p.name +
                ' · ' +
                (p.canApprove
                    ? t('Review and decide')
                    : t('Review and comment')),
            when: t('Review'),
            Icon: FileCheck2,
            href: p.url + '?view=files&filter=pending',
        })),
        ...requests.map((p) => ({
            key: 's' + p.url,
            p,
            kind: 'Support' as const,
            title: tc(
                ':count open request|:count open requests',
                p.openTickets,
            ),
            detail: p.name + ' · ' + t('Support'),
            when: t('Support'),
            Icon: LifeBuoy,
            href: p.url + '?view=support&filter=open',
        })),
        ...active
            .filter((p) => p.due)
            .sort((a, b) => String(a.due).localeCompare(String(b.due)))
            .map((p) => ({
                key: 'd' + p.url,
                p,
                kind: 'Delivery' as const,
                title: p.name,
                detail: p.client + ' · ' + t('Target delivery'),
                when: date(formatter, p.due),
                Icon: CalendarDays,
                href: p.url,
            })),
    ];

    const showProjectDetails =
        new URL(usePage().url, 'http://localhost').searchParams.get('view') ===
        'projects';
    if (highlights && !showProjectDetails)
        return (
            <ClientShell
                title={t('Dashboard')}
                projects={projects}
                project={highlights.project?.summary.url ?? target?.url}
                commerceOrdersUrl={commerceOrdersUrl}
                counts={{
                    files:
                        highlights.project?.summary.pending ?? target?.pending,
                    support:
                        highlights.project?.summary.openTickets ??
                        target?.openTickets,
                }}
            >
                <UnifiedClientDashboard
                    highlights={highlights}
                    firstName={user.name.trim().split(/\s+/)[0]}
                    projectCount={projects.length}
                    learningCount={learning.length}
                    ordersUrl={commerceOrdersUrl}
                />
            </ClientShell>
        );

    return (
        <ClientShell
            title={t('Client dashboard')}
            commerceOrdersUrl={commerceOrdersUrl}
            projects={projects}
            project={target?.url}
            counts={{ files: target?.pending, support: target?.openTickets }}
        >
            <div className="db-root client-dashboard client-home">
                <div className="db-row db-title">
                    {showProjectDetails && (
                        <Link
                            className="v-button v-secondary v-size-sm"
                            href="/portal"
                        >
                            <ArrowLeft size={15} />
                            {t('Dashboard')}
                        </Link>
                    )}
                    <h1>
                        {t(
                            learning.length
                                ? 'Client dashboard'
                                : 'Project dashboard',
                        )}
                    </h1>
                    {target && (
                        <div className="db-actions">
                            {projects.length > 1 && (
                                <Combobox
                                    label={t('Project for quick actions')}
                                    value={target.url}
                                    onChange={setSelected}
                                    options={projects.map((p) => ({
                                        value: p.url,
                                        label: p.name,
                                    }))}
                                />
                            )}
                            <Link href={target.url + '?view=messages'}>
                                <MessageSquare size={16} />
                                {t('Message team')}
                            </Link>
                            <Link href={target.url + '?view=support&open=new'}>
                                <Plus size={17} />
                                {t('New request')}
                            </Link>
                        </div>
                    )}
                </div>
                {learning.length > 0 && (
                    <section className="vz-card">
                        <header className="vz-head">
                            <h2>
                                <GraduationCap size={18} /> {t('My learning')}
                            </h2>
                            <Link className="vz-link" href="/portal/learning">
                                {t('View all')} <ChevronRight size={15} />
                            </Link>
                        </header>
                        <div className="dpx-rows">
                            {learning.map((row) => (
                                <Link
                                    key={row.id}
                                    className="dpx-item"
                                    href={
                                        row.grantId
                                            ? '/portal/learning/' + row.grantId
                                            : '/portal/learning/register/' +
                                              row.registrationKey
                                    }
                                >
                                    <span className="dpx-icon">
                                        <GraduationCap size={16} />
                                    </span>
                                    <span className="dpx-text">
                                        <strong>{row.title}</strong>
                                        <small>
                                            {row.completedLessons !== null &&
                                            row.lessonCount !== null
                                                ? row.completedLessons +
                                                  ' / ' +
                                                  row.lessonCount +
                                                  ' ' +
                                                  t('Lessons completed')
                                                : t(
                                                      row.grantId
                                                          ? 'Continue learning'
                                                          : 'Registration',
                                                  )}
                                        </small>
                                    </span>
                                    <ChevronRight size={15} />
                                </Link>
                            ))}
                        </div>
                    </section>
                )}
                {!projects.length || !target ? (
                    learning.length > 0 ? null : (
                        <section className="vz-card">
                            <div className="vz-head">
                                <h2>{t('No projects shared yet')}</h2>
                            </div>
                            <p className="dpx-empty">
                                {t(
                                    'Signed in as :email. Ask your project lead to share a project with this email address or renew your access.',
                                    { email: user.email },
                                )}
                            </p>
                            <Link
                                className="vz-link"
                                href={
                                    locale === 'fr'
                                        ? '/fr/contact/'
                                        : '/en/contact/'
                                }
                            >
                                {t('Contact Elcomware')}
                            </Link>
                        </section>
                    )
                ) : (
                    <div
                        className="db-layout"
                        data-show={insights ? 'insights' : 'work'}
                    >
                        <DashboardSwitch
                            mode
                            label={t('Dashboard view')}
                            choices={[
                                {
                                    label: t('Priorities'),
                                    icon: ListChecks,
                                    controls: id + '-work',
                                },
                                {
                                    label: t('Project'),
                                    icon: FolderKanban,
                                    controls: id + '-aside',
                                },
                            ]}
                            selected={insights}
                            change={setInsights}
                        />
                        <div id={id + '-work'} className="db-main">
                            <div className="dbx-kpis">
                                <KpiTile
                                    label={t('Active projects')}
                                    icon={FolderKanban}
                                    value={active.length}
                                    total={projects.length}
                                    noun={t('projects')}
                                    href="#delivery"
                                    percent={ratio(
                                        active.length,
                                        projects.length,
                                    )}
                                    ringSize={44}
                                />
                                <KpiTile
                                    label={t('Tasks complete')}
                                    icon={ListChecks}
                                    value={done}
                                    total={total}
                                    noun={t('tasks')}
                                    href="#delivery"
                                    percent={ratio(done, total)}
                                    ringSize={44}
                                />
                                <KpiTile
                                    label={t('For review')}
                                    icon={FileCheck2}
                                    value={reviews.length}
                                    total={projects.length}
                                    noun={t('projects')}
                                    href={
                                        (
                                            reviews.find(
                                                (p) => p.url === target.url,
                                            ) ??
                                            reviews[0] ??
                                            target
                                        ).url + '?view=files&filter=pending'
                                    }
                                    percent={ratio(
                                        reviews.length,
                                        projects.length,
                                    )}
                                    ringSize={44}
                                />
                                <KpiTile
                                    label={t('Open requests')}
                                    icon={LifeBuoy}
                                    value={requests.length}
                                    total={projects.length}
                                    noun={t('projects')}
                                    href={
                                        (
                                            requests.find(
                                                (p) => p.url === target.url,
                                            ) ??
                                            requests[0] ??
                                            target
                                        ).url + '?view=support&filter=open'
                                    }
                                    percent={ratio(
                                        requests.length,
                                        projects.length,
                                    )}
                                    ringSize={44}
                                />
                            </div>
                            <Priorities rows={agenda} />
                            <Delivery
                                projects={projects}
                                query={query}
                                setQuery={setQuery}
                            />
                        </div>
                        <aside
                            id={id + '-aside'}
                            className="db-aside"
                            aria-label={t('Project summary')}
                        >
                            <DeliveryCard p={target} />
                            <Decisions projects={projects} />
                            <Team projects={projects} />
                            <Access projects={projects} />
                        </aside>
                    </div>
                )}
            </div>
        </ClientShell>
    );
}
Home.layout = [] as never[];
