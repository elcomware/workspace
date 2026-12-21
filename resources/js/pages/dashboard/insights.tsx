import { useFormat } from '@/lib/format';
import { Link } from '@inertiajs/react';
import { ChartColumn, ChartSpline } from 'lucide-react';
import { useState } from 'react';
import { Chart, Ring, Segmented } from '@/components/v11/charts';
import { HelpTip } from '@/components/v11/HelpTip';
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
                    <Link href={href} title={part + ' of ' + total}>
                        <Ring
                            value={ratio(part, total)}
                            size={38}
                            stroke={4}
                            color={color}
                            label={label + ' ' + ratio(part, total) + '%'}
                        >
                            <small>{ratio(part, total)}%</small>
                        </Ring>
                        <span>
                            <strong>{label}</strong>
                            <small>
                                {part} of {total}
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
                <b>{upcoming} pts</b> still due in the next {span - back - 1}{' '}
                days
            </p>
            <Chart
                kind="area"
                height={176}
                label="Task points due per day"
                categories={dates.map(
                    (d) => formatter.weekday(d) + ', ' + formatter.dateShort(d),
                )}
                ticks={dates.map((d) => formatDay(formatter, d))}
                series={[
                    { name: 'Open', values: open, tone: 1 },
                    { name: 'Done', values: done, tone: 2 },
                ]}
                marker={back}
                unit="pts"
            />
        </>
    );
}

function Workload(panel: Panel) {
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
                <b>{rows.reduce((n, r) => n + r.open, 0)} pts</b> open across{' '}
                {rows.length} colleagues{' '}
                <Link href={work(panel.organization.slug, 'people', 'team')}>
                    Open Team
                </Link>
            </p>
            <Chart
                kind="bars"
                height={176}
                label="Task points per colleague"
                categories={rows.map((r) => r.name)}
                ticks={rows.map((r) => initials(r.name))}
                series={[
                    { name: 'Open', values: rows.map((r) => r.open), tone: 1 },
                    { name: 'Done', values: rows.map((r) => r.done), tone: 2 },
                ]}
                unit="pts"
            />
        </>
    );
}

export function OverviewCharts(panel: Panel) {
    const [view, setView] = useState('due');

    return (
        <section
            className="vz-card dbx-portfolio"
            aria-label="Portfolio and workload"
        >
            <header className="vz-head">
                <h2 className="dbx-h">
                    Portfolio metrics
                    <HelpTip label="How portfolio metrics are calculated">
                        Compare wins with all enquiries, started tasks with all
                        tasks, and completed points with total points across
                        projects. Started tasks include work in progress, in
                        review and done.
                    </HelpTip>
                </h2>
            </header>
            <Ratios {...panel} />
            <div className="dbx-well dbx-chart">
                <div className="vz-head">
                    <Segmented
                        label="Chart"
                        value={view}
                        onChange={setView}
                        items={[
                            {
                                id: 'due',
                                label: 'Deadlines',
                                icon: ChartSpline,
                            },
                            {
                                id: 'team',
                                label: 'Workload',
                                icon: ChartColumn,
                            },
                        ]}
                    />
                    <HelpTip label="How to read this chart">
                        {view === 'team'
                            ? 'Compare completed and outstanding task points for each colleague.'
                            : 'Points due each day, split into unfinished and finished tasks across all projects. The dashed line marks today.'}
                    </HelpTip>
                </div>
                <div key={view} className="vz-fade">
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
