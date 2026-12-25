import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import {
    UsersRound,
    Layers3,
    ClipboardCheck,
    Hourglass,
    CalendarDays,
    ChartNoAxesCombined,
    ArrowDownToLine,
    ChevronLeft,
    ChevronRight,
} from 'lucide-react';
import { Panel } from '@/components/design-system/Panel';
import { TabList } from '@/components/design-system/TabList';
import { Button } from '@/components/design-system/Button';
import { Combobox } from '@/components/design-system/Controls';
import { HelpTip } from '@/components/design-system/HelpTip';
import { useT } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import type { Organization } from '../../Components/types';
import '@Modules/Learning/resources/css/learning.css';
import '@Modules/Learning/resources/css/learning-overview.css';
import '@Modules/Learning/resources/css/learning-reports.css';

type Breakdown = {
    enrolled: number;
    completed: number;
    inProgress: number;
    notStarted: number;
};
type Cohort = Breakdown & {
    id: number;
    title: string;
    locale: string;
    facilitators: number;
    attendance: number | null;
    attendanceObservations: number;
    completion: number | null;
    attempts: number;
};
type Series = {
    id: number;
    title: string;
    weeks: { date: string; rate: number; observations: number }[];
};
type Filters = {
    days: number;
    course: number | null;
    cohort: number | null;
    locale: string;
};
type Report = {
    metrics: {
        enrolled: number;
        completed: number;
        awaiting: number;
        expiring: number;
    };
    breakdown: Breakdown;
    courses: (Breakdown & { title: string; locale: string })[];
    assessments: {
        title: string;
        course: string;
        attempts: number;
        average: number | null;
        passRate: number | null;
    }[];
    expiry: { id: number; name: string; title: string; endsAt: string }[];
    attendance: Series[];
    cohorts: {
        rows: Cohort[];
        total: number;
        page: number;
        perPage: number;
        lastPage: number;
    };
    options: {
        courses: { id: number; title: string }[];
        cohorts: { id: number; title: string }[];
        locales: string[];
    };
    filters: Filters;
    since: string;
    asOf: string;
};

function Stack({ data }: { data: Breakdown }) {
    const { t } = useT(),
        f = useFormat();
    const labels = [t('Completed'), t('In progress'), t('Not started')];
    return (
        <div className="lr-stack">
            {[data.completed, data.inProgress, data.notStarted].map(
                (count, i) => {
                    const ratio = data.enrolled ? count / data.enrolled : 0;
                    return (
                        count > 0 && (
                            <span
                                key={i}
                                className={'lr-series-' + i}
                                style={{ width: ratio * 100 + '%' }}
                                title={labels[i] + ': ' + f.number(count)}
                            >
                                {ratio >= 0.12 ? f.percent(ratio) : null}
                            </span>
                        )
                    );
                },
            )}
        </div>
    );
}

function Trend({ series }: { series: Series[] }) {
    const { t } = useT(),
        f = useFormat();
    const dates = [
        ...new Set(series.flatMap((s) => s.weeks.map((w) => w.date))),
    ].sort();
    if (!dates.length)
        return (
            <p className="lr-empty">
                {t('No attendance evidence in this period.')}
            </p>
        );
    const dateMs = (d: string) => Date.parse(d + 'T00:00:00Z');
    const first = dateMs(dates[0]),
        last = dateMs(dates[dates.length - 1]);
    const x = (d: string) =>
        last === first
            ? 250
            : 44 + (412 * (dateMs(d) - first)) / (last - first);
    const y = (rate: number) => 10 + (100 - rate) * 1.24;
    return (
        <div className="lr-trend">
            <svg
                viewBox="0 0 480 165"
                role="img"
                aria-label={t('Attendance trends by cohort')}
            >
                {[0, 25, 50, 75, 100].map((v) => (
                    <g key={v}>
                        <line
                            x1="44"
                            y1={y(v)}
                            x2="456"
                            y2={y(v)}
                            className="lr-gridline"
                        />
                        <text x="36" y={y(v) + 4} textAnchor="end">
                            {f.percent(v / 100)}
                        </text>
                    </g>
                ))}
                {dates
                    .filter(
                        (_, i) =>
                            i === 0 ||
                            i === dates.length - 1 ||
                            dates.length <= 7 ||
                            i % Math.ceil(dates.length / 5) === 0,
                    )
                    .map((d) => (
                        <text key={d} x={x(d)} y="153" textAnchor="middle">
                            {f.dateShort(d)}
                        </text>
                    ))}
                {series.map((s, i) => (
                    <g key={s.id} className={'lr-line lr-series-' + i}>
                        {s.weeks.map((w, j) => (
                            <g key={w.date}>
                                {j > 0 &&
                                    dateMs(w.date) -
                                        dateMs(s.weeks[j - 1].date) ===
                                        604800000 && (
                                        <line
                                            x1={x(s.weeks[j - 1].date)}
                                            y1={y(s.weeks[j - 1].rate)}
                                            x2={x(w.date)}
                                            y2={y(w.rate)}
                                        />
                                    )}
                                <circle cx={x(w.date)} cy={y(w.rate)} r="3">
                                    <title>
                                        {s.title} · {f.dateShort(w.date)} ·{' '}
                                        {f.percent(w.rate / 100)} (
                                        {f.number(w.observations)})
                                    </title>
                                </circle>
                            </g>
                        ))}
                    </g>
                ))}
            </svg>
            <div className="lr-legend">
                {series.map((s, i) => (
                    <span key={s.id}>
                        <i className={'lr-series-' + i} />
                        <span
                            className="lr-trend-name"
                            title={s.title + ' · #' + s.id}
                        >
                            {s.title} · #{s.id}
                        </span>
                        <b>
                            {f.percent(s.weeks[s.weeks.length - 1].rate / 100)}
                        </b>
                    </span>
                ))}
            </div>
        </div>
    );
}

