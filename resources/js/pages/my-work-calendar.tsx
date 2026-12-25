import { Button } from '@/components/design-system/Button';
import { DateField } from '@/components/design-system/DateField';
import { HelpTip } from '@/components/design-system/HelpTip';
import { Panel } from '@/components/design-system/Panel';
import { TabList } from '@/components/design-system/TabList';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    ArrowUpRight,
    CalendarDays,
    ChevronLeft,
    ChevronRight,
    ClipboardList,
    Clock,
    Flag,
    List,
    Megaphone,
    Target,
    GraduationCap,
} from 'lucide-react';
import { useId, useRef, useState } from 'react';
import {
    PersonalCalendarSharing,
    CalendarTaskAction,
    useCalendarSharing,
} from './dashboard/personal-calendar-sharing';
import {
    calendarOrigin,
    calendarReturnUrl,
    classifyTiming,
    layoutTimed,
    timedLabel,
    visibleHours,
    type CalendarEntry,
    type CalendarKind,
} from './dashboard/calendar-logic';
import './dashboard/personal-work.css';
import './dashboard/calendar.css';

type View = 'month' | 'week' | 'agenda' | 'day';
type Props = {
    organization: { name: string; slug: string };
    today: string;
    anchor: string;
    first: string;
    last: string;
    previous: string | null;
    next: string | null;
    view: View;
    entries: CalendarEntry[];
    googleCalendarAvailable?: boolean;
    paged: boolean;
    nextPageToken: string | null;
};
const kinds = {
    personal: { label: 'Personal task', icon: ClipboardList },
    delivery: { label: 'Assigned task', icon: Flag },
    goal: { label: 'Objective', icon: Target },
    marketing: { label: 'Campaign', icon: Megaphone },
    learning: { label: 'Learning session', icon: GraduationCap },
};
const kindKeys: CalendarKind[] = [
    'personal',
    'delivery',
    'goal',
    'marketing',
    'learning',
];
const civil = (date: string) => new Date(date + 'T12:00:00Z');
function windowDays(first: string, last: string) {
    const days: string[] = [];
    const date = civil(first);
    while (date.toISOString().slice(0, 10) <= last && days.length < 42) {
        days.push(date.toISOString().slice(0, 10));
        date.setUTCDate(date.getUTCDate() + 1);
    }
    return days;
}

