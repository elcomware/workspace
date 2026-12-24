import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { Link } from '@inertiajs/react';
import { ChartColumn, ChartSpline } from 'lucide-react';
import { useId, useState } from 'react';
import { Chart, Ring } from '@/components/design-system/charts';
import { TabList } from '@/components/design-system/TabList';
import { HelpTip } from '@/components/design-system/HelpTip';
import {
    formatDay,
    initials,
    points,
    ratio,
    shift,
    work,
    type Panel,
    type Task,
} from './types';

const complete = (t: Task) => t.status === 'Done';
const started = (t: Task) => !['Backlog', 'To do'].includes(t.status);

function Ratios(panel: Panel) {
    const { t } = useT();
    const formatter = useFormat();
    const { pipeline, portfolio, organization } = panel;
    const tasks = portfolio.tasks;
    const slug = organization.slug;
    const stats: [string, number, number, string, string][] = [
        [
            'Enquiries won',
            pipeline.wonLeads.count,
            pipeline.wonLeads.total,
            work(slug, 'sales'),
            'var(--chart-1)',
        ],
        [
            'Tasks started',
            tasks.filter(started).length,
            tasks.length,
            work(slug, 'delivery', 'board'),
            'var(--chart-2)',
        ],
        [
            'Points done',
            points(tasks.filter(complete)),
            points(tasks),
            work(slug, 'delivery'),
            'var(--chart-1)',
        ],
    ];

    return (
        <ul className="dbx-ratios">
            {stats.map(([label, part, total, href, color]) => (
                <li key={label}>
                    <Link
                        href={href}
                        title={t(':value of :total', {
                            value: formatter.number(part),
                            total: formatter.number(total),
                        })}
                    >
                        <Ring
                            value={ratio(part, total)}
                            size={38}
                            stroke={4}
                            color={color}
                            label={t(label) + ' ' + ratio(part, total) + '%'}
                        >
                            <small>{ratio(part, total)}%</small>
                        </Ring>
                        <span>
                            <strong>{t(label)}</strong>
                            <small>
                                {t(':value of :total', {
                                    value: formatter.number(part),
                                    total: formatter.number(total),
                                })}
                            </small>
                        </span>
                    </Link>
                </li>
            ))}
        </ul>
    );
}

function Deadlines(panel: Panel) {
    const formatter = useFormat();
    const { t } = useT();
    const span = 14;
    const back = 3;
    const dates = Array.from({ length: span }, (_, i) =>
        shift(panel.today, i - back),
    );
    const tasks = panel.portfolio.tasks.filter((t) => !!t.due);
    const open = dates.map((d) =>
        points(tasks.filter((t) => t.due === d && !complete(t))),
    );
    const done = dates.map((d) =>
        points(tasks.filter((t) => t.due === d && complete(t))),
    );
    const upcoming = points(
        tasks.filter(
            (t) =>
                !complete(t) &&
                t.due! >= panel.today &&
                t.due! <= dates[span - 1],
        ),
    );

    return (
        <>
            <p className="dbx-lede">
                {t(':points points due through :date', {
                    points: formatter.number(upcoming),
                    date: formatter.dateShort(dates[span - 1]),
                })}{' '}
                <HelpTip label={t('How to read this chart')}>
                    {t(
                        'Points due each day, split into unfinished and finished tasks across all projects. The dashed line marks today.',
                    )}
                </HelpTip>
            </p>
            <Chart
                kind="bars"
                height={150}
                label={t('Task points due per day')}
                fitLabels
                categories={dates.map(
                    (d) => formatter.weekday(d) + ', ' + formatter.dateShort(d),
                )}
                ticks={dates.map((d, i) =>
                    i === span - 1 || (i % 3 === 0 && i < span - 2)
                        ? formatDay(formatter, d)
                        : '',
                )}
                series={[
                    { name: t('Open tasks'), values: open, tone: 1 },
                    { name: t('Done'), values: done, tone: 2 },
                ]}
                marker={back}
                markerLabel={t('Today')}
                unit={t('pts')}
            />
        </>
    );
}

function Workload(panel: Panel) {
    const { t } = useT();
    const formatter = useFormat();
    const rows = panel.members.map((m) => {
        const tasks = panel.portfolio.tasks.filter(
            (t) => t.assigneeMemberId === m.id,
        );

        return {
            name: m.name,
            open: points(tasks.filter((t) => !complete(t))),
            done: points(tasks.filter(complete)),
        };
    });

    return (
        <>
            <p className="dbx-lede">
                {t(':points open points across :count colleagues', {
                    points: formatter.number(
                        rows.reduce((n, r) => n + r.open, 0),
                    ),
                    count: formatter.number(rows.length),
                })}{' '}
                <Link href={work(panel.organization.slug, 'people', 'team')}>
                    {t('Open Team')}
                </Link>{' '}
                <HelpTip label={t('How to read this chart')}>
                    {t(
                        'Compare completed and outstanding task points for each colleague.',
                    )}
                </HelpTip>
            </p>
            <Chart
                kind="bars"
                height={150}
                label={t('Task points per colleague')}
                categories={rows.map((r) => r.name)}
                ticks={rows.map((r) => initials(r.name))}
                series={[
                    {
                        name: t('Open status'),
                        values: rows.map((r) => r.open),
                        tone: 1,
                    },
                    {
                        name: t('Done'),
                        values: rows.map((r) => r.done),
                        tone: 2,
                    },
                ]}
                unit={t('pts')}
            />
        </>
    );
}

export function OverviewCharts(panel: Panel) {
    const [view, setView] = useState<'due' | 'team'>('due');
    const id = useId();
    const { t } = useT();

    return (
        <section
            className="vz-card dbx-portfolio"
            data-workspace="direction"
            aria-label={t('Portfolio metrics')}
        >
            <header className="vz-head">
                <h2 className="dbx-h">
                    <span className="v-icon-tile is-sm">
                        <ChartColumn size={17} aria-hidden="true" />
                    </span>
                    {t('Portfolio metrics')}
                    <HelpTip label={t('How portfolio metrics are calculated')}>
                        {t(
                            'Compare wins with all enquiries, started tasks with all tasks, and completed points with total points across projects. Started tasks include work in progress, in review and done.',
                        )}
                    </HelpTip>
                </h2>
            </header>
            <Ratios {...panel} />
            <div className="ew-tab-frame dbx-chart">
                <TabList
                    id={id}
                    label={t('Chart')}
                    value={view}
                    onChange={setView}
                    attached
                    items={[
                        {
                            id: 'due',
                            label: t('Deadlines'),
                            icon: ChartSpline,
                            panelId: id + '-panel',
                        },
                        {
                            id: 'team',
                            label: t('Workload'),
                            icon: ChartColumn,
                            panelId: id + '-panel',
                        },
                    ]}
                />
                <div
                    className="ew-tab-panel vz-fade"
                    key={view}
                    id={id + '-panel'}
                    role="tabpanel"
                    aria-labelledby={id + '-tab-' + view}
                >
                    {view === 'team' ? (
                        <Workload {...panel} />
                    ) : (
                        <Deadlines {...panel} />
                    )}
                </div>
            </div>
        </section>
    );
}
