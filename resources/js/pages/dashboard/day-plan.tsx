import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { Combobox } from '@/components/design-system/Controls';
import { PersonChip } from '@/components/design-system/PersonChip';
import { Link } from '@inertiajs/react';
import {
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
    ListTodo,
    UserRoundCheck,
    type LucideIcon,
} from 'lucide-react';
import { useState } from 'react';
import { Segmented } from '@/components/design-system/charts';
import { HelpTip } from '@/components/design-system/HelpTip';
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

export function DayPlan({
    priorities: entries,
    today: day,
    me,
    members,
    previewLimit = 4,
}: Panel & { previewLimit?: number }) {
    const formatter = useFormat();
    const { t } = useT();
    const memberNames = new Map(
        members.map((member) => [member.id, member.name]),
    );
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
    const limit = previewLimit;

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
                    <span className="v-icon-tile is-sm">
                        <ListTodo size={17} aria-hidden="true" />
                    </span>
                    <h2 id="daily-plan-title">{t('Daily priorities')}</h2>
                    <HelpTip label={t('How work is prioritised')}>
                        {t(
                            'Blocked items come first, then overdue work and items due today. A blocked item can also be overdue. Mine shows work assigned to you.',
                        )}
                    </HelpTip>
                </div>
            </header>
            <div className="dpx-filters">
                <Segmented
                    label={t('Filter priorities')}
                    value={filter}
                    onChange={(id) => {
                        setFilter(id);
                        setExpanded(false);
                    }}
                    items={Object.entries(options).map(([label, list]) => ({
                        id: label,
                        label: label === 'Review' ? t('For review') : t(label),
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
                    const owner =
                        row.ownerMemberId === null
                            ? undefined
                            : memberNames.get(row.ownerMemberId);
                    const rawParts = row.detail.split(' · ');
                    if (row.group === 'Tasks' && rawParts.length === 3) {
                        rawParts[1] =
                            rawParts[1] === 'Review'
                                ? t('In review')
                                : t(rawParts[1]);
                        rawParts[2] = t(rawParts[2]);
                    } else if (
                        row.group === 'Support' &&
                        rawParts.length >= 2
                    ) {
                        rawParts[0] = t('Support');
                        rawParts[1] =
                            rawParts[1] === 'Open'
                                ? t('Open status')
                                : t(rawParts[1]);
                    } else if (
                        row.group === 'Invoices' &&
                        rawParts.length === 3
                    ) {
                        rawParts[1] = t(rawParts[1]);
                    }
                    const translatedDetail = rawParts.join(' · ');
                    const detail = owner
                        ? translatedDetail
                              .split(' · ')
                              .filter(
                                  (part) =>
                                      part !== owner &&
                                      !(
                                          row.ownerMemberId === me.memberId &&
                                          part === 'You'
                                      ),
                              )
                              .join(' · ')
                        : translatedDetail;

                    return (
                        <Link
                            key={row.key}
                            href={row.href}
                            className="dpx-item"
                            data-state={state(row)}
                            title={[row.title, translatedDetail, row.blocker]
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
                                        ? t('Blocked') + ' · ' + row.blocker
                                        : detail}
                                </small>
                            </span>
                            <span className="dpx-meta">
                                {owner && row.ownerMemberId !== null && (
                                    <PersonChip
                                        id={row.ownerMemberId}
                                        name={owner}
                                        size={23}
                                        full
                                    />
                                )}
                                <span className="dpx-status">
                                    {row.priority === 'High' && (
                                        <span className="dpx-tag">
                                            {t('High')}
                                        </span>
                                    )}
                                    {row.date ? (
                                        <time
                                            dateTime={row.date}
                                            className="dpx-when"
                                        >
                                            {row.date === day
                                                ? t('Due today')
                                                : late
                                                  ? t('Overdue · :date', {
                                                        date: formatter.dateShort(
                                                            row.date,
                                                        ),
                                                    })
                                                  : formatter.dateShort(
                                                        row.date,
                                                    )}
                                        </time>
                                    ) : (
                                        <small className="dpx-when">
                                            {t(row.group)}
                                        </small>
                                    )}
                                </span>
                            </span>
                            <ChevronRight size={15} aria-hidden="true" />
                        </Link>
                    );
                })}
                {!matches.length && (
                    <p className="dpx-empty">
                        <CircleCheck size={17} aria-hidden="true" />
                        {!entries.length
                            ? t('You have no open work.')
                            : t('No work matches this filter.')}
                    </p>
                )}
            </div>
            {(groups.length > 1 ||
                matches.length > limit ||
                (!matches.length && !!entries.length)) && (
                <footer className="dpx-foot">
                    {groups.length > 1 && (
                        <Combobox
                            label={t('Filter by work type')}
                            value={group}
                            options={[
                                { value: '', label: t('All work types') },
                                ...groups.map((name) => ({
                                    value: name,
                                    label: t(name),
                                })),
                            ]}
                            onChange={(value) => {
                                setSource(value);
                                setExpanded(false);
                                setFilter('All');
                            }}
                        />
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
                                    {t('Show less')} <ChevronUp size={14} />
                                </>
                            ) : (
                                <>
                                    {t('Show all :count', {
                                        count: formatter.number(matches.length),
                                    })}{' '}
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
                            {t('Clear filters')}
                        </button>
                    )}
                </footer>
            )}
        </section>
    );
}
