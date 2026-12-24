import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { Button } from '@/components/design-system/Button';
import { Link } from '@inertiajs/react';
import {
    CalendarDays,
    CalendarRange,
    ChevronRight,
    ClipboardList,
    FileChartColumn,
    FileText,
    FolderKanban,
    Kanban,
    ListChecks,
    ListTree,
    Plus,
    UsersRound,
    type LucideIcon,
} from 'lucide-react';
import { useId, useState } from 'react';
import { HelpTip } from '@/components/design-system/HelpTip';
import { OverviewCharts } from './insights';
import { DashboardGrid, DashboardSwitch } from './layout';
import { Timeline } from './timeline';
import { TaskEditor, type TaskModal } from './task-editor';
import {
    formatDay,
    initials,
    ratio,
    work,
    type Panel,
    type Task,
} from './types';

const complete = (t: Task) => t.status === 'Done';
const done = (tasks: Task[]) => tasks.filter(complete).length;
type Metric = [string, number, number, string, LucideIcon, string];

export function Meter({ value }: { value: number }) {
    return (
        <span className="db-meter" aria-hidden="true">
            <span style={{ width: value + '%' }} />
        </span>
    );
}

function Totals(panel: Panel) {
    const { t } = useT();
    const formatter = useFormat();
    const { pipeline, portfolio, me, organization } = panel;
    const slug = organization.slug;
    const active = portfolio.projects.filter((p) => p.phase !== 'Complete');
    const mine = portfolio.tasks.filter(
        (t) => me.memberId !== null && t.assigneeMemberId === me.memberId,
    );
    const metrics: Metric[] = [
        [
            'Open leads',
            pipeline.openLeads.count,
            pipeline.openLeads.total,
            'enquiries',
            UsersRound,
            work(slug, 'sales'),
        ],
        [
            'Active projects',
            active.length,
            portfolio.projects.length,
            'projects',
            FolderKanban,
            work(slug, 'delivery'),
        ],
        [
            'For approval',
            pipeline.proposalsAwaitingDecision.count,
            pipeline.proposalsAwaitingDecision.total,
            'proposals',
            FileText,
            work(slug, 'sales', 'proposals'),
        ],
        [
            'My open tasks',
            mine.length - done(mine),
            mine.length,
            'assigned tasks',
            ListChecks,
            '/dashboard?view=mine',
        ],
    ];

    return (
        <div className="dbx-kpis">
            {metrics.map(([name, n, total, kind, Icon, href]) => (
                <Link
                    key={name}
                    href={href}
                    className="dbx-kpi"
                    title={t(':value of :total :noun', {
                        value: formatter.number(n),
                        total: formatter.number(total),
                        noun: t(kind),
                    })}
                >
                    <span className="dbx-kpi-icon" aria-hidden="true">
                        <Icon size={16} strokeWidth={1.75} />
                    </span>
                    <span className="dbx-kpi-detail">
                        <span>{t(name)}</span>
                        <span className="dbx-kpi-value">
                            <strong>{formatter.number(n)}</strong>
                            <small>
                                {t('of :total', {
                                    total: formatter.number(total),
                                })}
                            </small>
                        </span>
                    </span>
                </Link>
            ))}
        </div>
    );
}

function Register(panel: Panel) {
    const { t } = useT();
    const formatter = useFormat();
    const slug = panel.organization.slug;
    const projects = panel.portfolio.projects.filter(
        (p) => p.phase !== 'Complete',
    );

    return (
        <section className="db-register">
            <div className="db-row">
                <h2>{t('Project delivery')}</h2>
                <Link href={work(slug, 'delivery')}>
                    {t('All projects')} <ChevronRight size={14} />
                </Link>
            </div>
            <div className="db-projects">
                <div className="db-cols" aria-hidden="true">
                    <span>{t('Project')}</span>
                    <span>{t('Stage')}</span>
                    <span>{t('Completion')}</span>
                    <span>{t('Lead')}</span>
                    <span>{t('Due date')}</span>
                </div>
                {projects.map((p) => {
                    const tasks = panel.portfolio.tasks.filter(
                        (t) => t.projectId === p.id,
                    );
                    const percent = ratio(done(tasks), tasks.length);
                    const owner = p.leadName;
                    const Icon =
                        p.phase === 'Develop'
                            ? Kanban
                            : p.phase === 'Discover'
                              ? FileChartColumn
                              : ClipboardList;

                    return (
                        <Link
                            key={p.id}
                            className="db-cols"
                            href={work(slug, 'delivery', undefined, {
                                project: p.id,
                            })}
                        >
                            <span className="db-name">
                                <i>
                                    <Icon size={17} strokeWidth={1.6} />
                                </i>
                                <span>
                                    {p.name}
                                    <small>{p.client}</small>
                                </span>
                            </span>
                            <span>
                                <span className="db-stage" data-phase={p.phase}>
                                    {t(p.phase)}
                                </span>
                            </span>
                            <span
                                className="db-progress"
                                title={t(':done of :total done', {
                                    done: formatter.number(done(tasks)),
                                    total: formatter.number(tasks.length),
                                })}
                            >
                                <Meter value={percent} />
                                {percent}%
                            </span>
                            <span>
                                <span
                                    className="db-avatar"
                                    title={owner || t('Unassigned')}
                                    aria-label={owner || t('Unassigned')}
                                >
                                    {owner ? initials(owner) : '–'}
                                </span>
                            </span>
                            <span className="db-due">
                                {p.due
                                    ? formatDay(formatter, p.due)
                                    : t('No date')}
                            </span>
                        </Link>
                    );
                })}
                {!projects.length && (
                    <p className="db-empty">{t('No active projects.')}</p>
                )}
            </div>
        </section>
    );
}

