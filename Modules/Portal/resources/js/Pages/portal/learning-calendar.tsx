import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import {
    CalendarDays,
    ChevronLeft,
    ChevronRight,
    GraduationCap,
    ClipboardList,
    FolderKanban,
    Clock,
    ArrowUpRight,
    List,
    Download,
} from 'lucide-react';
import { ClientShell } from '../../Components/ClientShell';
import { Button } from '@/components/design-system/Button';
import { Panel } from '@/components/design-system/Panel';
import { TabList } from '@/components/design-system/TabList';
import { Combobox, CheckboxField } from '@/components/design-system/Controls';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import {
    classifyTiming,
    layoutTimed,
    timedLabel,
    visibleHours,
    type CalendarEntry,
} from '@/pages/dashboard/calendar-logic';
import '@/pages/dashboard/calendar.css';
import '@Modules/Portal/resources/css/learning-calendar.css';

type View = 'month' | 'week' | 'day' | 'agenda';
type Entry = CalendarEntry & {
    course: string | null;
    status: string;
    mode: string | null;
    deadlineUtc?: string | null;
    icsHref: string | null;
};
type Calendar = {
    today: string;
    anchor: string;
    first: string;
    last: string;
    previous: string | null;
    next: string | null;
    view: View;
    timezone: string;
    entries: Entry[];
    truncated: boolean;
};
const civil = (date: string) => new Date(date + 'T12:00:00Z');
function daysBetween(first: string, last: string) {
    const result: string[] = [];
    const date = civil(first);
    while (date.toISOString().slice(0, 10) <= last && result.length < 42) {
        result.push(date.toISOString().slice(0, 10));
        date.setUTCDate(date.getUTCDate() + 1);
    }
    return result;
}
export default function LearningCalendar({
    calendar,
    projects,
    commerceOrdersUrl,
}: {
    calendar: Calendar;
    projects: { url: string; name: string }[];
    commerceOrdersUrl: string | null;
}) {
    const { t, tc } = useT(),
        f = useFormat();
    const key = calendar.view + calendar.anchor + calendar.timezone;
    const [selection, setSelection] = useState<{
            period: string;
            day: string;
            item?: string;
        } | null>(null),
        [filters, setFilters] = useState({
            learning: true,
            goal: true,
            delivery: true,
        }),
        [fullDay, setFullDay] = useState(false);
    const selectedDate =
        selection?.period === key ? selection.day : calendar.anchor;
    const entries = calendar.entries.filter((e) =>
        e.kind === 'learning'
            ? filters.learning
            : e.kind === 'goal'
              ? filters.goal
              : filters.delivery,
    );
    const days = daysBetween(calendar.first, calendar.last);
    // Preserve an overflow week when it contains real entries; otherwise use only the civil month’s visible weeks.
    const monthDays =
        days.length === 42 &&
        days
            .slice(35)
            .every(
                (day) =>
                    day.slice(0, 7) !== calendar.anchor.slice(0, 7) &&
                    !calendar.entries.some((e) => e.date === day),
            )
            ? days.slice(0, 35)
            : days;
    const rows = new Map<string, Entry[]>();
    for (const e of entries) {
        rows.set(e.date, [...(rows.get(e.date) ?? []), e]);
    }
    const df = (date: string, options: Intl.DateTimeFormatOptions) =>
        new Intl.DateTimeFormat(f.locale, {
            ...options,
            timeZone: 'UTC',
        }).format(civil(date));
    const title =
        calendar.view === 'month'
            ? df(calendar.anchor, { month: 'long', year: 'numeric' })
            : calendar.view === 'day'
              ? df(calendar.anchor, { dateStyle: 'full' })
              : df(calendar.first, { day: 'numeric', month: 'short' }) +
                ' – ' +
                df(calendar.last, {
                    day: 'numeric',
                    month: 'short',
                    year: 'numeric',
                });
    const visit = (view: View, anchor: string, timezone = calendar.timezone) =>
        router.get(
            '/portal/learning/calendar',
            { view, anchor, timezone },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    const select = (day: string, item?: string) =>
        setSelection({ period: key, day, item });
    const label = (e: Entry) =>
        t(
            e.kind === 'learning'
                ? 'Learning session'
                : e.kind === 'goal'
                  ? 'Assessment deadline'
                  : 'Project deadline',
        );
    const icon = (e: Entry) =>
        e.kind === 'learning'
            ? GraduationCap
            : e.kind === 'goal'
              ? ClipboardList
              : FolderKanban;
    const meta = (e: Entry) =>
        timedLabel(e, f.locale) ??
        (e.deadlineUtc
            ? new Intl.DateTimeFormat(f.locale, {
                  timeStyle: 'short',
                  timeZone: calendar.timezone,
              }).format(new Date(e.deadlineUtc))
            : t('Due date'));
    function event(e: Entry, compact = false) {
        const Icon = icon(e);
        return (
            <Button
                key={e.key}
                variant="ghost"
                className={
                    'mc-event mc-' +
                    e.kind +
                    (compact ? ' mc-event-compact mc-month-event' : '')
                }
                aria-label={e.title + ' · ' + label(e) + ' · ' + meta(e)}
                onClick={() => select(e.date, e.key)}
                aria-pressed={selection?.item === e.key}
            >
                <Icon size={15} />
                <span className="mc-event-copy">
                    <strong>{e.title}</strong>
                    <small hidden={compact && e.status !== 'cancelled'}>
                        {meta(e)}
                        {e.status === 'cancelled' ? ' · ' + t('Cancelled') : ''}
                    </small>
                </span>
            </Button>
        );
    }
    const [firstHour, lastHour] = visibleHours(entries, fullDay),
        hours = Array.from(
            { length: lastHour - firstHour + 1 },
            (_, i) => firstHour + i,
        ),
        allSlots = layoutTimed(entries),
        slots = allSlots.filter(
            (s) => s.start >= firstHour * 60 && s.end <= lastHour * 60,
        ),
        outside = allSlots.filter(
            (s) => s.start < firstHour * 60 || s.end > lastHour * 60,
        );
    const dateButton = (day: string, full = false) => (
        <Button
            variant="ghost"
            className="mc-date-button"
            aria-current={day === calendar.today ? 'date' : undefined}
            aria-pressed={day === selectedDate}
            aria-label={df(day, { dateStyle: 'full' })}
            onClick={() => select(day)}
        >
            {df(
                day,
                full
                    ? { weekday: 'short', day: 'numeric', month: 'short' }
                    : { day: 'numeric' },
            )}
        </Button>
    );
    const zones = Array.from(
        new Set([
            calendar.timezone,
            f.timeZone,
            'UTC',
            ...Intl.supportedValuesOf('timeZone'),
        ]),
    );
    const gridStyle = {
        gridTemplateColumns:
            'var(--mc-clock) repeat(' + days.length + ',minmax(0,1fr))',
    };
    return (
        <ClientShell
            title={t('Calendar')}
            projects={projects}
            commerceOrdersUrl={commerceOrdersUrl}
            learningUrl="/portal/learning"
        >
            <div className="client-learning-workspace learning-calendar mc-wrap">
                <Panel className="learning-calendar-heading">
                    <div className="learning-calendar-heading-inner">
                        <span className="v-icon-tile tone-success">
                            <GraduationCap size={24} />
                        </span>
                        <div>
                            <h1>{t('Calendar')}</h1>
                            <p>
                                {t(
                                    'Learning sessions, assessment deadlines and project dates.',
                                )}
                            </p>
                        </div>
                    </div>
                </Panel>
                <div className="learning-calendar-filters">
                    <CheckboxField
                        label={t('My learning')}
                        checked={filters.learning}
                        onChange={(value) =>
                            setFilters({ ...filters, learning: value })
                        }
                    />
                    <CheckboxField
                        label={t('Projects')}
                        checked={filters.delivery}
                        onChange={(value) =>
                            setFilters({ ...filters, delivery: value })
                        }
                    />
                    <CheckboxField
                        label={t('Deadlines')}
                        checked={filters.goal}
                        onChange={(value) =>
                            setFilters({ ...filters, goal: value })
                        }
                    />
                    <span className="learning-spacer" />
                    <Combobox
                        label={t('Timezone')}
                        options={zones}
                        value={calendar.timezone}
                        onChange={(zone) =>
                            visit(calendar.view, calendar.anchor, zone)
                        }
                    />
                </div>
                <div className="mc-toolbar">
                    <div className="mc-nav">
                        <Button
                            size="sm"
                            aria-label={t('Previous')}
                            disabled={!calendar.previous}
                            onClick={() =>
                                calendar.previous &&
                                visit(calendar.view, calendar.previous)
                            }
                        >
                            <ChevronLeft size={17} />
                        </Button>
                        <Button
                            size="sm"
                            onClick={() => visit(calendar.view, calendar.today)}
                        >
                            {t('Today')}
                        </Button>
                        <Button
                            size="sm"
                            aria-label={t('Next')}
                            disabled={!calendar.next}
                            onClick={() =>
                                calendar.next &&
                                visit(calendar.view, calendar.next)
                            }
                        >
                            <ChevronRight size={17} />
                        </Button>
                        <strong>{title}</strong>
                    </div>
                    <TabList
                        id="learning-calendar-views"
                        label={t('Calendar')}
                        attached
                        value={calendar.view}
                        items={[
                            {
                                id: 'month',
                                label: t('Month'),
                                icon: CalendarDays,
                            },
                            {
                                id: 'week',
                                label: t('Week'),
                                icon: CalendarDays,
                            },
                            { id: 'day', label: t('Day'), icon: Clock },
                            { id: 'agenda', label: t('Agenda'), icon: List },
                        ]}
                        onChange={(view) => visit(view, selectedDate)}
                    />
                </div>
                {calendar.truncated && (
                    <p role="status">
                        {t('This page shows part of the calendar results.')}
                    </p>
                )}
                <div className="mc-workbench">
                    <div className="mc-main">
                        {calendar.view === 'month' && (
                            <div className="mc-days mc-month">
                                {days.slice(0, 7).map((day) => (
                                    <div key={day} className="mc-weekday">
                                        {df(day, { weekday: 'short' })}
                                    </div>
                                ))}
                                {monthDays.map((day) => (
                                    <section
                                        className="mc-day"
                                        key={day}
                                        data-selected={
                                            day === selectedDate || undefined
                                        }
                                        data-today={
                                            day === calendar.today || undefined
                                        }
                                        data-outside={
                                            day.slice(0, 7) !==
                                                calendar.anchor.slice(0, 7) ||
                                            undefined
                                        }
                                        data-empty={
                                            !rows.get(day)?.length || undefined
                                        }
                                    >
                                        {dateButton(day)}
                                        {(rows.get(day) ?? [])
                                            .slice(0, 2)
                                            .map((e) => event(e, true))}
                                        {(rows.get(day)?.length ?? 0) > 2 && (
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                className="mc-more"
                                                onClick={() => select(day)}
                                            >
                                                {t(':count more tasks', {
                                                    count:
                                                        (rows.get(day)
                                                            ?.length ?? 0) - 2,
                                                })}
                                            </Button>
                                        )}
                                    </section>
                                ))}
                            </div>
                        )}
                        {calendar.view === 'agenda' && (
                            <div className="mc-agenda">
                                {days
                                    .filter((day) => rows.has(day))
                                    .map((day) => (
                                        <section
                                            className="mc-agenda-row"
                                            key={day}
                                            data-selected={
                                                day === selectedDate ||
                                                undefined
                                            }
                                        >
                                            <div className="mc-agenda-date">
                                                {dateButton(day, true)}
                                            </div>
                                            <div className="mc-agenda-events">
                                                {rows
                                                    .get(day)
                                                    ?.map((e) => event(e))}
                                            </div>
                                        </section>
                                    ))}
                                {!entries.length && (
                                    <Panel>
                                        <p>
                                            {t(
                                                'No scheduled entries in this period.',
                                            )}
                                        </p>
                                    </Panel>
                                )}
                            </div>
                        )}
                        {(calendar.view === 'week' ||
                            calendar.view === 'day') && (
                            <div
                                className="mc-schedule"
                                data-single={
                                    calendar.view === 'day' || undefined
                                }
                            >
                                <div
                                    className="mc-schedule-head"
                                    style={gridStyle}
                                >
                                    <span />
                                    {days.map((day) => (
                                        <div
                                            key={day}
                                            data-selected={
                                                day === selectedDate ||
                                                undefined
                                            }
                                        >
                                            {dateButton(day, true)}
                                        </div>
                                    ))}
                                </div>
                                <Panel
                                    title={t('Dated tasks and deadlines')}
                                    className="mc-dated-panel"
                                >
                                    <div
                                        className="mc-dated-columns"
                                        style={gridStyle}
                                    >
                                        <small>{t('All day')}</small>
                                        {days.map((day) => (
                                            <div
                                                className="mc-dated-day"
                                                key={day}
                                            >
                                                {(rows.get(day) ?? [])
                                                    .filter(
                                                        (e) =>
                                                            classifyTiming(e)
                                                                .type ===
                                                            'dated',
                                                    )
                                                    .map((e) => event(e, true))}
                                            </div>
                                        ))}
                                    </div>
                                </Panel>
                                <Panel
                                    title={t('Learning sessions')}
                                    actions={
                                        <Button
                                            size="sm"
                                            onClick={() => setFullDay(!fullDay)}
                                        >
                                            {t(
                                                fullDay
                                                    ? 'Focus hours'
                                                    : 'Full day',
                                            )}
                                        </Button>
                                    }
                                    className="mc-timed-panel"
                                >
                                    <div
                                        className="mc-time-grid"
                                        role="region"
                                        tabIndex={0}
                                        aria-label={t('Learning sessions')}
                                        style={gridStyle}
                                    >
                                        <div className="mc-clock-hours">
                                            {hours.map((hour) => (
                                                <span
                                                    key={hour}
                                                    style={{
                                                        top:
                                                            ((hour -
                                                                firstHour) /
                                                                (lastHour -
                                                                    firstHour)) *
                                                                100 +
                                                            '%',
                                                    }}
                                                >
                                                    {String(hour % 24).padStart(
                                                        2,
                                                        '0',
                                                    )}
                                                    :00
                                                </span>
                                            ))}
                                        </div>
                                        {days.map((day) => (
                                            <div
                                                key={day}
                                                className="mc-time-column"
                                                style={{
                                                    height:
                                                        (lastHour - firstHour) *
                                                            64 +
                                                        'px',
                                                }}
                                            >
                                                {hours.map((hour) => (
                                                    <span
                                                        className="mc-time-line"
                                                        key={hour}
                                                        aria-hidden="true"
                                                        style={{
                                                            top:
                                                                ((hour -
                                                                    firstHour) /
                                                                    (lastHour -
                                                                        firstHour)) *
                                                                    100 +
                                                                '%',
                                                        }}
                                                    />
                                                ))}
                                                {slots
                                                    .filter(
                                                        (s) =>
                                                            s.entry.date ===
                                                            day,
                                                    )
                                                    .map((s) => (
                                                        <div
                                                            key={s.entry.key}
                                                            className="mc-time-slot"
                                                            style={{
                                                                top:
                                                                    ((s.start -
                                                                        firstHour *
                                                                            60) /
                                                                        ((lastHour -
                                                                            firstHour) *
                                                                            60)) *
                                                                        100 +
                                                                    '%',
                                                                height:
                                                                    ((s.end -
                                                                        s.start) /
                                                                        ((lastHour -
                                                                            firstHour) *
                                                                            60)) *
                                                                        100 +
                                                                    '%',
                                                                left:
                                                                    (s.lane /
                                                                        s.lanes) *
                                                                        100 +
                                                                    '%',
                                                                width:
                                                                    100 /
                                                                        s.lanes +
                                                                    '%',
                                                            }}
                                                        >
                                                            {event(
                                                                s.entry,
                                                                true,
                                                            )}
                                                        </div>
                                                    ))}
                                            </div>
                                        ))}
                                    </div>
                                    {outside.length > 0 && (
                                        <div className="mc-special mc-outside-hours">
                                            <strong>
                                                {t('Outside focus hours')}
                                            </strong>
                                            {outside.map((s) => event(s.entry))}
                                        </div>
                                    )}
                                    {entries
                                        .filter(
                                            (e) =>
                                                classifyTiming(e).type ===
                                                'special',
                                        )
                                        .map((e) => event(e))}
                                </Panel>
                            </div>
                        )}
                        <div className="learning-calendar-legend">
                            {[
                                ['learning', 'Learning session'],
                                ['goal', 'Assessment deadline'],
                                ['delivery', 'Project deadline'],
                            ].map(([kind, text]) => (
                                <span key={kind} className={'mc-' + kind}>
                                    <i />
                                    {t(text)}
                                </span>
                            ))}
                        </div>
                    </div>
                    <aside className="mc-aside">
                        <Panel
                            title={df(selectedDate, { dateStyle: 'full' })}
                            description={
                                tc(
                                    ':count item|:count items',
                                    rows.get(selectedDate)?.length ?? 0,
                                ) +
                                ' · ' +
                                calendar.timezone
                            }
                            className="learning-calendar-agenda"
                        >
                            <div className="learning-calendar-detail">
                                {(rows.get(selectedDate) ?? []).map((e) => {
                                    const Icon = icon(e);
                                    return (
                                        <section
                                            key={e.key}
                                            className={
                                                'learning-calendar-item mc-' +
                                                e.kind
                                            }
                                            data-selected={
                                                selection?.item === e.key
                                            }
                                        >
                                            <div className="learning-calendar-item-head">
                                                <span
                                                    className={
                                                        'v-icon-tile is-sm ' +
                                                        (e.kind === 'learning'
                                                            ? 'tone-success'
                                                            : e.kind === 'goal'
                                                              ? 'tone-warning'
                                                              : 'tone-info')
                                                    }
                                                >
                                                    <Icon size={18} />
                                                </span>
                                                <div>
                                                    <strong>{e.title}</strong>
                                                    <small>
                                                        {label(e)} · {meta(e)}
                                                    </small>
                                                </div>
                                            </div>
                                            {e.course && (
                                                <small>{e.course}</small>
                                            )}
                                            {e.status === 'cancelled' && (
                                                <strong>
                                                    {t('Cancelled')}
                                                </strong>
                                            )}
                                            <div className="mc-detail-actions">
                                                {e.href && (
                                                    <Link
                                                        className="learning-register-course-link"
                                                        href={e.href}
                                                    >
                                                        {t(
                                                            e.kind ===
                                                                'learning'
                                                                ? 'View session'
                                                                : e.kind ===
                                                                    'goal'
                                                                  ? 'Open assessment'
                                                                  : 'View project',
                                                        )}{' '}
                                                        <ArrowUpRight
                                                            size={14}
                                                        />
                                                    </Link>
                                                )}
                                                {e.icsHref && (
                                                    <a
                                                        className="learning-register-course-link"
                                                        href={e.icsHref}
                                                        title={t(
                                                            'Downloaded calendar events do not update automatically.',
                                                        )}
                                                    >
                                                        <Download size={14} />
                                                        {t('Add to calendar')}
                                                    </a>
                                                )}
                                            </div>
                                        </section>
                                    );
                                })}
                                {!rows.get(selectedDate)?.length && (
                                    <p>
                                        {t(
                                            'No scheduled entries in this period.',
                                        )}
                                    </p>
                                )}
                            </div>
                        </Panel>
                    </aside>
                </div>
            </div>
        </ClientShell>
    );
}
