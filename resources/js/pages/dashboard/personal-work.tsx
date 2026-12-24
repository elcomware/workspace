import { Button } from '@/components/design-system/Button';
import { Combobox } from '@/components/design-system/Controls';
import { HelpTip } from '@/components/design-system/HelpTip';
import { Panel } from '@/components/design-system/Panel';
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
    Columns3,
    Folder,
    List,
    Plus,
    Target,
} from 'lucide-react';
import { useState } from 'react';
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
        <div className="pw-work">
            <div className="pw-toolbar">
                <Segmented
                    label={t('Work type')}
                    items={[
                        {
                            id: 'personal',
                            label: t('Personal tasks'),
                            icon: CheckCircle2,
                        },
                        {
                            id: 'assigned',
                            label: t('Assigned to me'),
                            icon: ClipboardList,
                        },
                    ]}
                    value={tab}
                    onChange={(value) =>
                        visit({
                            work_tab: value,
                            work_page: 1,
                            assigned_page: 1,
                        })
                    }
                />
                <Link
                    className="v-button v-secondary v-size-md"
                    href={
                        '/work/' + panel.organization.slug + '/my-work/calendar'
                    }
                >
                    <CalendarDays size={16} />
                    {t('Calendar')}
                </Link>
                {tab === 'personal' && (
                    <Button variant="primary" onClick={() => setForm('new')}>
                        <Plus size={16} />
                        {t('New personal task')}
                    </Button>
                )}
            </div>
            {tab === 'personal' && (
                <PersonalCalendarSharing calendar={calendar} />
            )}
            {tab === 'assigned' ? (
                <>
                    {panel.me.permissions.includes('delivery.manage') ? (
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
                <Panel
                    title={t('My personal tasks')}
                    description={
                        <span>
                            {t('Only you can see personal tasks.')}{' '}
                            <HelpTip label={t('Personal tasks')}>
                                {t(
                                    'Completing a personal task does not change a shared project or goal.',
                                )}
                            </HelpTip>
                        </span>
                    }
                    actions={
                        <Segmented
                            label={t('Display')}
                            items={[
                                { id: 'list', label: t('List'), icon: List },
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
                                        value === 'board' ? 'all' : 'open',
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
                                { id: 'open', label: t('Open status') },
                                { id: 'today', label: t('Today') },
                                { id: 'overdue', label: t('Overdue') },
                                { id: 'upcoming', label: t('Upcoming') },
                                { id: 'done', label: t('Done') },
                                { id: 'skipped', label: t('Skipped') },
                                ...(mode === 'board'
                                    ? [{ id: 'all', label: t('All') }]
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
                        <Link
                            href={
                                '/work/' +
                                panel.organization.slug +
                                '/strategy/contributions?view=mine'
                            }
                            className="v-button v-secondary v-size-sm"
                        >
                            <Target size={14} />
                            {t('My objectives')}
                        </Link>
                    </div>
                    {!page.items.length ? (
                        <div className="pw-empty">
                            <ClipboardList size={25} />
                            <strong>{t('No personal tasks here')}</strong>
                            <Button onClick={() => setForm('new')}>
                                <Plus size={14} />
                                {t('New personal task')}
                            </Button>
                        </div>
                    ) : mode === 'board' && page.filter !== 'skipped' ? (
                        <div className="pw-board">
                            {(['todo', 'in_progress', 'done'] as const).map(
                                (value) => (
                                    <section key={value} className="pw-column">
                                        <div className="pw-column-head">
                                            {t(statusLabels[value])}
                                            <small>
                                                {fmt.number(
                                                    page.items.filter(
                                                        (x) =>
                                                            x.status === value,
                                                    ).length,
                                                )}
                                            </small>
                                        </div>
                                        {page.items
                                            .filter((x) => x.status === value)
                                            .map(item)}
                                    </section>
                                ),
                            )}
                        </div>
                    ) : (
                        <div className="pw-list">{page.items.map(item)}</div>
                    )}
                    {pager(page.page, page.last_page, page.total, 'work_page')}
                </Panel>
            )}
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