export function Overview(panel: Panel) {
    const { portfolio, organization, today } = panel;
    const formatter = useFormat();
    const { t } = useT();
    const [showProjects, setShowProjects] = useState(false);
    const id = useId();
    const [projectId, setProjectId] = useState(0);
    const [modal, setModal] = useState<TaskModal>();
    const project =
        portfolio.projects.find((p) => p.id === projectId) ??
        portfolio.projects.find((p) => p.phase !== 'Complete') ??
        portfolio.projects[0];

    return (
        <div className="db-root">
            <div className="db-row db-title">
                <div className="dbx-heading">
                    <h1 className="ws-overview-title">{t('Dashboard')}</h1>
                    <time className="dpx-date" dateTime={today}>
                        <CalendarDays size={16} aria-hidden="true" />
                        {formatter.weekday(today, 'long')},{' '}
                        {formatter.date(today)}
                    </time>
                </div>
                <div className="dbx-actions">
                    <Link
                        className="v-button v-secondary v-size-md"
                        href="/dashboard?view=mine"
                    >
                        <ListChecks size={16} aria-hidden="true" />
                        {t('My work')}
                    </Link>
                    {project && project.phase !== 'Complete' ? (
                        <Button
                            variant="primary"
                            onClick={() => setModal({ project })}
                        >
                            <Plus size={17} aria-hidden="true" />
                            {t('New task')}
                        </Button>
                    ) : (
                        <Link
                            className="v-button v-primary v-size-md"
                            href={work(organization.slug, 'delivery')}
                        >
                            <Plus size={17} aria-hidden="true" />
                            {t('New project')}
                        </Link>
                    )}
                </div>
            </div>
            <DashboardGrid
                panel={panel}
                lead={<Totals {...panel} />}
                insight={<OverviewCharts {...panel} />}
                work={
                    <section className="vz-card dbx-delivery">
                        <div className="vz-head">
                            <div className="db-caption">
                                <h2>{t('Delivery')}</h2>
                                <HelpTip label={t('About delivery')}>
                                    {showProjects
                                        ? t(
                                              'Completion is the share of finished tasks in each active project. Open a project to see the full record.',
                                          )
                                        : t(
                                              'Each marker shows the points due on that day. Select a task to edit it or select the date range to return to today.',
                                          )}
                                </HelpTip>
                            </div>
                            <DashboardSwitch
                                label={t('Delivery view')}
                                choices={[
                                    {
                                        label: t('Timeline'),
                                        icon: CalendarRange,
                                        controls: id + '-timeline',
                                    },
                                    {
                                        label: t('Projects'),
                                        icon: ListTree,
                                        controls: id + '-register',
                                    },
                                ]}
                                selected={showProjects}
                                change={setShowProjects}
                            />
                        </div>
                        <div id={id + '-timeline'} hidden={showProjects}>
                            {project ? (
                                <Timeline
                                    project={project}
                                    choose={setProjectId}
                                    key={project.id}
                                    panel={panel}
                                    edit={(task) => setModal({ project, task })}
                                />
                            ) : (
                                <section className="db-empty">
                                    {t(
                                        'Create your first project to see its timeline.',
                                    )}
                                </section>
                            )}
                        </div>
                        <div id={id + '-register'} hidden={!showProjects}>
                            <Register {...panel} />
                        </div>
                    </section>
                }
            />
            {modal && (
                <TaskEditor
                    panel={panel}
                    modal={modal}
                    close={() => setModal(undefined)}
                />
            )}
        </div>
    );
}