export default function MyWorkCalendar(props: Props) {
    const { t } = useT();
    const fmt = useFormat();
    const { url } = usePage();
    const origin = calendarOrigin(
        new URLSearchParams(url.split('?')[1] ?? ''),
        true,
    );
    const back = calendarReturnUrl(props.organization.slug, origin);
    const calendar = useCalendarSharing(
        props.organization.slug,
        props.googleCalendarAvailable === true,
    );
    const base = '/work/' + props.organization.slug + '/my-work/calendar';
    const tabId = useId();
    const dateInspector = useRef<HTMLElement>(null);
    const taskInspector = useRef<HTMLElement>(null);
    const revealInspector = (task = false) => {
        if (window.matchMedia('(max-width: 760px)').matches)
            requestAnimationFrame(() =>
                (task ? taskInspector : dateInspector).current?.scrollIntoView({
                    block: 'start',
                }),
            );
    };
    const [selection, setSelection] = useState<{
        period: string;
        date: string;
        key?: string;
    } | null>(null);
    const [fullDay, setFullDay] = useState(false);
    const period =
        props.view +
        ':' +
        props.anchor +
        ':' +
        (props.paged ? 'page' : 'first');
    const selectedDate =
        selection?.period === period &&
        selection.date >= props.first &&
        selection.date <= props.last
            ? selection.date
            : props.anchor;
    const selected =
        selection?.period === period
            ? props.entries.find((entry) => entry.key === selection.key)
            : undefined;
    const selectDate = (date: string) => setSelection({ period, date });
    const selectEntry = (entry: CalendarEntry) =>
        setSelection({ period, date: entry.date, key: entry.key });
    const visit = (view: View, anchor: string, cursor?: string) => {
        setSelection(null);
        setFullDay(false);
        router.get(
            base,
            {
                ...Object.fromEntries(origin),
                view,
                anchor,
                ...(cursor ? { cursor } : {}),
            },
            { preserveScroll: true },
        );
    };
    const days = windowDays(props.first, props.last);
    const rows = new Map<string, CalendarEntry[]>();
    for (const entry of props.entries) {
        const items = rows.get(entry.date) ?? [];
        items.push(entry);
        rows.set(entry.date, items);
    }
    for (const items of rows.values()) {
        items.sort((a, b) => {
            const at = classifyTiming(a),
                bt = classifyTiming(b);
            const order = (v: ReturnType<typeof classifyTiming>) =>
                v.type === 'dated' ? -1 : v.type === 'grid' ? v.start : 1441;
            return order(at) - order(bt) || a.key.localeCompare(b.key);
        });
    }
    const df = (date: string, options: Intl.DateTimeFormatOptions) =>
        new Intl.DateTimeFormat(fmt.locale, {
            ...options,
            timeZone: 'UTC',
        }).format(civil(date));
    const header =
        props.view === 'month'
            ? df(props.anchor, { month: 'long', year: 'numeric' })
            : props.view === 'day'
              ? df(props.anchor, { dateStyle: 'full' })
              : df(props.first, { day: 'numeric', month: 'short' }) +
                ' – ' +
                df(props.last, {
                    day: 'numeric',
                    month: 'short',
                    year: 'numeric',
                });
    const partial = props.paged || !!props.nextPageToken;
    const timedHeading = props.entries.some((e) => e.kind === 'learning')
        ? 'Timed work and sessions'
        : 'Timed personal tasks';
    const timing = (entry: CalendarEntry) => timedLabel(entry, fmt.locale);
    function entryMeta(entry: CalendarEntry) {
        const time = timing(entry);
        if (time) return time + ' · ' + entry.timezone;
        if (classifyTiming(entry).type === 'special')
            return t('Timing unavailable');
        return t(
            entry.kind === 'personal'
                ? 'All day'
                : entry.kind === 'marketing'
                  ? 'Launch date'
                  : 'Due date',
        );
    }
    function entryButton(entry: CalendarEntry, compact = false, month = false) {
        const Icon = kinds[entry.kind].icon;
        return (
            <Button
                key={entry.key}
                variant="ghost"
                className={
                    'mc-event mc-' +
                    entry.kind +
                    (compact ? ' mc-event-compact' : '') +
                    (month ? ' mc-month-event' : '')
                }
                aria-pressed={selected?.key === entry.key}
                aria-label={
                    entry.title +
                    ' · ' +
                    t(kinds[entry.kind].label) +
                    ' · ' +
                    entryMeta(entry)
                }
                title={entry.title + ' · ' + entryMeta(entry)}
                onClick={() => {
                    selectEntry(entry);
                    revealInspector(true);
                }}
            >
                <Icon size={15} aria-hidden="true" />
                <span className="mc-event-copy">
                    <strong>{entry.title}</strong>
                    <small>
                        {month && timing(entry)
                            ? timing(entry)
                            : entryMeta(entry)}
                    </small>
                </span>
            </Button>
        );
    }
    function dayTitle(day: string, full = false, agenda = false) {
        return (
            <Button
                variant="ghost"
                className="mc-date-button"
                onClick={() => selectDate(day)}
                aria-pressed={selectedDate === day}
                aria-current={day === props.today ? 'date' : undefined}
                aria-label={df(day, { dateStyle: 'full' })}
            >
                <span className="mc-day-desktop">
                    {df(
                        day,
                        full
                            ? {
                                  ...(agenda
                                      ? {}
                                      : { weekday: 'short' as const }),
                                  day: 'numeric',
                                  month: 'short',
                              }
                            : {
                                  day: 'numeric',
                                  ...(day.slice(0, 7) !==
                                      props.anchor.slice(0, 7) ||
                                  day.slice(-2) === '01'
                                      ? { month: 'short' as const }
                                      : {}),
                              },
                    )}
                </span>
                <span className="mc-day-stack">
                    {df(day, {
                        ...(agenda ? {} : { weekday: 'short' as const }),
                        day: 'numeric',
                        month: 'short',
                    })}
                </span>
            </Button>
        );
    }
    function dayCell(day: string, compact = false) {
        const items = rows.get(day) ?? [];
        return (
            <section
                className="mc-day"
                key={day}
                aria-label={df(day, { dateStyle: 'full' })}
                data-today={day === props.today || undefined}
                data-selected={day === selectedDate || undefined}
                data-empty={!items.length || undefined}
                data-outside={
                    (props.view === 'month' &&
                        day.slice(0, 7) !== props.anchor.slice(0, 7)) ||
                    undefined
                }
            >
                {dayTitle(day)}
                {(compact ? items.slice(0, 2) : items).map((entry) =>
                    entryButton(entry, compact, compact),
                )}
                {compact && items.length > 2 && (
                    <Button
                        size="sm"
                        variant="ghost"
                        className="mc-more"
                        onClick={() => {
                            selectDate(day);
                            revealInspector();
                        }}
                    >
                        {t(':count more tasks', { count: items.length - 2 })}
                    </Button>
                )}
            </section>
        );
    }
    const miniFirst = civil(props.anchor.slice(0, 7) + '-01');
    miniFirst.setUTCDate(
        miniFirst.getUTCDate() - ((miniFirst.getUTCDay() + 6) % 7),
    );
    const miniLast = civil(miniFirst.toISOString().slice(0, 10));
    miniLast.setUTCDate(miniLast.getUTCDate() + 41);
    const miniDays = windowDays(
        miniFirst.toISOString().slice(0, 10),
        miniLast.toISOString().slice(0, 10),
    );
    function moveMiniMonth(delta: number) {
        const day = civil(props.anchor.slice(0, 7) + '-01');
        day.setUTCMonth(day.getUTCMonth() + delta);
        const value = day.toISOString().slice(0, 10);
        if (value >= '1900-01-01' && value <= '2100-12-31')
            visit('agenda', value);
    }
    const [firstHour, lastHour] = visibleHours(props.entries, fullDay);
    const hours = Array.from(
        { length: lastHour - firstHour + 1 },
        (_, index) => index + firstHour,
    );
    const slots = layoutTimed(props.entries);
    const visibleSlots = slots.filter(
        (slot) => slot.start >= firstHour * 60 && slot.end <= lastHour * 60,
    );
    const outsideSlots = slots.filter(
        (slot) => slot.start < firstHour * 60 || slot.end > lastHour * 60,
    );
    const special = props.entries.filter(
        (entry) => classifyTiming(entry).type === 'special',
    );
    const hourLabel = (hour: number) =>
        hour === 24
            ? fmt.number(24) + ':00'
            : new Intl.DateTimeFormat(fmt.locale, {
                  timeZone: 'UTC',
                  hour: '2-digit',
                  minute: '2-digit',
                  hourCycle: 'h23',
              }).format(new Date(Date.UTC(2026, 0, 1, hour)));
    const showGrid = props.view === 'week' || props.view === 'day';
    const selectedItems = rows.get(selectedDate) ?? [];
    const selectedIcon = selected ? kinds[selected.kind].icon : CalendarDays;
    const SelectedIcon = selectedIcon;

    return (
        <div className="mc-wrap" data-workspace="delivery">
            <Head title={t('Calendar')} />
            <div className="mc-toolbar">
                <Link className="v-button v-secondary v-size-md" href={back}>
                    <ChevronLeft size={16} />
                    {t('Back to My work')}
                </Link>
                <div className="mc-period">
                    <CalendarDays size={19} aria-hidden="true" />
                    <strong>{header}</strong>
                    <HelpTip label={t('Calendar')}>
                        {t(
                            'Personal tasks, assigned work, objectives and permitted campaign dates appear together.',
                        )}
                    </HelpTip>
                </div>
                <div className="mc-nav">
                    <Button
                        size="sm"
                        disabled={!props.previous}
                        aria-label={t('Previous period')}
                        onClick={() =>
                            props.previous && visit(props.view, props.previous)
                        }
                    >
                        <ChevronLeft size={16} />
                    </Button>
                    <Button
                        size="sm"
                        onClick={() => visit(props.view, props.today)}
                    >
                        {t('Today')}
                    </Button>
                    <Button
                        size="sm"
                        disabled={!props.next}
                        aria-label={t('Next period')}
                        onClick={() =>
                            props.next && visit(props.view, props.next)
                        }
                    >
                        <ChevronRight size={16} />
                    </Button>
                    <DateField
                        required
                        label={t('Jump to date')}
                        value={props.anchor}
                        onChange={(value) => {
                            if (value >= '1900-01-01' && value <= '2100-12-31')
                                visit(props.view, value);
                        }}
                    />
                </div>
            </div>
            <div className="ew-tab-frame mc-frame">
                <TabList
                    id={tabId}
                    label={t('Calendar view')}
                    value={props.view}
                    attached
                    items={[
                        {
                            id: 'month',
                            label: t('Month'),
                            icon: CalendarDays,
                            panelId: tabId + '-panel',
                        },
                        {
                            id: 'week',
                            label: t('Week'),
                            icon: CalendarDays,
                            panelId: tabId + '-panel',
                        },
                        {
                            id: 'agenda',
                            label: t('Agenda'),
                            icon: List,
                            panelId: tabId + '-panel',
                        },
                        {
                            id: 'day',
                            label: t('Day'),
                            icon: Clock,
                            panelId: tabId + '-panel',
                        },
                    ]}
                    onChange={(value) =>
                        visit(
                            value,
                            selectedDate >= '1900-01-01' &&
                                selectedDate <= '2100-12-31'
                                ? selectedDate
                                : props.anchor,
                        )
                    }
                />
                <div
                    className="ew-tab-panel mc-panel"
                    id={tabId + '-panel'}
                    role="tabpanel"
                    aria-labelledby={tabId + '-tab-' + props.view}
                >
                    {partial && (
                        <p className="mc-quiet" role="status">
                            {t('This page shows part of the calendar results.')}
                        </p>
                    )}
                    {!props.entries.length && (
                        <p className="mc-quiet">
                            {t(
                                partial
                                    ? 'No entries on this page'
                                    : 'No scheduled entries in this period.',
                            )}
                        </p>
                    )}
                    <div className="mc-workbench">
                        <div className="mc-main">
                            {props.view === 'month' && (
                                <div className="mc-days mc-month">
                                    {days.slice(0, 7).map((day) => (
                                        <div className="mc-weekday" key={day}>
                                            {df(day, { weekday: 'short' })}
                                        </div>
                                    ))}
                                    {days.map((day) => dayCell(day, true))}
                                </div>
                            )}
                            {props.view === 'agenda' && (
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
                                                    {dayTitle(day, true, true)}
                                                    <strong>
                                                        {df(day, {
                                                            weekday: 'long',
                                                        })}
                                                    </strong>
                                                </div>
                                                <div className="mc-agenda-events">
                                                    {(rows.get(day) ?? []).map(
                                                        (entry) =>
                                                            entryButton(entry),
                                                    )}
                                                </div>
                                            </section>
                                        ))}
                                </div>
                            )}
                            {showGrid && (
                                <>
                                    <div
                                        className="mc-schedule"
                                        data-single={
                                            props.view === 'day' || undefined
                                        }
                                    >
                                        <div
                                            className="mc-schedule-head"
                                            style={{
                                                gridTemplateColumns:
                                                    'var(--mc-clock) repeat(' +
                                                    days.length +
                                                    ',minmax(0,1fr))',
                                            }}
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
                                                    {dayTitle(day, true)}
                                                </div>
                                            ))}
                                        </div>
                                        <Panel
                                            title={
                                                <span className="mc-heading">
                                                    <Flag size={16} />
                                                    {t(
                                                        'Dated tasks and deadlines',
                                                    )}
                                                </span>
                                            }
                                            className="mc-dated-panel"
                                        >
                                            <div
                                                className="mc-dated-columns"
                                                style={{
                                                    gridTemplateColumns:
                                                        'var(--mc-clock) repeat(' +
                                                        days.length +
                                                        ',minmax(0,1fr))',
                                                }}
                                            >
                                                <span className="mc-clock-label">
                                                    {t('All day')}
                                                </span>
                                                {days.map((day) => (
                                                    <div
                                                        key={day}
                                                        className="mc-dated-day"
                                                    >
                                                        {(rows.get(day) ?? [])
                                                            .filter(
                                                                (entry) =>
                                                                    classifyTiming(
                                                                        entry,
                                                                    ).type ===
                                                                    'dated',
                                                            )
                                                            .map((entry) =>
                                                                entryButton(
                                                                    entry,
                                                                    true,
                                                                ),
                                                            )}
                                                    </div>
                                                ))}
                                            </div>
                                        </Panel>
                                        <Panel
                                            title={
                                                <span className="mc-heading">
                                                    <Clock size={16} />
                                                    {t(timedHeading)}
                                                </span>
                                            }
                                            actions={
                                                <Button
                                                    size="sm"
                                                    onClick={() =>
                                                        setFullDay(!fullDay)
                                                    }
                                                    aria-pressed={fullDay}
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
                                            <p className="mc-quiet">
                                                {t(
                                                    'Times are shown in each task’s time zone.',
                                                )}
                                            </p>
                                            <div
                                                className="mc-time-grid"
                                                role="region"
                                                tabIndex={0}
                                                aria-label={t(timedHeading)}
                                                style={{
                                                    gridTemplateColumns:
                                                        'var(--mc-clock) repeat(' +
                                                        days.length +
                                                        ',minmax(0,1fr))',
                                                }}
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
                                                            {hourLabel(hour)}
                                                        </span>
                                                    ))}
                                                </div>
                                                {days.map((day) => (
                                                    <div
                                                        key={day}
                                                        className="mc-time-column"
                                                        style={{
                                                            height:
                                                                (lastHour -
                                                                    firstHour) *
                                                                    64 +
                                                                'px',
                                                        }}
                                                    >
                                                        {hours.map((hour) => (
                                                            <span
                                                                aria-hidden="true"
                                                                className="mc-time-line"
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
                                                            />
                                                        ))}
                                                        {visibleSlots
                                                            .filter(
                                                                (slot) =>
                                                                    slot.entry
                                                                        .date ===
                                                                    day,
                                                            )
                                                            .map((slot) => (
                                                                <div
                                                                    key={
                                                                        slot
                                                                            .entry
                                                                            .key
                                                                    }
                                                                    className="mc-time-slot"
                                                                    data-short={
                                                                        slot.end -
                                                                            slot.start <
                                                                            45 ||
                                                                        undefined
                                                                    }
                                                                    style={{
                                                                        top:
                                                                            ((slot.start -
                                                                                firstHour *
                                                                                    60) /
                                                                                ((lastHour -
                                                                                    firstHour) *
                                                                                    60)) *
                                                                                100 +
                                                                            '%',
                                                                        height:
                                                                            ((slot.end -
                                                                                slot.start) /
                                                                                ((lastHour -
                                                                                    firstHour) *
                                                                                    60)) *
                                                                                100 +
                                                                            '%',
                                                                        left:
                                                                            (slot.lane /
                                                                                slot.lanes) *
                                                                                100 +
                                                                            '%',
                                                                        width:
                                                                            100 /
                                                                                slot.lanes +
                                                                            '%',
                                                                    }}
                                                                >
                                                                    {entryButton(
                                                                        slot.entry,
                                                                        true,
                                                                    )}
                                                                </div>
                                                            ))}
                                                    </div>
                                                ))}
                                            </div>
                                            {!!outsideSlots.length && (
                                                <div className="mc-special mc-outside-hours">
                                                    <strong>
                                                        {t(
                                                            'Outside focus hours',
                                                        )}
                                                    </strong>
                                                    {outsideSlots.map((slot) =>
                                                        entryButton(slot.entry),
                                                    )}
                                                </div>
                                            )}
                                            {!!special.length && (
                                                <div className="mc-special">
                                                    <strong>
                                                        {t('Other timed tasks')}
                                                    </strong>
                                                    <p className="mc-quiet">
                                                        {t(
                                                            'These time intervals cannot be shown accurately on the clock grid.',
                                                        )}
                                                    </p>
                                                    {special.map((entry) =>
                                                        entryButton(entry),
                                                    )}
                                                </div>
                                            )}
                                            {!!slots.length && (
                                                <details className="mc-time-details">
                                                    <summary>
                                                        {t(
                                                            'Timed task details',
                                                        )}
                                                    </summary>
                                                    {slots.map((slot) =>
                                                        entryButton(slot.entry),
                                                    )}
                                                </details>
                                            )}
                                        </Panel>
                                    </div>
                                    <div className="mc-mobile-schedule">
                                        {days.map((day) => dayCell(day))}
                                    </div>
                                </>
                            )}
                            {partial && (
                                <div className="mc-nav mc-pagination">
                                    <Button
                                        size="sm"
                                        disabled={!props.paged}
                                        onClick={() =>
                                            visit(props.view, props.anchor)
                                        }
                                    >
                                        {t('First page')}
                                    </Button>
                                    <Button
                                        size="sm"
                                        disabled={!props.nextPageToken}
                                        onClick={() =>
                                            props.nextPageToken &&
                                            visit(
                                                props.view,
                                                props.anchor,
                                                props.nextPageToken,
                                            )
                                        }
                                    >
                                        {t('Next results')}
                                    </Button>
                                </div>
                            )}
                        </div>
                        <aside className="mc-aside">
                            {selected && (
                                <section
                                    ref={taskInspector}
                                    className="mc-inspector-anchor"
                                >
                                    <Panel
                                        title={
                                            <span
                                                className={
                                                    'mc-heading mc-' +
                                                    selected.kind
                                                }
                                            >
                                                <SelectedIcon size={17} />
                                                {t('Task details')}
                                            </span>
                                        }
                                        className="mc-detail-card"
                                    >
                                        <strong className="mc-selected-title">
                                            {selected.title}
                                        </strong>
                                        <dl className="mc-facts">
                                            <dt>{t('Type')}</dt>
                                            <dd>
                                                {t(kinds[selected.kind].label)}
                                            </dd>
                                            <dt>{t('Date')}</dt>
                                            <dd>
                                                {df(selected.date, {
                                                    dateStyle: 'medium',
                                                })}
                                            </dd>
                                            {timing(selected) && (
                                                <>
                                                    <dt>{t('Start time')}</dt>
                                                    <dd>
                                                        {
                                                            timing(
                                                                selected,
                                                            )?.split(' – ')[0]
                                                        }
                                                    </dd>
                                                    <dt>{t('End time')}</dt>
                                                    <dd>
                                                        {
                                                            timing(
                                                                selected,
                                                            )?.split(' – ')[1]
                                                        }
                                                    </dd>
                                                    <dt>{t('Time zone')}</dt>
                                                    <dd>{selected.timezone}</dd>
                                                </>
                                            )}
                                            <dt>{t('Source')}</dt>
                                            <dd>
                                                {t(
                                                    selected.kind === 'personal'
                                                        ? 'My work'
                                                        : selected.kind ===
                                                            'delivery'
                                                          ? 'Delivery'
                                                          : selected.kind ===
                                                              'goal'
                                                            ? 'Strategy'
                                                            : 'Marketing',
                                                )}
                                            </dd>
                                        </dl>
                                        <div className="mc-detail-actions">
                                            {selected.href ? (
                                                <Link
                                                    className="v-button v-secondary v-size-sm"
                                                    href={selected.href}
                                                >
                                                    {t(
                                                        selected.kind ===
                                                            'delivery'
                                                            ? 'Open record'
                                                            : selected.kind ===
                                                                'goal'
                                                              ? 'Objectives'
                                                              : 'Marketing',
                                                    )}
                                                    <ArrowUpRight size={14} />
                                                </Link>
                                            ) : (
                                                <Link
                                                    className="v-button v-secondary v-size-sm"
                                                    href={back}
                                                >
                                                    {t('My work')}
                                                    <ArrowUpRight size={14} />
                                                </Link>
                                            )}
                                            {selected.kind === 'personal' &&
                                                selected.occurrenceId &&
                                                selected.occurrenceVersion && (
                                                    <CalendarTaskAction
                                                        calendar={calendar}
                                                        target={{
                                                            id: selected.occurrenceId,
                                                            version:
                                                                selected.occurrenceVersion,
                                                            title: selected.title,
                                                            date: selected.date,
                                                            timezone:
                                                                selected.timezone,
                                                            startUtc:
                                                                selected.startUtc,
                                                            endUtc: selected.endUtc,
                                                        }}
                                                    />
                                                )}
                                        </div>
                                    </Panel>
                                </section>
                            )}
                            {props.view === 'agenda' ? (
                                <Panel
                                    title={df(props.anchor, {
                                        month: 'long',
                                        year: 'numeric',
                                    })}
                                    className="mc-detail-card"
                                    actions={
                                        <div className="mc-nav">
                                            <Button
                                                size="sm"
                                                aria-label={t(
                                                    'Previous period',
                                                )}
                                                disabled={
                                                    props.anchor.slice(0, 7) ===
                                                    '1900-01'
                                                }
                                                onClick={() =>
                                                    moveMiniMonth(-1)
                                                }
                                            >
                                                <ChevronLeft size={14} />
                                            </Button>
                                            <Button
                                                size="sm"
                                                aria-label={t('Next period')}
                                                disabled={
                                                    props.anchor.slice(0, 7) ===
                                                    '2100-12'
                                                }
                                                onClick={() => moveMiniMonth(1)}
                                            >
                                                <ChevronRight size={14} />
                                            </Button>
                                        </div>
                                    }
                                >
                                    <div className="mc-mini-month">
                                        {miniDays.slice(0, 7).map((day) => (
                                            <small key={day}>
                                                {df(day, { weekday: 'short' })}
                                            </small>
                                        ))}
                                        {miniDays.map((day) => (
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                key={day}
                                                aria-current={
                                                    day === props.today
                                                        ? 'date'
                                                        : undefined
                                                }
                                                aria-pressed={
                                                    day === selectedDate
                                                }
                                                aria-label={df(day, {
                                                    dateStyle: 'full',
                                                })}
                                                data-outside={
                                                    day.slice(0, 7) !==
                                                        props.anchor.slice(
                                                            0,
                                                            7,
                                                        ) || undefined
                                                }
                                                disabled={
                                                    day < '1900-01-01' ||
                                                    day > '2100-12-31'
                                                }
                                                onClick={() =>
                                                    visit('agenda', day)
                                                }
                                            >
                                                {df(day, { day: 'numeric' })}
                                            </Button>
                                        ))}
                                    </div>
                                </Panel>
                            ) : (
                                (props.view !== 'day' || !selected) && (
                                    <section
                                        ref={dateInspector}
                                        className="mc-inspector-anchor"
                                    >
                                        <Panel
                                            title={
                                                <span className="mc-heading">
                                                    <CalendarDays size={17} />
                                                    {df(selectedDate, {
                                                        weekday: 'short',
                                                        day: 'numeric',
                                                        month: 'short',
                                                    })}
                                                </span>
                                            }
                                            className="mc-detail-card"
                                            actions={
                                                props.view !== 'day' &&
                                                selectedDate >= '1900-01-01' &&
                                                selectedDate <= '2100-12-31' ? (
                                                    <Button
                                                        size="sm"
                                                        onClick={() =>
                                                            visit(
                                                                'day',
                                                                selectedDate,
                                                            )
                                                        }
                                                    >
                                                        {t('Day')}
                                                    </Button>
                                                ) : undefined
                                            }
                                        >
                                            {selectedItems.length ? (
                                                selectedItems.map((entry) =>
                                                    entryButton(entry),
                                                )
                                            ) : (
                                                <p className="mc-quiet">
                                                    {t(
                                                        'No scheduled entries in this period.',
                                                    )}
                                                </p>
                                            )}
                                        </Panel>
                                    </section>
                                )
                            )}
                            {props.view === 'week' && (
                                <Panel
                                    title={t('Week summary')}
                                    className="mc-detail-card"
                                >
                                    <p className="mc-quiet">
                                        {t(
                                            partial
                                                ? 'This page shows part of the calendar results.'
                                                : 'Recorded entries',
                                        )}
                                    </p>
                                    {kindKeys.map((kind) => {
                                        const Icon = kinds[kind].icon;
                                        return (
                                            <div
                                                className={
                                                    'mc-kind-row mc-' + kind
                                                }
                                                key={kind}
                                            >
                                                <Icon size={16} />
                                                <span>
                                                    {t(kinds[kind].label)}
                                                </span>
                                                <strong>
                                                    {fmt.number(
                                                        props.entries.filter(
                                                            (entry) =>
                                                                entry.kind ===
                                                                kind,
                                                        ).length,
                                                    )}
                                                </strong>
                                            </div>
                                        );
                                    })}
                                </Panel>
                            )}
                            {props.view !== 'week' && (
                                <Panel
                                    title={t('Legend')}
                                    className="mc-detail-card"
                                >
                                    {kindKeys.map((kind) => {
                                        const Icon = kinds[kind].icon;
                                        return (
                                            <div
                                                className={
                                                    'mc-kind-row mc-' + kind
                                                }
                                                key={kind}
                                            >
                                                <Icon size={16} />
                                                <span>
                                                    {t(kinds[kind].label)}
                                                </span>
                                            </div>
                                        );
                                    })}
                                </Panel>
                            )}
                            <PersonalCalendarSharing calendar={calendar} />
                        </aside>
                    </div>
                </div>
            </div>
        </div>
    );
}
