import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import {
    ArrowLeft,
    CalendarDays,
    Clock3,
    UsersRound,
    Video,
    MapPin,
    Plus,
    ClipboardCheck,
    GraduationCap,
} from 'lucide-react';
import { Panel } from '@/components/design-system/Panel';
import { Button } from '@/components/design-system/Button';
import { Combobox } from '@/components/design-system/Controls';
import { DateField } from '@/components/design-system/DateField';
import { NativeModalFrame } from '@/components/design-system/NativeModalFrame';
import { TabList } from '@/components/design-system/TabList';
import { useT, msg } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import type { Organization } from '../../Components/types';
import '@Modules/Learning/resources/css/learning.css';

type Offering = {
    id: number;
    title: string;
    locale: string;
    mode: string;
    state: string;
    starts_at: string | null;
    ends_at: string | null;
};
type Session = {
    id: number;
    offeringId: number;
    titles: Record<string, string>;
    day: string;
    timezone: string;
    start: string;
    end: string;
    localStart: string;
    localEnd: string;
    mode: 'online' | 'in_person';
    state: 'scheduled' | 'cancelled';
    revision: number;
};
type Detail = Session & {
    location: string | null;
    joinUrl: string | null;
    instructorId: number | null;
    canMark: boolean;
    canEdit: boolean;
};
type Attendance = {
    id: number;
    name: string;
    access: string;
    status: string | null;
    revision: number;
};
type Page<T> = { rows: T[]; total: number; page: number; lastPage: number };
const states: Record<string, string> = {
    attended: msg('Attended'),
    absent: msg('Absent'),
    excused: msg('Excused'),
    scheduled: msg('Scheduled'),
    cancelled: msg('Cancelled'),
};
function SessionDialog({
    base,
    offering,
    locales,
    instructors,
    session,
    onClose,
}: {
    base: string;
    offering: Offering;
    locales: string[];
    instructors: { id: number; name: string }[];
    session: Detail | null;
    onClose: () => void;
}) {
    const { t } = useT(),
        f = useFormat();
    const [locale, setLocale] = useState(offering.locale);
    const form = useForm({
        offering: offering.id,
        session: session?.id ?? null,
        revision: session?.revision ?? 0,
        titles: session?.titles ?? {},
        day: session?.day ?? '',
        start: session?.localStart ?? '',
        end: session?.localEnd ?? '',
        timezone: session?.timezone ?? f.timeZone,
        mode: session?.mode ?? 'online',
        location: session?.location ?? '',
        joinUrl: session?.joinUrl ?? '',
        instructor: session?.instructorId?.toString() ?? '',
    });
    const zones = Array.from(
        new Set([
            f.timeZone,
            form.data.timezone,
            'UTC',
            ...Intl.supportedValuesOf('timeZone'),
        ]),
    );
    return (
        <NativeModalFrame
            className="learning-modal"
            aria-label={t(session ? 'Edit session' : 'New session')}
            onRequestClose={onClose}
        >
            <h2>{t(session ? 'Edit session' : 'New session')}</h2>
            <form
                className="learning-form"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.transform((d) => ({
                        ...d,
                        titles: Object.fromEntries(
                            Object.entries(d.titles).filter(([, value]) =>
                                value.trim(),
                            ),
                        ),
                        location: d.mode === 'in_person' ? d.location : null,
                        joinUrl: d.mode === 'online' ? d.joinUrl : null,
                    }));
                    form.post(base, {
                        preserveScroll: true,
                        onSuccess: onClose,
                    });
                }}
            >
                <div className="learning-inline">
                    <strong>{t('Session title')}</strong>
                    <Combobox
                        label={t('Content language')}
                        value={locale}
                        options={locales.map((l) => ({
                            value: l,
                            label:
                                l.toUpperCase() +
                                (l === offering.locale
                                    ? ' · ' + t('Required')
                                    : ''),
                        }))}
                        onChange={setLocale}
                    />
                </div>
                <input
                    aria-label={t('Session title')}
                    maxLength={180}
                    value={form.data.titles[locale] ?? ''}
                    onChange={(e) =>
                        form.setData('titles', {
                            ...form.data.titles,
                            [locale]: e.target.value,
                        })
                    }
                />
                <label>
                    {t('Date')}
                    <DateField
                        value={form.data.day}
                        onChange={(value) => form.setData('day', value)}
                        required
                    />
                </label>
                <div className="learning-session-times">
                    <label>
                        {t('Start time')}
                        <input
                            type="time"
                            required
                            value={form.data.start}
                            onChange={(e) =>
                                form.setData('start', e.target.value)
                            }
                        />
                    </label>
                    <label>
                        {t('End time')}
                        <input
                            type="time"
                            required
                            value={form.data.end}
                            onChange={(e) =>
                                form.setData('end', e.target.value)
                            }
                        />
                    </label>
                </div>
                <label>
                    {t('Timezone')}
                    <Combobox
                        label={t('Timezone')}
                        value={form.data.timezone}
                        options={zones}
                        onChange={(value) => form.setData('timezone', value)}
                    />
                </label>
                <label>
                    {t('Session mode')}
                    <Combobox
                        label={t('Session mode')}
                        value={form.data.mode}
                        options={[
                            { value: 'online', label: t('Online session') },
                            {
                                value: 'in_person',
                                label: t('In-person session'),
                            },
                        ]}
                        onChange={(value) =>
                            form.setData(
                                'mode',
                                value as 'online' | 'in_person',
                            )
                        }
                    />
                </label>
                {form.data.mode === 'online' ? (
                    <label>
                        {t('Meeting link')}
                        <input
                            type="url"
                            maxLength={2048}
                            required
                            value={form.data.joinUrl}
                            onChange={(e) =>
                                form.setData('joinUrl', e.target.value)
                            }
                        />
                    </label>
                ) : (
                    <label>
                        {t('Location')}
                        <input
                            maxLength={300}
                            required
                            value={form.data.location}
                            onChange={(e) =>
                                form.setData('location', e.target.value)
                            }
                        />
                    </label>
                )}
                <label>
                    {t('Instructor')}
                    <Combobox
                        label={t('Instructor')}
                        value={form.data.instructor}
                        options={[
                            { value: '', label: t('Not assigned') },
                            ...instructors.map((i) => ({
                                value: String(i.id),
                                label: i.name,
                            })),
                        ]}
                        onChange={(value) => form.setData('instructor', value)}
                    />
                </label>
                {Object.values(form.errors).map((value, i) => (
                    <p role="alert" key={i}>
                        {String(value)}
                    </p>
                ))}
                <div className="learning-actions">
                    <Button onClick={onClose}>{t('Cancel')}</Button>
                    <Button
                        variant="primary"
                        type="submit"
                        loading={form.processing}
                    >
                        {t('Save')}
                    </Button>
                </div>
            </form>
        </NativeModalFrame>
    );
}
function AttendanceDialog({
    base,
    session,
    person,
    onClose,
}: {
    base: string;
    session: Detail;
    person: Attendance;
    onClose: () => void;
}) {
    const { t } = useT(),
        form = useForm({
            grant: person.id,
            revision: person.revision,
            status: person.status ?? 'attended',
            reason: '',
        });
    return (
        <NativeModalFrame
            className="learning-modal"
            aria-label={t('Record attendance')}
            onRequestClose={onClose}
        >
            <h2>{t('Record attendance')}</h2>
            <p>{person.name}</p>
            <form
                className="learning-form"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post(base + '/' + session.id + '/attendance', {
                        preserveScroll: true,
                        onSuccess: onClose,
                    });
                }}
            >
                <Combobox
                    label={t('Attendance')}
                    value={form.data.status}
                    options={['attended', 'absent', 'excused'].map((value) => ({
                        value,
                        label: t(states[value]),
                    }))}
                    onChange={(value) => form.setData('status', value)}
                />
                {person.revision > 0 && (
                    <label>
                        {t('Reason')}
                        <textarea
                            required
                            maxLength={500}
                            value={form.data.reason}
                            onChange={(e) =>
                                form.setData('reason', e.target.value)
                            }
                        />
                    </label>
                )}
                {Object.values(form.errors).map((value, i) => (
                    <p key={i} role="alert">
                        {String(value)}
                    </p>
                ))}
                <div className="learning-actions">
                    <Button onClick={onClose}>{t('Cancel')}</Button>
                    <Button
                        variant="primary"
                        type="submit"
                        loading={form.processing}
                    >
                        {t('Save')}
                    </Button>
                </div>
            </form>
        </NativeModalFrame>
    );
}
export default function LearningSessions({
    organization,
    offering,
    offeringOptions,
    locales,
    instructors,
    sessions,
    selected,
    roster,
    canManage,
}: {
    organization: Organization;
    offering: Offering | null;
    offeringOptions: Offering[];
    locales: string[];
    instructors: { id: number; name: string }[];
    sessions: Page<Session>;
    selected: Detail | null;
    roster: Page<Attendance>;
    canManage: boolean;
}) {
    const { t } = useT(),
        f = useFormat(),
        root = '/work/' + organization.slug + '/learning',
        base = root + '/sessions';
    const initialTab =
        new URLSearchParams(usePage().url.split('?')[1] ?? '').get('tab') ===
            'attendance' && selected
            ? 'attendance'
            : 'sessions';
    const [tab, setTab] = useState<'sessions' | 'attendance'>(initialTab),
        [editing, setEditing] = useState<'new' | 'edit' | null>(null),
        [person, setPerson] = useState<Attendance | null>(null),
        [cancel, setCancel] = useState(false);
    const cancelForm = useForm({
        revision: selected?.revision ?? 0,
        reason: '',
    });
    function title(s: Session) {
        return (
            s.titles[f.locale.toLowerCase()] ??
            s.titles[f.locale.split('-')[0]] ??
            s.titles[offering?.locale ?? 'en'] ??
            Object.values(s.titles)[0]
        );
    }
    const navigate = (
        session: number | null,
        page = sessions.page,
        rosterPage = 1,
    ) =>
        router.get(
            base,
            {
                offering: offering?.id,
                session: session ?? undefined,
                page,
                rosterPage,
            },
            { preserveState: true, preserveScroll: true },
        );
    return (
        <main className="learning-workspace">
            <Head title={t('Sessions')} />
            <div className="learning-toolbar">
                <Link
                    className="learning-link"
                    href={
                        root +
                        '/offerings' +
                        (offering ? '?offering=' + offering.id : '')
                    }
                >
                    <ArrowLeft size={15} />
                    {t('Offerings & cohorts')}
                </Link>
            </div>
            <Panel
                title={
                    <span className="learning-card-title">
                        <span className="v-icon-tile is-sm tone-info">
                            <CalendarDays size={20} />
                        </span>
                        {offering?.title ?? t('Sessions')}
                    </span>
                }
                actions={
                    <div className="learning-toolbar">
                        <Combobox
                            label={t('Programme or course')}
                            value={offering?.id ?? ''}
                            options={offeringOptions.map((o) => ({
                                value: o.id,
                                label: o.title,
                            }))}
                            onChange={(value) =>
                                router.get(base, { offering: value })
                            }
                        />
                        {canManage &&
                            offering &&
                            offering.state !== 'closed' && (
                                <Button
                                    size="sm"
                                    variant="primary"
                                    onClick={() => setEditing('new')}
                                >
                                    <Plus size={15} />
                                    {t('New session')}
                                </Button>
                            )}
                    </div>
                }
            >
                <div className="learning-session-summary">
                    <span>
                        <CalendarDays size={17} />
                        {t('Sessions')}: <strong>{sessions.total}</strong>
                    </span>
                    <span>
                        <UsersRound size={17} />
                        {offering
                            ? t(
                                  offering.mode === 'cohort'
                                      ? 'Cohort learning'
                                      : 'Self-paced learning',
                              )
                            : t('All courses')}
                    </span>
                    {selected && (
                        <span>
                            <Clock3 size={17} />
                            {selected.timezone}
                        </span>
                    )}
                </div>
            </Panel>
            <div className="learning-paid-review-grid learning-session-layout">
                <section>
                    <TabList<
                        | 'participants'
                        | 'sessions'
                        | 'registration'
                        | 'attendance'
                    >
                        id="session-tabs"
                        label={t('Sessions')}
                        attached
                        value={tab}
                        onChange={(value) => {
                            if (value === 'sessions' || value === 'attendance')
                                setTab(value);
                        }}
                        items={[
                            ...(canManage && offering
                                ? [
                                      {
                                          id: 'participants' as const,
                                          label: t('Participants'),
                                          icon: UsersRound,
                                          href:
                                              root +
                                              '/offerings?offering=' +
                                              offering.id +
                                              '&section=participants',
                                      },
                                  ]
                                : []),
                            {
                                id: 'sessions',
                                label: t('Sessions'),
                                icon: CalendarDays,
                                panelId: 'session-panel',
                            },
                            ...(canManage && offering
                                ? [
                                      {
                                          id: 'registration' as const,
                                          label: t('Registration'),
                                          href:
                                              root +
                                              '/offerings?offering=' +
                                              offering.id +
                                              '&section=registration',
                                      },
                                  ]
                                : []),
                            {
                                id: 'attendance',
                                label: t('Attendance'),
                                icon: ClipboardCheck,
                                panelId: 'session-panel',
                                disabled: !selected,
                            },
                        ]}
                    />
                    <div
                        className="learning-session-panel"
                        id="session-panel"
                        role="tabpanel"
                        aria-labelledby={'session-tabs-tab-' + tab}
                    >
                        {tab === 'sessions' ? (
                            <>
                                {sessions.rows.length === 0 && (
                                    <p>{t('No scheduled sessions.')}</p>
                                )}
                                {sessions.rows.map((row) => (
                                    <Link
                                        className="learning-paid-seat-row"
                                        data-selected={selected?.id === row.id}
                                        key={row.id}
                                        href={
                                            base +
                                            '?offering=' +
                                            row.offeringId +
                                            '&session=' +
                                            row.id
                                        }
                                    >
                                        <div>
                                            <strong>{title(row)}</strong>
                                            <small>
                                                {f.date(row.day)} ·{' '}
                                                {row.localStart}–{row.localEnd}{' '}
                                                · {row.timezone}
                                            </small>
                                        </div>
                                        <small>{t(states[row.state])}</small>
                                        {row.mode === 'online' ? (
                                            <Video size={16} />
                                        ) : (
                                            <MapPin size={16} />
                                        )}
                                    </Link>
                                ))}
                                <div className="learning-actions">
                                    <Button
                                        size="sm"
                                        disabled={sessions.page <= 1}
                                        onClick={() =>
                                            navigate(null, sessions.page - 1)
                                        }
                                    >
                                        {t('Previous')}
                                    </Button>
                                    <small>
                                        {sessions.page}/{sessions.lastPage}
                                    </small>
                                    <Button
                                        size="sm"
                                        disabled={
                                            sessions.page >= sessions.lastPage
                                        }
                                        onClick={() =>
                                            navigate(null, sessions.page + 1)
                                        }
                                    >
                                        {t('Next')}
                                    </Button>
                                </div>
                            </>
                        ) : (
                            <>
                                <div className="learning-toolbar">
                                    <strong>
                                        {t('Attendance')} · {roster.total}
                                    </strong>
                                </div>
                                {roster.rows.map((row) => (
                                    <div
                                        key={row.id}
                                        className="learning-paid-seat-row"
                                    >
                                        <strong>{row.name}</strong>
                                        <small>
                                            {row.status
                                                ? t(states[row.status])
                                                : t('Not recorded')}
                                        </small>
                                        {selected?.canMark && (
                                            <Button
                                                size="sm"
                                                onClick={() => setPerson(row)}
                                            >
                                                {t('Record attendance')}
                                            </Button>
                                        )}
                                    </div>
                                ))}
                                <div className="learning-actions">
                                    <Button
                                        size="sm"
                                        disabled={roster.page <= 1}
                                        onClick={() =>
                                            navigate(
                                                selected?.id ?? null,
                                                sessions.page,
                                                roster.page - 1,
                                            )
                                        }
                                    >
                                        {t('Previous')}
                                    </Button>
                                    <small>
                                        {roster.page}/{roster.lastPage}
                                    </small>
                                    <Button
                                        size="sm"
                                        disabled={
                                            roster.page >= roster.lastPage
                                        }
                                        onClick={() =>
                                            navigate(
                                                selected?.id ?? null,
                                                sessions.page,
                                                roster.page + 1,
                                            )
                                        }
                                    >
                                        {t('Next')}
                                    </Button>
                                </div>
                            </>
                        )}
                    </div>
                </section>
                <aside className="learning-form">
                    <Panel
                        title={
                            selected ? title(selected) : t('Session details')
                        }
                        description={
                            selected ? t(states[selected.state]) : undefined
                        }
                    >
                        {selected ? (
                            <div className="learning-form">
                                <div className="learning-question">
                                    <span className="learning-toolbar">
                                        <CalendarDays size={18} />
                                        <strong>{f.date(selected.day)}</strong>
                                    </span>
                                    <small>
                                        {selected.localStart}–
                                        {selected.localEnd} ·{' '}
                                        {selected.timezone}
                                    </small>
                                </div>
                                <div className="learning-toolbar">
                                    {selected.mode === 'online' ? (
                                        <Video size={17} />
                                    ) : (
                                        <MapPin size={17} />
                                    )}
                                    <strong>
                                        {t(
                                            selected.mode === 'online'
                                                ? 'Online session'
                                                : 'In-person session',
                                        )}
                                    </strong>
                                </div>
                                <div className="learning-toolbar">
                                    <UsersRound size={16} />
                                    <small>{t('Instructor')}</small>
                                    <strong>
                                        {instructors.find(
                                            (i) =>
                                                i.id === selected.instructorId,
                                        )?.name ?? t('Not assigned')}
                                    </strong>
                                </div>
                                {selected.state === 'scheduled' &&
                                    selected.joinUrl && (
                                        <a
                                            className="learning-link"
                                            href={selected.joinUrl}
                                            target="_blank"
                                            rel="noreferrer"
                                        >
                                            {t('Join session')}
                                        </a>
                                    )}
                                {selected.state === 'scheduled' &&
                                    selected.location && (
                                        <p>{selected.location}</p>
                                    )}
                                {selected.canEdit && (
                                    <div className="learning-actions">
                                        <Button
                                            size="sm"
                                            onClick={() => setEditing('edit')}
                                        >
                                            {t('Edit session')}
                                        </Button>
                                        <Button
                                            size="sm"
                                            onClick={() => {
                                                cancelForm.setData(
                                                    'revision',
                                                    selected.revision,
                                                );
                                                setCancel(true);
                                            }}
                                        >
                                            {t('Cancel session')}
                                        </Button>
                                    </div>
                                )}
                            </div>
                        ) : (
                            <p>{t('Select a session.')}</p>
                        )}
                    </Panel>
                    {offering && (
                        <Panel title={t('Cohort')}>
                            <span className="learning-toolbar">
                                <GraduationCap size={17} />
                                {offering.title}
                            </span>
                            <Link
                                className="learning-link"
                                href={
                                    root + '/offerings?offering=' + offering.id
                                }
                            >
                                {t('Offerings & cohorts')}
                            </Link>
                        </Panel>
                    )}
                </aside>
            </div>
            {editing && offering && (
                <SessionDialog
                    base={base}
                    offering={offering}
                    locales={locales}
                    instructors={instructors}
                    session={editing === 'edit' ? selected : null}
                    onClose={() => setEditing(null)}
                />
            )}
            {person && selected && (
                <AttendanceDialog
                    base={base}
                    person={person}
                    session={selected}
                    onClose={() => setPerson(null)}
                />
            )}
            {cancel && selected && (
                <NativeModalFrame
                    className="learning-modal"
                    aria-label={t('Cancel session')}
                    onRequestClose={() => setCancel(false)}
                >
                    <h2>{t('Cancel session')}</h2>
                    <form
                        className="learning-form"
                        onSubmit={(e) => {
                            e.preventDefault();
                            cancelForm.post(
                                base + '/' + selected.id + '/cancel',
                                {
                                    preserveScroll: true,
                                    onSuccess: () => setCancel(false),
                                },
                            );
                        }}
                    >
                        <label>
                            {t('Reason')}
                            <textarea
                                required
                                maxLength={500}
                                value={cancelForm.data.reason}
                                onChange={(e) =>
                                    cancelForm.setData('reason', e.target.value)
                                }
                            />
                        </label>
                        {Object.values(cancelForm.errors).map((value, i) => (
                            <p key={i} role="alert">
                                {String(value)}
                            </p>
                        ))}
                        <div className="learning-actions">
                            <Button onClick={() => setCancel(false)}>
                                {t('Cancel')}
                            </Button>
                            <Button
                                type="submit"
                                variant="primary"
                                loading={cancelForm.processing}
                            >
                                {t('Cancel session')}
                            </Button>
                        </div>
                    </form>
                </NativeModalFrame>
            )}
        </main>
    );
}