export default function Reports({
    organization,
    report,
}: {
    organization: Organization;
    report: Report;
}) {
    const { t } = useT(),
        f = useFormat();
    const [tab, setTab] = useState<'courses' | 'assessments'>('courses');
    const base = '/work/' + organization.slug + '/learning',
        path = base + '/reports';
    const go = (
        changes: Partial<Filters> = {},
        page = 1,
        perPage = report.cohorts.perPage,
    ) =>
        router.get(
            path,
            { ...report.filters, ...changes, page, perPage },
            { preserveScroll: true, preserveState: true, replace: true },
        );
    const all = (label: string) => ({ value: '', label });
    const fmtRate = (n: number | null) =>
        n === null ? '—' : f.percent(n / 100);
    const values = [
        report.breakdown.completed,
        report.breakdown.inProgress,
        report.breakdown.notStarted,
    ];
    const ratios = values.map((n) =>
        report.metrics.enrolled ? (n / report.metrics.enrolled) * 100 : 0,
    );
    const legend = [t('Completed'), t('In progress'), t('Not started')];
    const url = new URLSearchParams();
    for (const [key, val] of Object.entries({
        ...report.filters,
        page: report.cohorts.page,
        perPage: report.cohorts.perPage,
        export: 1,
    }))
        if (val !== null) url.set(key, String(val));
    const metrics = [
        {
            label: t('Enrolments'),
            value: report.metrics.enrolled,
            Icon: UsersRound,
            tone: 'success',
            href: base + '/records',
        },
        {
            label: t('Completed'),
            value: report.metrics.completed,
            Icon: Layers3,
            tone: 'info',
            href: base + '/records',
        },
        {
            label: t('Awaiting review'),
            value: report.metrics.awaiting,
            Icon: ClipboardCheck,
            tone: 'violet',
            href: base + '/marking',
        },
        {
            label: t('Access expiring'),
            value: report.metrics.expiring,
            Icon: Hourglass,
            tone: 'warning',
            href: path + '#lr-expiry',
        },
    ];
    return (
        <main
            className="learning-workspace learning-reports op"
            data-workspace="delivery"
        >
            <Head title={t('Learning reports')} />
            <div className="lr-top">
                <div className="learning-desk-metrics">
                    {metrics.map(({ label, value, Icon, tone, href }) => (
                        <Link key={label} href={href}>
                            <span className={'v-icon-tile tone-' + tone}>
                                <Icon size={20} />
                            </span>
                            <span>
                                <small>{label}</small>
                                <strong>{f.number(value)}</strong>
                            </span>
                        </Link>
                    ))}
                </div>
                <a className="lr-attention v-panel" href="#lr-expiry">
                    <span className="lr-attention-icon">
                        <CalendarDays size={22} />
                    </span>
                    <span>
                        <strong>{t('Attention')}</strong>
                        <small>
                            {t('Access expires within 14 days')}:{' '}
                            {f.number(report.metrics.expiring)}
                        </small>
                    </span>
                    <ChevronRight size={16} />
                </a>
            </div>
            <div className="lr-filters">
                <Combobox
                    label={t('Reporting period')}
                    value={String(report.filters.days)}
                    options={[30, 90, 365].map((n) => ({
                        value: String(n),
                        label: t('Last :count days', { count: n }),
                    }))}
                    onChange={(v) => go({ days: Number(v) })}
                />
                <Combobox
                    label={t('Course')}
                    value={String(report.filters.course ?? '')}
                    options={[
                        all(t('All courses')),
                        ...report.options.courses.map((o) => ({
                            value: String(o.id),
                            label: o.title,
                        })),
                    ]}
                    onChange={(v) =>
                        go({ course: v ? Number(v) : null, cohort: null })
                    }
                />
                <Combobox
                    label={t('Cohort')}
                    value={String(report.filters.cohort ?? '')}
                    options={[
                        all(t('All cohorts')),
                        ...report.options.cohorts.map((o) => ({
                            value: String(o.id),
                            label: o.title + ' · #' + o.id,
                        })),
                    ]}
                    onChange={(v) => go({ cohort: v ? Number(v) : null })}
                />
                <Combobox
                    label={t('Language')}
                    value={report.filters.locale}
                    options={[
                        { value: 'all', label: t('All languages') },
                        ...report.options.locales.map((l) => ({
                            value: l,
                            label: l.toUpperCase(),
                        })),
                    ]}
                    onChange={(v) => go({ locale: v })}
                />
                <a className="v-button" href={path + '?' + url.toString()}>
                    <ArrowDownToLine size={15} />
                    {t('Export current page')}
                </a>
            </div>
            <div className="lr-columns">
                <div className="lr-left">
                    <TabList
                        id="lr-performance"
                        label={t('Learning reports')}
                        attached
                        value={tab}
                        onChange={setTab}
                        items={[
                            {
                                id: 'courses',
                                label: t('Course performance'),
                                icon: ChartNoAxesCombined,
                                panelId: 'lr-performance-panel',
                            },
                            {
                                id: 'assessments',
                                label: t('Assessment results'),
                                icon: ClipboardCheck,
                                panelId: 'lr-performance-panel',
                            },
                        ]}
                    />
                    <Panel
                        id="lr-performance-panel"
                        role="tabpanel"
                        aria-labelledby={'lr-performance-tab-' + tab}
                        className="lr-tab-panel"
                    >
                        {tab === 'courses' && (
                            <section className="lr-course">
                                <header>
                                    <h2>
                                        {t('Completion by course')}{' '}
                                        <small className="lr-label-note">
                                            {t('Top 3')}
                                        </small>
                                    </h2>
                                    <div className="lr-legend lr-inline">
                                        {legend.map((l, i) => (
                                            <span key={l}>
                                                <i
                                                    className={'lr-series-' + i}
                                                />
                                                {l}
                                            </span>
                                        ))}
                                    </div>
                                </header>
                                {report.courses.length ? (
                                    report.courses.map((c, i) => (
                                        <div className="lr-course-row" key={i}>
                                            <span>
                                                {c.title}
                                                <small>
                                                    {c.locale.toUpperCase()} ·{' '}
                                                    {f.number(c.enrolled)}
                                                </small>
                                            </span>
                                            <Stack data={c} />
                                        </div>
                                    ))
                                ) : (
                                    <p className="lr-empty">
                                        {t('No enrolments in this period.')}
                                    </p>
                                )}
                            </section>
                        )}
                        <section className="lr-assess">
                            <header>
                                <h2>{t('Assessment performance')}</h2>
                                <HelpTip label={t('Assessment performance')}>
                                    {t(
                                        'Released attempts in the period, using the latest corrected grades. Pass rates exclude attempts without a threshold.',
                                    )}
                                </HelpTip>
                            </header>
                            <div className="lr-table-scroll">
                                <table>
                                    <thead>
                                        <tr>
                                            <th>{t('Assessment')}</th>
                                            <th>{t('Course')}</th>
                                            <th>{t('Average score')}</th>
                                            <th>{t('Pass rate')}</th>
                                            <th>{t('Attempts')}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {(tab === 'courses'
                                            ? report.assessments.slice(0, 3)
                                            : report.assessments
                                        ).map((a, i) => (
                                            <tr key={i}>
                                                <td>{a.title}</td>
                                                <td>{a.course}</td>
                                                <td>{fmtRate(a.average)}</td>
                                                <td>
                                                    <span className="lr-badge">
                                                        {fmtRate(a.passRate)}
                                                    </span>
                                                </td>
                                                <td>{f.number(a.attempts)}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                            {!report.assessments.length && (
                                <p className="lr-empty">
                                    {t('No released results in this period.')}
                                </p>
                            )}
                        </section>
                    </Panel>
                </div>
                <div className="lr-right">
                    <Panel
                        title={t('Attendance trends by cohort')}
                        actions={
                            <HelpTip label={t('Attendance')}>
                                {t(
                                    'Latest attendance revisions; excused and unrecorded observations are excluded.',
                                )}
                            </HelpTip>
                        }
                    >
                        <Trend series={report.attendance} />
                    </Panel>
                    <div className="lr-right-bottom">
                        <Panel title={t('Completion breakdown')}>
                            <div className="lr-donut-row">
                                <div
                                    className="lr-donut"
                                    style={
                                        {
                                            '--lr-a': ratios[0] + '%',
                                            '--lr-b':
                                                ratios[0] + ratios[1] + '%',
                                        } as React.CSSProperties
                                    }
                                    data-empty={!report.metrics.enrolled}
                                >
                                    <div>
                                        <strong>
                                            {f.number(report.metrics.enrolled)}
                                        </strong>
                                        <small>{t('Enrolments')}</small>
                                    </div>
                                </div>
                                <div className="lr-legend">
                                    {legend.map((l, i) => (
                                        <span key={l}>
                                            <i className={'lr-series-' + i} />
                                            {l}
                                            <b>{f.number(values[i])}</b>
                                        </span>
                                    ))}
                                </div>
                            </div>
                        </Panel>
                        <Panel id="lr-expiry" title={t('Upcoming expiry')}>
                            {report.expiry.map((e) => (
                                <Link
                                    key={e.id}
                                    className="lr-expiry-row"
                                    href={base + '/completions/' + e.id}
                                >
                                    <span className="lr-avatar">
                                        {e.name.slice(0, 1).toUpperCase()}
                                    </span>
                                    <span>
                                        <strong>{e.name}</strong>
                                        <small>{e.title}</small>
                                    </span>
                                    <small>{f.dateShort(e.endsAt)}</small>
                                </Link>
                            ))}
                            {!report.expiry.length && (
                                <p className="lr-empty">
                                    {t('No access expiring soon.')}
                                </p>
                            )}
                        </Panel>
                    </div>
                </div>
            </div>
            <Panel
                title={t('Cohort performance')}
                description={f.date(report.since) + ' – ' + f.date(report.asOf)}
            >
                <div className="lr-table-scroll">
                    <table>
                        <thead>
                            <tr>
                                <th>{t('Cohort')}</th>
                                <th>{t('Course')}</th>
                                <th>{t('Facilitators')}</th>
                                <th>{t('Enrolments')}</th>
                                <th>{t('Attendance')}</th>
                                <th>{t('Completion')}</th>
                                <th>{t('Assessment evidence')}</th>
                                <th />
                            </tr>
                        </thead>
                        <tbody>
                            {report.cohorts.rows.map((c) => (
                                <tr key={c.id}>
                                    <td>
                                        <span className="lr-badge">
                                            #{c.id}
                                        </span>
                                    </td>
                                    <td>
                                        <Layers3 size={14} />
                                        {c.title}{' '}
                                        <small>{c.locale.toUpperCase()}</small>
                                    </td>
                                    <td>{f.number(c.facilitators)}</td>
                                    <td>{f.number(c.enrolled)}</td>
                                    <td>
                                        <div className="lr-rate">
                                            {fmtRate(c.attendance)}
                                            <span>
                                                <i
                                                    style={{
                                                        width:
                                                            (c.attendance ??
                                                                0) + '%',
                                                    }}
                                                />
                                            </span>
                                        </div>
                                    </td>
                                    <td>
                                        <div className="lr-rate">
                                            {fmtRate(c.completion)}
                                            <span>
                                                <i
                                                    data-blue
                                                    style={{
                                                        width:
                                                            (c.completion ??
                                                                0) + '%',
                                                    }}
                                                />
                                            </span>
                                        </div>
                                    </td>
                                    <td>
                                        <span className="lr-badge">
                                            {c.attempts
                                                ? f.number(c.attempts) +
                                                  ' · ' +
                                                  t('Available')
                                                : t('Unknown')}
                                        </span>
                                    </td>
                                    <td>
                                        <Link
                                            href={
                                                base +
                                                '/offerings?offering=' +
                                                c.id
                                            }
                                            aria-label={t('Open cohort')}
                                        >
                                            <ChevronRight size={16} />
                                        </Link>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                {!report.cohorts.rows.length && (
                    <p className="lr-empty">
                        {t('No cohorts match these filters.')}
                    </p>
                )}
                <div className="lr-footer">
                    <small>
                        {f.number(report.cohorts.total)} {t('Cohorts')}
                    </small>
                    <span />
                    <Button
                        disabled={report.cohorts.page <= 1}
                        onClick={() => go({}, report.cohorts.page - 1)}
                        aria-label={t('Previous page')}
                    >
                        <ChevronLeft size={15} />
                    </Button>
                    <small>
                        {report.cohorts.page} / {report.cohorts.lastPage}
                    </small>
                    <Button
                        disabled={
                            report.cohorts.page >= report.cohorts.lastPage
                        }
                        onClick={() => go({}, report.cohorts.page + 1)}
                        aria-label={t('Next page')}
                    >
                        <ChevronRight size={15} />
                    </Button>
                    <Combobox
                        label={t('Rows per page')}
                        value={String(report.cohorts.perPage)}
                        options={[5, 10, 20, 50].map((n) => ({
                            value: String(n),
                            label: f.number(n),
                        }))}
                        onChange={(v) => go({}, 1, Number(v))}
                    />
                </div>
            </Panel>
        </main>
    );
}
