import { Button } from '@/components/design-system/Button';
import { DateField } from '@/components/design-system/DateField';
import { HelpTip } from '@/components/design-system/HelpTip';
import { Panel } from '@/components/design-system/Panel';
import { Segmented } from '@/components/design-system/charts';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { Head, Link, router } from '@inertiajs/react';
import {
    CalendarDays,
    ChevronLeft,
    ChevronRight,
    ClipboardList,
    Flag,
    Megaphone,
    Target,
} from 'lucide-react';
import {
    PersonalCalendarSharing,
    CalendarTaskAction,
    useCalendarSharing,
} from './dashboard/personal-calendar-sharing';
import './dashboard/personal-work.css';
import './dashboard/calendar.css';

type Kind = 'personal' | 'delivery' | 'goal' | 'marketing';
type View = 'month' | 'week' | 'agenda';
type Entry = {
    key: string;
    kind: Kind;
    date: string;
    title: string;
    href: string | null;
    timezone: string | null;
    startUtc: string | null;
    endUtc: string | null;
    occurrenceId?: number | null;
    occurrenceVersion?: number | null;
};
type Props = {
    organization: { name: string; slug: string };
    today: string;
    anchor: string;
    first: string;
    last: string;
    previous: string | null;
    next: string | null;
    view: View;
    entries: Entry[];
    googleCalendarAvailable?: boolean;
    paged: boolean;
    nextPageToken: string | null;
};
const kinds = {
    personal: { label: 'Personal task', icon: ClipboardList },
    delivery: { label: 'Assigned task', icon: Flag },
    goal: { label: 'Objective', icon: Target },
    marketing: { label: 'Campaign', icon: Megaphone },
};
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
    const calendar = useCalendarSharing(
        props.organization.slug,
        props.googleCalendarAvailable === true,
    );
    const base = '/work/' + props.organization.slug + '/my-work/calendar';
    const visit = (view: View, anchor: string, cursor?: string) =>
        router.get(
            base,
            { view, anchor, ...(cursor ? { cursor } : {}) },
            { preserveScroll: true },
        );
    const days = windowDays(props.first, props.last);
    const rows = new Map<string, Entry[]>();
    for (const entry of props.entries) {
        const items = rows.get(entry.date) ?? [];
        items.push(entry);
        rows.set(entry.date, items);
    }
    const df = (date: string, options: Intl.DateTimeFormatOptions) =>
        new Intl.DateTimeFormat(fmt.locale, {
            ...options,
            timeZone: 'UTC',
        }).format(civil(date));
    const header =
        props.view === 'month'
            ? df(props.anchor, { month: 'long', year: 'numeric' })
            : df(props.first, { day: 'numeric', month: 'short' }) +
              ' – ' +
              df(props.last, {
                  day: 'numeric',
                  month: 'short',
                  year: 'numeric',
              });
    const partial = props.paged || !!props.nextPageToken;
    const cell = (day: string) => (
        <section
            className="mc-day"
            key={day}
            aria-label={df(day, { dateStyle: 'full' })}
            data-today={day === props.today || undefined}
            data-empty={!rows.has(day) || undefined}
            data-outside={
                (props.view === 'month' &&
                    day.slice(0, 7) !== props.anchor.slice(0, 7)) ||
                undefined
            }
        >
            <h3 aria-current={day === props.today ? 'date' : undefined}>
                <span className="mc-day-desktop">
                    {df(day, { day: 'numeric' })}
                </span>
                <span className="mc-day-stack">
                    {df(day, {
                        weekday: 'short',
                        day: 'numeric',
                        month: 'short',
                    })}
                </span>
            </h3>
            {(rows.get(day) ?? []).map((entry) => {
                const Icon = kinds[entry.kind].icon;
                const time =
                    entry.startUtc && entry.timezone
                        ? new Intl.DateTimeFormat(fmt.locale, {
                              timeZone: entry.timezone,
                              hour: '2-digit',
                              minute: '2-digit',
                          }).format(new Date(entry.startUtc))
                        : null;
                return (
                    <article
                        className={'mc-event mc-' + entry.kind}
                        key={entry.key}
                    >
                        <span className="mc-event-meta">
                            <Icon size={14} aria-hidden />
                            {t(kinds[entry.kind].label)}
                            {time && ' · ' + time}
                        </span>
                        {entry.href ? (
                            <Link href={entry.href}>{entry.title}</Link>
                        ) : (
                            <strong>{entry.title}</strong>
                        )}
                        {time && <small>{entry.timezone}</small>}
                        {entry.kind === 'personal' &&
                            entry.occurrenceId &&
                            entry.occurrenceVersion && (
                                <CalendarTaskAction
                                    compact
                                    calendar={calendar}
                                    target={{
                                        id: entry.occurrenceId,
                                        version: entry.occurrenceVersion,
                                        title: entry.title,
                                        date: entry.date,
                                        timezone: entry.timezone,
                                        startUtc: entry.startUtc,
                                        endUtc: entry.endUtc,
                                    }}
                                />
                            )}
                    </article>
                );
            })}
        </section>
    );
    return (
        <div className="mc-wrap">
            <Head title={t('Calendar')} />
            <div className="pw-toolbar">
                <Link
                    className="v-button v-secondary v-size-md"
                    href={
                        '/dashboard?view=mine&organization=' +
                        encodeURIComponent(props.organization.slug)
                    }
                >
                    <ChevronLeft size={16} />
                    {t('My work')}
                </Link>
                <Segmented
                    label={t('Calendar view')}
                    value={props.view}
                    items={[
                        { id: 'month', label: t('Month') },
                        { id: 'week', label: t('Week') },
                        { id: 'agenda', label: t('Agenda') },
                    ]}
                    onChange={(value) => visit(value as View, props.anchor)}
                />
            </div>
            <PersonalCalendarSharing calendar={calendar} />
            <Panel
                title={
                    <span className="mc-heading">
                        <CalendarDays size={19} />
                        {header}
                        <HelpTip label={t('Calendar')}>
                            {t(
                                'Personal tasks, assigned work, objectives and permitted campaign dates appear together.',
                            )}
                        </HelpTip>
                    </span>
                }
                actions={
                    <div className="mc-nav">
                        <Button
                            size="sm"
                            disabled={!props.previous}
                            aria-label={t('Previous period')}
                            onClick={() =>
                                props.previous &&
                                visit(props.view, props.previous)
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
                                if (
                                    value >= '1900-01-01' &&
                                    value <= '2100-12-31'
                                )
                                    visit(props.view, value);
                            }}
                        />
                    </div>
                }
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
                <div className={'mc-days mc-view-' + props.view}>
                    {props.view !== 'agenda' &&
                        days.slice(0, 7).map((day) => (
                            <div className="mc-weekday" key={'weekday-' + day}>
                                {df(day, { weekday: 'short' })}
                            </div>
                        ))}
                    {(props.view === 'agenda'
                        ? days.filter((day) => rows.has(day))
                        : days
                    ).map(cell)}
                </div>
                {partial && (
                    <div className="mc-nav mc-pagination">
                        <Button
                            size="sm"
                            disabled={!props.paged}
                            onClick={() => visit(props.view, props.anchor)}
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
            </Panel>
        </div>
    );
}
