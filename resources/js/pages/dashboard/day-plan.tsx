import { useFormat, type Formatter } from '@/lib/format';
import { Link } from '@inertiajs/react';
import {
    CalendarDays,
    ChevronDown,
    ChevronRight,
    ChevronUp,
    CircleCheck,
    CircleDashed,
    FileCheck2,
    FilePenLine,
    FolderKanban,
    Handshake,
    Inbox,
    LifeBuoy,
    Megaphone,
    OctagonAlert,
    ReceiptText,
    Send,
    ShieldCheck,
    SlidersHorizontal,
    UserRoundCheck,
    type LucideIcon,
} from 'lucide-react';
import { useState } from 'react';
import { Segmented } from '@/components/v11/charts';
import { HelpTip } from '@/components/v11/HelpTip';
import type { Panel } from './types';

/** Icons named by the server-side priority sources (App\Contracts\Workspace\PriorityItem::$icon). */
const icons: Record<string, LucideIcon> = {
    CircleDashed,
    FileCheck2,
    FilePenLine,
    FolderKanban,
    Handshake,
    Inbox,
    LifeBuoy,
    Megaphone,
    ReceiptText,
    Send,
    ShieldCheck,
    UserRoundCheck,
};

const dayLabel = (formatter: Formatter, iso: string, heading = false) =>
    (heading ? formatter.weekday(iso) + ', ' : '') + formatter.dateShort(iso);

export function DayPlan({ priorities: entries, today: day, me }: Panel) {
    const formatter = useFormat();
    const [filter, setFilter] = useState('All');
    const [source, setSource] = useState('');
    const [expanded, setExpanded] = useState(false);
    const groups = Array.from(new Set(entries.map((x) => x.group))).sort();
    const group = groups.includes(source) ? source : '';
    const rows = entries.filter((row) => !group || row.group === group);
    const options = {
        All: rows,
        Blocked: rows.filter((row) => row.blocker),
        Overdue: rows.filter((row) => row.date && row.date < day),
        Today: rows.filter((row) => row.date === day),
        Review: rows.filter((row) => row.review),
        Mine: rows.filter(
            (row) => me.memberId !== null && row.ownerMemberId === me.memberId,
        ),
    };
    const matches = options[filter as keyof typeof options];
    const limit = 4;

    const state = (row: (typeof entries)[number]) =>
        row.blocker
            ? 'blocked'
            : row.date && row.date < day
              ? 'late'
              : row.date === day
                ? 'today'
                : row.review
                  ? 'review'
                  : 'open';

    return (
        <section className="vz-card dpx" aria-labelledby="daily-plan-title">
            <header className="vz-head">
                <div className="db-caption">
                    <h2 id="daily-plan-title">Daily priorities</h2>
                    <HelpTip label="How work is prioritised">
                        Blocked items come first, then overdue work and items
                        due today. A blocked item can also be overdue. Mine
                        shows work assigned to you.
                    </HelpTip>
                </div>
                <time dateTime={day} className="dpx-date">
                    <CalendarDays size={14} aria-hidden="true" />
                    {dayLabel(formatter, day, true)}
                </time>
            </header>
            <div className="dpx-scroll">
                <Segmented
                    label="Filter priorities"
                    value={filter}
                    onChange={(id) => {
                        setFilter(id);
                        setExpanded(false);
                    }}
                    items={Object.entries(options).map(([label, list]) => ({
                        id: label,
                        label,
                        count: list.length,
                        urgent:
                            list.length > 0 &&
                            (label === 'Blocked' || label === 'Overdue'),
                    }))}
                />
            </div>
            <div
                className="dpx-rows"
                aria-live="polite"
                key={filter + ':' + group}
                data-expanded={expanded}
            >
                {matches.slice(0, expanded ? undefined : limit).map((row) => {
                    const Icon = row.blocker
                        ? OctagonAlert
                        : (icons[row.icon] ?? CircleDashed);
                    const late = row.date && row.date < day;

                    return (
                        <Link
                            key={row.key}
                            href={row.href}
                            className="dpx-item"
                            data-state={state(row)}
                            title={[row.title, row.detail, row.blocker]
                                .filter(Boolean)
                                .join(' · ')}
                        >
                            <span className="dpx-icon">
                                <Icon size={16} aria-hidden="true" />
                            </span>
                            <span className="dpx-text">
                                <strong>{row.title}</strong>
                                <small>
                                    {row.blocker
                                        ? 'Blocked · ' + row.blocker
                                        : row.detail}
                                </small>
                            </span>
                            {row.priority === 'High' && (
                                <span className="dpx-tag">High</span>
                            )}
                            {row.date ? (
                                <time dateTime={row.date} className="dpx-when">
                                    {late ? 'Overdue · ' : ''}
                                    {row.date === day
                                        ? 'Due today'
                                        : dayLabel(formatter, row.date)}
                                </time>
                            ) : (
                                <small className="dpx-when">{row.group}</small>
                            )}
                            <ChevronRight size={15} aria-hidden="true" />
                        </Link>
                    );
                })}
                {!matches.length && (
                    <p className="dpx-empty">
                        <CircleCheck size={17} aria-hidden="true" />
                        {!entries.length
                            ? 'You have no open work.'
                            : 'No work matches this filter.'}
                    </p>
                )}
            </div>
            {(groups.length > 1 ||
                matches.length > limit ||
                (!matches.length && !!entries.length)) && (
                <footer className="dpx-foot">
                    {groups.length > 1 && (
                        <label>
                            <SlidersHorizontal size={14} aria-hidden="true" />
                            <select
                                aria-label="Filter by work type"
                                value={group}
                                onChange={(e) => {
                                    setSource(e.target.value);
                                    setExpanded(false);
                                    setFilter('All');
                                }}
                            >
                                <option value="">All work types</option>
                                {groups.map((name) => (
                                    <option key={name}>{name}</option>
                                ))}
                            </select>
                        </label>
                    )}
                    {matches.length > limit && (
                        <button
                            type="button"
                            className="vz-link"
                            aria-expanded={expanded}
                            onClick={() => setExpanded(!expanded)}
                        >
                            {expanded ? (
                                <>
                                    Show less <ChevronUp size={14} />
                                </>
                            ) : (
                                <>
                                    Show all {matches.length}{' '}
                                    <ChevronDown size={14} />
                                </>
                            )}
                        </button>
                    )}
                    {!matches.length && !!entries.length && (
                        <button
                            type="button"
                            className="vz-link"
                            onClick={() => {
                                setSource('');
                                setFilter('All');
                            }}
                        >
                            Clear filters
                        </button>
                    )}
                </footer>
            )}
        </section>
    );
}
