import { Button } from '@/components/design-system/Button';
import { Combobox } from '@/components/design-system/Controls';
import { HelpTip } from '@/components/design-system/HelpTip';
import { Panel } from '@/components/design-system/Panel';
import { TabList } from '@/components/design-system/TabList';
import { Segmented } from '@/components/design-system/charts';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { Link, router, usePage } from '@inertiajs/react';
import {
    CalendarDays,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    ClipboardList,
    Clock3,
    Columns3,
    Folder,
    List,
    Plus,
    Target,
} from 'lucide-react';
import { useId, useState } from 'react';
import { toast } from 'sonner';
import { MyWork } from './my-work';
import { Assignments } from './role-desk';
import { PersonalForm, personalRequest } from './personal-work-form';
import {
    PersonalCalendarSharing,
    CalendarTaskAction,
    useCalendarSharing,
} from './personal-calendar-sharing';
import type { PersonalItem, WorkPanel } from './types';
import './personal-work.css';

const statusLabels = {
    todo: 'To do',
    in_progress: 'In progress',
    done: 'Done',
    skipped: 'Skipped',
};

function PersonalAgenda({
    items,
    today,
    page,
    lastPage,
    calendarHref,
    edit,
}: {
    items: PersonalItem[];
    today: string;
    page: number;
    lastPage: number;
    calendarHref: string;
    edit: (row: PersonalItem) => void;
}) {
    const { t } = useT();
    const fmt = useFormat();
    const upcoming = [...items]
        .filter((row) => row.due_on >= today)
        .sort((a, b) => a.due_on.localeCompare(b.due_on) || a.id - b.id)
        .slice(0, 5);
    const month = today.slice(0, 7);
    const first = new Date(month + '-01T12:00:00Z');
    const offset = (first.getUTCDay() + 6) % 7;
    const last = new Date(first);
    last.setUTCMonth(last.getUTCMonth() + 1, 0);
    const dayCount = Math.ceil((offset + last.getUTCDate()) / 7) * 7;
    const days = Array.from({ length: dayCount }, (_, i) => {
        const date = new Date(first);
        date.setUTCDate(date.getUTCDate() - offset + i);
        return date.toISOString().slice(0, 10);
    });
    const datesWithTasks = new Map<string, number>();
    for (const row of items)
        datesWithTasks.set(
            row.due_on,
            (datesWithTasks.get(row.due_on) ?? 0) + 1,
        );
    const scope =
        t('Page') + ' ' + fmt.number(page) + ' / ' + fmt.number(lastPage);
    return (
        <>
            <Panel
                title={
                    <>
                        <span className="v-icon-tile is-sm" aria-hidden="true">
                            <Clock3 size={18} />
                        </span>
                        {t('Agenda')}
                    </>
                }
                actions={
                    <HelpTip label={t('Agenda')}>
                        {scope}.{' '}
                        {t('This page shows part of the calendar results.')}
                    </HelpTip>
                }
                className="pw-agenda-panel"
            >
                <strong>{t('Upcoming')}</strong>
                {upcoming.length ? (
                    <div className="pw-agenda-list">
                        {upcoming.map((row) => (
                            <Button
                                key={row.id}
                                variant="ghost"
                                size="sm"
                                className="pw-agenda-item"
                                onClick={() => edit(row)}
                            >
                                <time
                                    dateTime={row.due_on}
                                    data-today={row.due_on === today}
                                >
                                    {fmt.dateShort(row.due_on)}
                                </time>
                                <span>{row.title}</span>
                                <ChevronRight size={14} aria-hidden="true" />
                            </Button>
                        ))}
                    </div>
                ) : (
                    <small>{t('No entries on this page')}</small>
                )}
            </Panel>
            <Panel
                title={
                    <>
                        <span className="v-icon-tile is-sm" aria-hidden="true">
                            <CalendarDays size={18} />
                        </span>
                        {t('Calendar')}
                    </>
                }
                className="pw-month-panel"
                actions={
                    <Link
                        className="v-button v-secondary v-size-sm"
                        href={calendarHref}
                    >
                        <ChevronRight size={14} aria-hidden="true" />
                        <span className="sr-only">{t('Calendar')}</span>
                    </Link>
                }
            >
                <div className="pw-month-title">
                    <strong>{fmt.monthYear(today)}</strong>
                    <HelpTip label={t('Calendar')}>
                        {t('This page shows part of the calendar results.')}
                    </HelpTip>
                </div>
                <div
                    className="pw-month-grid"
                    aria-label={fmt.monthYear(today)}
                >
                    {days.slice(0, 7).map((day) => (
                        <small key={day}>{fmt.weekday(day)}</small>
                    ))}
                    {days.map((day) => (
                        <span
                            key={day}
                            title={
                                fmt.date(day) +
                                (datesWithTasks.has(day)
                                    ? ' · ' +
                                      t('Tasks') +
                                      ': ' +
                                      fmt.number(datesWithTasks.get(day) ?? 0)
                                    : '')
                            }
                            aria-current={day === today ? 'date' : undefined}
                            data-outside={day.slice(0, 7) !== month}
                            data-marked={datesWithTasks.has(day)}
                            data-today={day === today}
                        >
                            {fmt.number(Number(day.slice(8)))}
                            {datesWithTasks.has(day) && (
                                <small
                                    className="pw-month-count"
                                    aria-label={
                                        t('Tasks') +
                                        ': ' +
                                        fmt.number(datesWithTasks.get(day) ?? 0)
                                    }
                                >
                                    {fmt.number(datesWithTasks.get(day) ?? 0)}
                                </small>
                            )}
                        </span>
                    ))}
                </div>
            </Panel>
        </>
    );
}

