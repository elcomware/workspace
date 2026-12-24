import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { Button } from '@/components/design-system/Button';
import { PersonChip } from '@/components/design-system/PersonChip';
import { PortfolioToolbar, portfolioStageLabel } from './PortfolioToolbar';
import { RecordFinder } from './RecordFinder';
import { tableVisit } from '@/components/design-system/tableVisit';
import { IndexBand } from './IndexBand';
import { Link, router, usePage } from '@inertiajs/react';
import { DataTable } from '@/components/design-system/DataTable';

import { actionIcons as icons } from '@/components/design-system/actionIcons';
import { KpiTile } from '@/components/design-system/charts';
import { isLate } from '../delivery/desk-model';
import { cash, health, ratio, type Workspace } from './model';
import Wizard from './Wizard';
import { Health } from './Health';
import PortfolioTimeline from './PortfolioTimeline';
import Capacity from './Capacity';

export default function Portfolio(p: Workspace) {
    const formatter = useFormat();
    const { t } = useT();
    const q = new URLSearchParams(usePage().url.split('?')[1]);
    const page = p.portfolioPage;
    const layout = q.get('portfolio');
    const mode =
        layout === 'capacity' || layout === 'timeline' ? layout : 'list';
    const filter = q.get('filter') || (p.view === 'mine' ? 'mine' : 'all');
    const all = p.projects.map((project) => {
        const tasks = p.tasks.filter((t) => t.projectId === project.id);
        const metrics = p.performance[project.id];
        const lead = p.members.find(
            (member) => member.id === project.owner,
        )?.name;
        return {
            ...project,
            metrics,
            lead: lead || 'Unassigned',
            leadLabel: lead || t('Unassigned'),
            progress: tasks.length
                ? Math.round(
                      (tasks.filter((t) => t.status === 'Done').length * 100) /
                          tasks.length,
                  )
                : 0,
            overdue: tasks
                .filter((t) => isLate(t, p.today))
                .sort((a, b) => a.due.localeCompare(b.due)),
            late: tasks.some((t) => isLate(t, p.today)),
            blocked: tasks.some((t) => t.blocked && t.status !== 'Done'),
            mine:
                project.owner === p.me ||
                tasks.some((t) => t.assignee === p.me),
            gate:
                metrics.phases.find((g) => g.awaiting) ??
                metrics.phases.find(
                    (f) => !f.decision || !f.decision.startsWith('Go'),
                ),
        };
    });
    const byId = new Map(all.map((r) => [r.id, r]));
    const total = page?.summary.total ?? all.length;
    const rows = page
        ? page.ids.flatMap((id) => byId.get(id) ?? [])
        : all.filter(
              (r) =>
                  (!q.get('stage') || q.get('stage') === r.stage) &&
                  (filter === 'mine'
                      ? r.mine
                      : filter === 'blocked'
                        ? r.blocked
                        : filter === 'active'
                          ? r.stage !== 'Complete'
                          : filter === 'late'
                            ? r.late
                            : filter === 'shared'
                              ? r.clientAccess
                              : true),
          );
    function set(name: string, value: string) {
        if (value) q.set(name, value);
        else q.delete(name);
        if (name !== 'new') q.delete('table');
        router.get(p.base + '?' + q, {}, { preserveScroll: true });
    }
    const href = (id: string) => p.base + '?project=' + id;
    if (q.has('new') && p.canManage)
        return <Wizard {...p} close={() => set('new', '')} />;
    const toolbar = <PortfolioToolbar {...{ p, mode, filter, q, set }} />;
    return (
        <>
            <div className="dx-row">
                <h1 className="ws-overview-title">{t('Portfolio')}</h1>
                <span className="dx-end" />
                <RecordFinder {...p} id="" />
                {p.canManage && (
                    <Button variant="primary" onClick={() => set('new', '1')}>
                        <icons.add size={16} aria-hidden="true" />
                        {t('New project')}
                    </Button>
                )}
            </div>
            <div className="dx-kpis" data-workspace="delivery">
                {(
                    [
                        [
                            'Active',
                            'active',
                            icons.project,
                            all.filter((r) => r.stage !== 'Complete').length,
                        ],
                        [
                            'Blocked',
                            'blocked',
                            icons.board,
                            all.filter((r) => r.blocked).length,
                        ],
                        [
                            'Overdue work',
                            'late',
                            icons.remind,
                            all.filter((r) => r.late).length,
                        ],
                        [
                            'Client access',
                            'shared',
                            icons.people,
                            all.filter((r) => r.clientAccess).length,
                        ],
                    ] as const
                ).map(([label, id, icon, value]) => (
                    <KpiTile
                        key={id}
                        label={t(label)}
                        icon={icon}
                        value={page?.summary[id] ?? value}
                        total={total}
                        noun={t('projects')}
                        href={p.base + '?filter=' + id}
                        current={filter === id}
                        ringSize={36}
                        tone={
                            (page?.summary[id] ?? value) > 0
                                ? id === 'blocked'
                                    ? 'danger'
                                    : id === 'late'
                                      ? 'warning'
                                      : undefined
                                : undefined
                        }
                        percent={Math.round(
                            ((page?.summary[id] ?? value) * 100) /
                                Math.max(1, total),
                        )}
                    />
                ))}
            </div>
            {toolbar}
            {mode === 'capacity' ? (
                <Capacity {...p} projects={rows} />
            ) : mode === 'timeline' ? (
                <PortfolioTimeline {...p} projects={rows} />
            ) : (
                <div className="dx-portfolio">
                    <DataTable
                        id="portfolio"
                        title={t('Projects')}
                        serverState={page?.state}
                        onQueryChange={
                            page
                                ? (query) =>
                                      tableVisit(location.href, query, [
                                          'portfolioPage',
                                          'projects',
                                          'tasks',
                                          'performance',
                                      ])
                                : undefined
                        }
                        rows={rows}
                        columns={[
                            {
                                key: 'name',
                                label: t('Project'),
                                value: (r) => r.name,
                                render: (r) => (
                                    <div className="dx-project">
                                        <Link
                                            className="dx-name"
                                            href={href(r.id)}
                                        >
                                            <b>{r.name}</b>
                                            <small>
                                                {r.code} · {r.client}
                                            </small>
                                        </Link>
                                        {r.metrics.topRisk && (
                                            <Link
                                                className="dx-alert"
                                                href={
                                                    href(r.id) +
                                                    '&tab=registers&kind=Risk&record=' +
                                                    r.metrics.topRisk.id
                                                }
                                            >
                                                {t('Top risk')} ·{' '}
                                                {r.metrics.topRisk.title}
                                            </Link>
                                        )}
                                        {r.overdue.length > 0 && (
                                            <Link
                                                className="dx-late"
                                                href={
                                                    href(r.id) +
                                                    '&tab=work&layout=list&task=' +
                                                    r.overdue[0].id
                                                }
                                            >
                                                {t(':count overdue', {
                                                    count: formatter.number(
                                                        r.overdue.length,
                                                    ),
                                                })}{' '}
                                                · {r.overdue[0].title}
                                            </Link>
                                        )}
                                    </div>
                                ),
                            },
                            {
                                key: 'health',
                                sortable: false,
                                label: t('Health'),
                                value: (r) =>
                                    Object.entries(health(r.metrics, r.late))
                                        .map(([k, v]) => k + ' · ' + v)
                                        .join(', '),
                                render: (r) => (
                                    <Health metrics={r.metrics} late={r.late} />
                                ),
                            },
                            {
                                key: 'stage',
                                label: t('Stage'),
                                filter: true,
                                value: (r) => r.stage,
                                facetLabel: (value) =>
                                    portfolioStageLabel(t, value),
                                render: (r) => (
                                    <span
                                        title={portfolioStageLabel(t, r.stage)}
                                        className="vc-control vc-status"
                                        data-tone={
                                            r.stage === 'Complete'
                                                ? 'good'
                                                : 'neutral'
                                        }
                                    >
                                        <span>
                                            {portfolioStageLabel(t, r.stage)}
                                        </span>
                                    </span>
                                ),
                            },
                            {
                                key: 'lead',
                                label: t('Lead'),
                                hidden: true,
                                filter: true,
                                value: (r) => r.lead,
                                render: (r) => (
                                    <PersonChip
                                        id={r.owner}
                                        name={r.leadLabel}
                                    />
                                ),
                            },
                            {
                                key: 'progress',
                                sortable: false,
                                label: t('Complete'),
                                hidden: true,
                                value: (r) => r.progress,
                                render: (r) => (
                                    <span className="dx-progress">
                                        <progress
                                            value={r.progress}
                                            max="100"
                                        />
                                        {r.progress}%
                                    </span>
                                ),
                            },
                            {
                                key: 'index',
                                sortable: false,
                                label: t('Performance'),
                                render: (r) => (
                                    <div className="dx-indices">
                                        <IndexBand
                                            label="SPI"
                                            value={r.metrics.spi}
                                        />
                                        <IndexBand
                                            label="CPI"
                                            value={r.metrics.cpi}
                                        />
                                    </div>
                                ),
                                value: (r) =>
                                    ratio(formatter, r.metrics.spi) +
                                    ' / ' +
                                    ratio(formatter, r.metrics.cpi),
                            },
                            {
                                key: 'gate',
                                sortable: false,
                                label: t('Next gate'),
                                value: (r) => r.gate?.name || '—',
                                render: (r) =>
                                    r.gate ? (
                                        <Link
                                            className="dx-name dx-next"
                                            href={
                                                href(r.id) +
                                                '&tab=gates&phase=' +
                                                r.gate.id
                                            }
                                        >
                                            <b>{r.gate.name}</b>
                                            <small>
                                                {[
                                                    r.gate.awaiting
                                                        ? t('Awaiting client')
                                                        : r.gate.decision &&
                                                          ([
                                                              'Go',
                                                              'Go with conditions',
                                                              'Hold',
                                                              'Stop',
                                                          ].includes(
                                                              r.gate.decision,
                                                          )
                                                              ? t(
                                                                    r.gate
                                                                        .decision,
                                                                )
                                                              : r.gate
                                                                    .decision),
                                                    r.gate.end &&
                                                        formatter.date(
                                                            r.gate.end,
                                                        ),
                                                ]
                                                    .filter(Boolean)
                                                    .join(' · ')}
                                            </small>
                                        </Link>
                                    ) : (
                                        '—'
                                    ),
                            },
                            {
                                key: 'due',
                                label: t('Delivery'),
                                hidden: true,
                                value: (r) => formatter.date(r.due),
                            },
                            {
                                key: 'budget',
                                sortable: false,
                                label: t('Budget'),
                                hidden: true,
                                value: (r) =>
                                    cash(
                                        formatter,
                                        r.metrics.budget,
                                        r.metrics.currency,
                                    ),
                            },
                        ]}
                    />
                </div>
            )}
            {mode === 'list' && (
                <>
                    <PortfolioTimeline {...p} projects={rows} />
                </>
            )}
        </>
    );
}