export function PersonalWork({
    panel,
    focus,
}: {
    panel: WorkPanel;
    focus?: number;
}) {
    const { t } = useT();
    const fmt = useFormat();
    const { url } = usePage();
    const tabId = useId();
    const params = new URLSearchParams(url.split('?')[1] ?? '');
    const tab =
        params.get('work_tab') === 'assigned' || focus
            ? 'assigned'
            : 'personal';
    const calendar = useCalendarSharing(
        panel.organization.slug,
        tab === 'personal' && panel.google_calendar_available === true,
    );
    const mode = params.get('work_mode') === 'board' ? 'board' : 'list';
    const initialGoal = Number(params.get('goal')) || undefined;
    const [form, setForm] = useState<null | 'new' | PersonalItem>(
        initialGoal ? 'new' : null,
    );
    const [saving, setSaving] = useState<number | null>(null);
    const page = panel.personal ?? {
        items: [],
        total: 0,
        page: 1,
        last_page: 1,
        filter: 'open',
    };
    const base =
        '/work/' + panel.organization.slug + '/delivery/personal-todos';
    const calendarHref =
        '/work/' + panel.organization.slug + '/my-work/calendar';
    const openItems = page.items.filter(
        (row) => row.status !== 'done' && row.status !== 'skipped',
    );
    const groups = [
        {
            label: 'Overdue',
            id: 'late',
            items: openItems.filter((row) => row.due_on < panel.today),
        },
        {
            label: 'Today',
            id: 'today',
            items: openItems.filter((row) => row.due_on === panel.today),
        },
        {
            label: 'Upcoming',
            id: 'upcoming',
            items: openItems.filter((row) => row.due_on > panel.today),
        },
    ];
    const showAgenda = mode === 'list';
    const visit = (updates: Record<string, string | number>) => {
        const query = Object.fromEntries(params.entries());
        delete query.goal;
        delete query.task;
        router.get(
            '/dashboard',
            {
                ...query,
                view: 'mine',
                organization: panel.organization.slug,
                ...updates,
            },
            { preserveScroll: true, preserveState: true, replace: true },
        );
    };
    async function status(item: PersonalItem, value: string) {
        setSaving(item.id);
        try {
            await personalRequest(base + '/' + item.id + '/status', 'PATCH', {
                version: item.version,
                status: value,
            });
            toast.success(t('Task saved'));
            router.reload({ only: ['overview'] });
        } catch (e) {
            toast.error(
                t(
                    e instanceof Error
                        ? e.message
                        : 'We could not save the changes. Try again.',
                ),
            );
        } finally {
            setSaving(null);
        }
    }
    function item(row: PersonalItem) {
        const late =
            row.status !== 'done' &&
            row.status !== 'skipped' &&
            row.due_on < panel.today;
        return (
            <article className="pw-row" key={row.id}>
                <div className="pw-title">
                    <Button
                        size="sm"
                        variant="ghost"
                        onClick={() => setForm(row)}
                    >
                        {row.title}
                    </Button>
                    {[row.project, row.contribution].some(Boolean) ||
                    row.project_unavailable ||
                    row.contribution_unavailable ? (
                        <div className="pw-links">
                            {row.project ? (
                                <span>
                                    <Folder size={14} />
                                    {row.project.label}
                                </span>
                            ) : row.project_unavailable ? (
                                <span>{t('Project unavailable')}</span>
                            ) : null}
                            {row.contribution ? (
                                <span>
                                    <Target size={14} />
                                    {row.contribution.label}
                                </span>
                            ) : row.contribution_unavailable ? (
                                <span>{t('Goal unavailable')}</span>
                            ) : null}
                        </div>
                    ) : null}
                </div>
                <div className="pw-row-meta">
                    <span className={late ? 'pw-overdue' : ''}>
                        <CalendarDays size={14} />
                        {late ? t('Overdue') + ' · ' : ''}
                        {fmt.dateShort(row.due_on)}
                    </span>
                    {row.status !== 'skipped' && (
                        <CalendarTaskAction
                            calendar={calendar}
                            target={{
                                id: row.id,
                                version: row.version,
                                title: row.title,
                                date: row.due_on,
                                timezone: row.timezone,
                                startUtc: row.startUtc,
                                endUtc: row.endUtc,
                            }}
                        />
                    )}
                </div>
                <Combobox
                    label={t('Status of :task', { task: row.title })}
                    options={(
                        ['todo', 'in_progress', 'done', 'skipped'] as const
                    ).map((value) => ({
                        value,
                        label: t(statusLabels[value]),
                    }))}
                    value={row.status}
                    disabled={saving !== null}
                    variant="status"
                    onChange={(v) => void status(row, v)}
                />
            </article>
        );
    }
    function pager(current: number, last: number, total: number, key: string) {
        return (
            <div className="pw-toolbar">
                <small>
                    {t('Tasks') + ': ' + fmt.number(total)} · {t('Page')}{' '}
                    {fmt.number(current)} / {fmt.number(last)}
                </small>
                <div className="pw-small-row">
                    <Button
                        size="sm"
                        disabled={current <= 1}
                        onClick={() => visit({ [key]: current - 1 })}
                    >
                        <ChevronLeft size={14} />
                        {t('Previous')}
                    </Button>
                    <Button
                        size="sm"
                        disabled={current >= last}
                        onClick={() => visit({ [key]: current + 1 })}
                    >
                        {t('Next')}
                        <ChevronRight size={14} />
                    </Button>
                </div>
            </div>
        );
    }
    return (
        <div className="pw-work" data-workspace="delivery">
            <div className="pw-toolbar pw-page-actions">
                <Link
                    className="v-button v-secondary v-size-md"
                    href={calendarHref}
                >
                    <CalendarDays size={16} />
                    {t('Calendar')}
                </Link>
                {tab === 'personal' && (
                    <Link
                        href={
                            '/work/' +
                            panel.organization.slug +
                            '/strategy/contributions?view=mine'
                        }
                        className="v-button v-secondary v-size-md"
                    >
                        <Target size={16} />
                        {t('My objectives')}
                    </Link>
                )}
                {tab === 'personal' && (
                    <Button variant="primary" onClick={() => setForm('new')}>
                        <Plus size={16} />
                        {t('New personal task')}
                    </Button>
                )}
            </div>
            <div className="ew-tab-frame pw-frame">
                <TabList
                    id={tabId}
                    label={t('Work type')}
                    value={tab}
                    attached
                    items={[
                        {
                            id: 'personal',
                            label: t('Personal tasks'),
                            icon: CheckCircle2,
                            panelId: tabId + '-panel',
                        },
                        {
                            id: 'assigned',
                            label: t('Assigned to me'),
                            icon: ClipboardList,
                            panelId: tabId + '-panel',
                        },
                    ]}
                    onChange={(value) =>
                        visit({
                            work_tab: value,
                            work_page: 1,
                            assigned_page: 1,
                        })
                    }
                />
                <div
                    className="ew-tab-panel pw-active-panel"
                    id={tabId + '-panel'}
                    role="tabpanel"
                    aria-labelledby={tabId + '-tab-' + tab}
                >
                    {tab === 'assigned' ? (
                        <>
                            {panel.me.permissions.includes(
                                'delivery.manage',
                            ) ? (
                                <MyWork panel={panel} focus={focus} />
                            ) : (
                                <Assignments panel={panel} focus={focus} />
                            )}
                            {pager(
                                panel.assigned_page ?? 1,
                                panel.assigned_last_page ?? 1,
                                panel.assigned_total ?? 0,
                                'assigned_page',
                            )}
                        </>
                    ) : (
                        <div
                            className={
                                'pw-desk' + (showAgenda ? ' pw-desk-list' : '')
                            }
                        >
                            <Panel
                                className="pw-task-panel"
                                title={
                                    <>
                                        <span
                                            className="v-icon-tile is-sm"
                                            aria-hidden="true"
                                        >
                                            <ClipboardList size={18} />
                                        </span>
                                        {t('My personal tasks')}
                                        <HelpTip label={t('Personal tasks')}>
                                            {t(
                                                'Only you can see personal tasks.',
                                            )}{' '}
                                            {t(
                                                'Completing a personal task does not change a shared project or goal.',
                                            )}
                                        </HelpTip>
                                    </>
                                }
                                actions={
                                    <Segmented
                                        label={t('Display')}
                                        items={[
                                            {
                                                id: 'list',
                                                label: t('List'),
                                                icon: List,
                                            },
                                            {
                                                id: 'board',
                                                label: t('Board'),
                                                icon: Columns3,
                                            },
                                        ]}
                                        value={mode}
                                        onChange={(value) =>
                                            visit({
                                                work_mode: value,
                                                work_filter:
                                                    value === 'board'
                                                        ? 'all'
                                                        : 'open',
                                                work_page: 1,
                                            })
                                        }
                                    />
                                }
                            >
                                <div className="pw-toolbar">
                                    <Segmented
                                        label={t('Task filters')}
                                        items={[
                                            {
                                                id: 'open',
                                                label: t('Open status'),
                                            },
                                            { id: 'today', label: t('Today') },
                                            {
                                                id: 'overdue',
                                                label: t('Overdue'),
                                            },
                                            {
                                                id: 'upcoming',
                                                label: t('Upcoming'),
                                            },
                                            { id: 'done', label: t('Done') },
                                            {
                                                id: 'skipped',
                                                label: t('Skipped'),
                                            },
                                            ...(mode === 'board'
                                                ? [
                                                      {
                                                          id: 'all',
                                                          label: t('All'),
                                                      },
                                                  ]
                                                : []),
                                        ]}
                                        value={page.filter}
                                        onChange={(value) =>
                                            visit({
                                                work_filter: value,
                                                work_page: 1,
                                                ...(value === 'skipped'
                                                    ? { work_mode: 'list' }
                                                    : {}),
                                            })
                                        }
                                    />
                                </div>
                                {!page.items.length ? (
                                    <div className="pw-empty">
                                        <ClipboardList size={25} />
                                        <strong>
                                            {t('No personal tasks here')}
                                        </strong>
                                        <Button onClick={() => setForm('new')}>
                                            <Plus size={14} />
                                            {t('New personal task')}
                                        </Button>
                                    </div>
                                ) : mode === 'board' &&
                                  page.filter !== 'skipped' ? (
                                    <div className="pw-board">
                                        {(
                                            [
                                                'todo',
                                                'in_progress',
                                                'done',
                                            ] as const
                                        ).map((value) => (
                                            <section
                                                key={value}
                                                className="pw-column"
                                            >
                                                <div className="pw-column-head">
                                                    {t(statusLabels[value])}
                                                    <small>
                                                        {fmt.number(
                                                            page.items.filter(
                                                                (x) =>
                                                                    x.status ===
                                                                    value,
                                                            ).length,
                                                        )}
                                                    </small>
                                                </div>
                                                {page.items
                                                    .filter(
                                                        (x) =>
                                                            x.status === value,
                                                    )
                                                    .map(item)}
                                            </section>
                                        ))}
                                    </div>
                                ) : (
                                    <div className="pw-list">
                                        {openItems.length === page.items.length
                                            ? groups
                                                  .filter(
                                                      (group) =>
                                                          group.items.length,
                                                  )
                                                  .map((group) => (
                                                      <section
                                                          className="pw-date-group"
                                                          key={group.id}
                                                      >
                                                          <div
                                                              className="pw-group-heading"
                                                              data-tone={
                                                                  group.id
                                                              }
                                                          >
                                                              <CalendarDays
                                                                  size={16}
                                                                  aria-hidden="true"
                                                              />
                                                              <strong>
                                                                  {t(
                                                                      group.label,
                                                                  )}
                                                              </strong>
                                                              <small>
                                                                  {fmt.number(
                                                                      group
                                                                          .items
                                                                          .length,
                                                                  )}
                                                              </small>
                                                          </div>
                                                          {group.items.map(
                                                              item,
                                                          )}
                                                      </section>
                                                  ))
                                            : page.items.map(item)}
                                    </div>
                                )}
                                {pager(
                                    page.page,
                                    page.last_page,
                                    page.total,
                                    'work_page',
                                )}
                            </Panel>
                            {showAgenda ? (
                                <aside className="pw-agenda-rail">
                                    <PersonalAgenda
                                        items={openItems}
                                        today={panel.today}
                                        page={page.page}
                                        lastPage={page.last_page}
                                        calendarHref={calendarHref}
                                        edit={setForm}
                                    />
                                    <PersonalCalendarSharing
                                        calendar={calendar}
                                    />
                                </aside>
                            ) : (
                                <PersonalCalendarSharing calendar={calendar} />
                            )}
                        </div>
                    )}
                </div>
            </div>
            {form && (
                <PersonalForm
                    base={base}
                    today={panel.today}
                    edit={form === 'new' ? undefined : form}
                    goal={form === 'new' ? initialGoal : undefined}
                    close={() => setForm(null)}
                    saved={() => {
                        toast.success(t('Task saved'));
                        visit({
                            work_tab: 'personal',
                            work_filter: 'open',
                            work_page: 1,
                        });
                    }}
                />
            )}
        </div>
    );
}
