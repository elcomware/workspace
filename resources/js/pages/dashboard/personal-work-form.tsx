import { Button } from '@/components/design-system/Button';
import { CheckboxField, Combobox } from '@/components/design-system/Controls';
import { DateField } from '@/components/design-system/DateField';
import { HelpTip } from '@/components/design-system/HelpTip';
import { useT } from '@/lib/i18n';
import { CalendarDays, X } from 'lucide-react';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import type { PersonalItem, PersonalLink } from './types';

const cookie = () =>
    decodeURIComponent(
        document.cookie
            .split('; ')
            .find((part) => part.startsWith('XSRF-TOKEN='))
            ?.slice(11) ?? '',
    );

export async function personalRequest(
    url: string,
    method = 'GET',
    payload?: object,
) {
    const response = await fetch(url, {
        method,
        headers: {
            Accept: 'application/json',
            ...(payload
                ? {
                      'Content-Type': 'application/json',
                      'X-XSRF-TOKEN': cookie(),
                  }
                : {}),
        },
        ...(payload ? { body: JSON.stringify(payload) } : {}),
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) {
        const errors = data.errors as Record<string, string[]> | undefined;
        throw new Error(
            errors
                ? Object.values(errors)[0]?.[0]
                : 'We could not save the changes. Try again.',
        );
    }
    return data;
}

function LinkPicker({
    base,
    kind,
    value,
    onChange,
    initial,
}: {
    base: string;
    kind: 'project' | 'contribution';
    value: PersonalLink | null;
    onChange: (x: PersonalLink | null) => void;
    initial?: number;
}) {
    const { t } = useT();
    const [search, setSearch] = useState('');
    const [page, setPage] = useState(1);
    const [items, setItems] = useState<PersonalLink[]>([]);
    const [more, setMore] = useState(false);
    const [failed, setFailed] = useState(false);
    const [loading, setLoading] = useState(false);
    useEffect(() => {
        if (!initial) return;
        const controller = new AbortController();
        void fetch(
            base +
                '/choices?' +
                new URLSearchParams({ kind, selected: String(initial) }),
            {
                headers: { Accept: 'application/json' },
                signal: controller.signal,
            },
        )
            .then((r) => (r.ok ? r.json() : Promise.reject()))
            .then((data: { items: PersonalLink[] }) => {
                if (!controller.signal.aborted && data.items[0])
                    onChange(data.items[0]);
                else if (!controller.signal.aborted) setFailed(true);
            })
            .catch(() => {
                if (!controller.signal.aborted) setFailed(true);
            });
        return () => controller.abort();
    }, [initial, base, kind, onChange]);
    useEffect(() => {
        const controller = new AbortController();
        const timer = window.setTimeout(() => {
            setLoading(true);
            setFailed(false);
            void fetch(
                base +
                    '/choices?' +
                    new URLSearchParams({ kind, search, page: String(page) }),
                {
                    headers: { Accept: 'application/json' },
                    signal: controller.signal,
                },
            )
                .then((r) => (r.ok ? r.json() : Promise.reject()))
                .then((data: { items: PersonalLink[]; more: boolean }) => {
                    if (!controller.signal.aborted) {
                        setItems(data.items);
                        setMore(data.more);
                    }
                })
                .catch(() => {
                    if (!controller.signal.aborted) setFailed(true);
                })
                .finally(() => {
                    if (!controller.signal.aborted) setLoading(false);
                });
        }, 250);
        return () => {
            window.clearTimeout(timer);
            controller.abort();
        };
    }, [base, kind, search, page]);
    const options = [
        { value: '', label: t('None') },
        ...[
            ...(value && !items.some((x) => x.id === value.id) ? [value] : []),
            ...items,
        ].map((x) => ({ value: String(x.id), label: x.label })),
    ];
    return (
        <div className="pw-field">
            <label htmlFor={'pw-search-' + kind}>
                {t(kind === 'project' ? 'Project' : 'Goal')}{' '}
                <HelpTip label={t('Optional link')}>
                    {t('A link does not change the shared project or goal.')}
                </HelpTip>
            </label>
            <input
                id={'pw-search-' + kind}
                value={search}
                placeholder={t(
                    kind === 'project' ? 'Find project' : 'Find goal',
                )}
                onChange={(e) => {
                    setSearch(e.target.value);
                    setPage(1);
                }}
            />
            <Combobox
                label={t(kind === 'project' ? 'Project' : 'Goal')}
                options={options}
                value={value ? String(value.id) : ''}
                disabled={loading}
                onChange={(v) => {
                    const selected = options.find((x) => x.value === v);
                    onChange(
                        selected && v
                            ? { id: Number(v), label: selected.label }
                            : null,
                    );
                }}
            />
            <div className="pw-small-row">
                {failed ? (
                    <small role="alert">{t('Link unavailable')}</small>
                ) : null}
                {page > 1 ? (
                    <Button size="sm" onClick={() => setPage(page - 1)}>
                        {t('Previous')}
                    </Button>
                ) : null}
                {more ? (
                    <Button size="sm" onClick={() => setPage(page + 1)}>
                        {t('Next')}
                    </Button>
                ) : null}
            </div>
        </div>
    );
}

type Detail = Pick<
    PersonalItem,
    'id' | 'title' | 'due_on' | 'version' | 'status'
> & { notes: string | null };
const emptyDetail: Detail = {
    id: 0,
    title: '',
    due_on: '',
    version: 0,
    status: 'todo',
    notes: null,
};

export function PersonalForm({
    base,
    today,
    edit,
    goal,
    close,
    saved,
}: {
    base: string;
    today: string;
    edit?: PersonalItem;
    goal?: number;
    close: () => void;
    saved: () => void;
}) {
    const { t } = useT();
    const [detail, setDetail] = useState<Detail>(
        edit ? { ...edit, notes: null } : { ...emptyDetail, due_on: today },
    );
    const [frequency, setFrequency] = useState('once');
    const [interval, setInterval] = useState('1');
    const [weekdays, setWeekdays] = useState<number[]>([]);
    const [monthDay, setMonthDay] = useState(today.slice(-2));
    const [monthPolicy, setMonthPolicy] = useState('skip');
    const [endMode, setEndMode] = useState('never');
    const [until, setUntil] = useState('');
    const [count, setCount] = useState('10');
    const [start, setStart] = useState('');
    const [end, setEnd] = useState('');
    const [project, setProject] = useState<PersonalLink | null>(null);
    const [contribution, setContribution] = useState<PersonalLink | null>(null);
    const [busy, setBusy] = useState(false);
    const [loading, setLoading] = useState(!!edit);
    const [error, setError] = useState('');
    const label = edit ? t('Edit personal task') : t('New personal task');
    const dialog = useRef<HTMLDialogElement>(null);
    useEffect(() => {
        const current = dialog.current;
        current?.showModal();
        return () => current?.close();
    }, []);
    useEffect(() => {
        if (!edit) return;
        let cancelled = false;
        void personalRequest(base + '/' + edit.id)
            .then((data: Detail) => {
                if (!cancelled) setDetail(data);
            })
            .catch(() => {
                if (!cancelled) setError(t('This task is unavailable.'));
            })
            .finally(() => {
                if (!cancelled) setLoading(false);
            });
        return () => {
            cancelled = true;
        };
    }, [base, edit, t]);
    async function submit(event: FormEvent) {
        event.preventDefault();
        setBusy(true);
        setError('');
        try {
            const data = edit
                ? {
                      title: detail.title,
                      due_on: detail.due_on,
                      version: detail.version,
                  }
                : {
                      title: detail.title,
                      notes: detail.notes,
                      due_on: detail.due_on,
                      frequency,
                      interval: frequency === 'once' ? 1 : Number(interval),
                      weekdays: frequency === 'weekly' ? weekdays : [],
                      ...(frequency === 'monthly'
                          ? {
                                month_day: Number(monthDay),
                                month_policy: monthPolicy,
                            }
                          : {}),
                      ...(frequency !== 'once' && endMode === 'until'
                          ? { until }
                          : {}),
                      ...(frequency !== 'once' && endMode === 'count'
                          ? { count: Number(count) }
                          : {}),
                      start: start || null,
                      end: end || null,
                      project: project?.id ?? null,
                      contribution: contribution?.id ?? null,
                  };
            await personalRequest(
                base + (edit ? '/' + edit.id : ''),
                edit ? 'PATCH' : 'POST',
                data,
            );
            saved();
            close();
        } catch (e) {
            setError(
                t(
                    e instanceof Error
                        ? e.message
                        : 'We could not save the changes. Try again.',
                ),
            );
        } finally {
            setBusy(false);
        }
    }
    return (
        <dialog
            ref={dialog}
            className="pw-dialog pw-task-dialog"
            aria-label={label}
            onCancel={(e) => {
                e.preventDefault();
                if (!busy) close();
            }}
        >
            <form className="pw-form" onSubmit={submit}>
                <header className="pw-toolbar pw-task-header">
                    <div className="pw-task-heading">
                        <span className="v-icon-tile" aria-hidden="true">
                            <CalendarDays size={20} />
                        </span>
                        <div>
                            <h2>{label}</h2>
                            <small>
                                {t('Only you can see personal tasks.')}
                            </small>
                        </div>
                    </div>
                    <Button
                        variant="icon"
                        aria-label={t('Close')}
                        onClick={close}
                        disabled={busy}
                    >
                        <X size={18} />
                    </Button>
                </header>
                <label className="pw-field">
                    {t('Title')}
                    <input
                        autoFocus
                        required
                        maxLength={180}
                        value={detail.title}
                        onChange={(e) =>
                            setDetail({ ...detail, title: e.target.value })
                        }
                    />
                </label>
                <div className="pw-form-grid">
                    <div className="pw-field">
                        <label>{t('Due date')}</label>
                        <DateField
                            label={t('Due date')}
                            required
                            value={detail.due_on}
                            onChange={(value) => {
                                setDetail({ ...detail, due_on: value });
                                if (frequency === 'monthly')
                                    setMonthDay(value.slice(-2));
                            }}
                        />
                    </div>
                    {!edit && (
                        <div className="pw-field">
                            <label>{t('Repeat')}</label>
                            <Combobox
                                label={t('Repeat')}
                                options={[
                                    'once',
                                    'daily',
                                    'weekly',
                                    'monthly',
                                ].map((value) => ({
                                    value,
                                    label: t(
                                        (
                                            {
                                                once: 'Does not repeat',
                                                daily: 'Daily',
                                                weekly: 'Weekly',
                                                monthly: 'Monthly',
                                            } as Record<string, string>
                                        )[value],
                                    ),
                                }))}
                                value={frequency}
                                onChange={(v) => {
                                    setFrequency(v);
                                    setInterval('1');
                                    setWeekdays([]);
                                    setEndMode('never');
                                    setMonthDay(detail.due_on.slice(-2));
                                }}
                            />
                        </div>
                    )}
                </div>
                {!edit && frequency !== 'once' && (
                    <div className="pw-repeat">
                        <div
                            className={
                                'pw-form-grid' +
                                (frequency === 'weekly'
                                    ? ' pw-repeat-weekly'
                                    : '')
                            }
                        >
                            <label className="pw-field">
                                {t('Repeat every')}
                                <input
                                    type="number"
                                    min="1"
                                    max={frequency === 'daily' ? 365 : 30}
                                    required
                                    value={interval}
                                    onChange={(e) =>
                                        setInterval(e.target.value)
                                    }
                                />
                            </label>
                            {frequency === 'monthly' && (
                                <label className="pw-field">
                                    {t('Day of month')}
                                    <input
                                        type="number"
                                        min="1"
                                        max="31"
                                        value={monthDay}
                                        onChange={(e) =>
                                            setMonthDay(e.target.value)
                                        }
                                    />
                                </label>
                            )}
                            {frequency === 'weekly' && (
                                <fieldset className="pw-week">
                                    <legend>{t('Days of week')}</legend>
                                    {[
                                        'Mon',
                                        'Tue',
                                        'Wed',
                                        'Thu',
                                        'Fri',
                                        'Sat',
                                        'Sun',
                                    ].map((day, index) => (
                                        <CheckboxField
                                            key={day}
                                            label={t(day)}
                                            checked={weekdays.includes(
                                                index + 1,
                                            )}
                                            onChange={(checked) =>
                                                setWeekdays(
                                                    checked
                                                        ? [
                                                              ...weekdays,
                                                              index + 1,
                                                          ]
                                                        : weekdays.filter(
                                                              (d) =>
                                                                  d !==
                                                                  index + 1,
                                                          ),
                                                )
                                            }
                                        />
                                    ))}
                                </fieldset>
                            )}
                        </div>
                        {frequency === 'monthly' && (
                            <div className="pw-field">
                                <label>{t('Short months')}</label>
                                <Combobox
                                    label={t('Short months')}
                                    options={[
                                        {
                                            value: 'skip',
                                            label: t('Skip this month'),
                                        },
                                        {
                                            value: 'last_day',
                                            label: t('Use last day'),
                                        },
                                    ]}
                                    value={monthPolicy}
                                    onChange={setMonthPolicy}
                                />
                            </div>
                        )}
                        <div className="pw-form-grid">
                            <div className="pw-field">
                                <label>{t('End repeat')}</label>
                                <Combobox
                                    label={t('End repeat')}
                                    options={[
                                        { value: 'never', label: t('Never') },
                                        { value: 'until', label: t('On date') },
                                        {
                                            value: 'count',
                                            label: t('After occurrences'),
                                        },
                                    ]}
                                    value={endMode}
                                    onChange={setEndMode}
                                />
                            </div>
                            {endMode === 'until' && (
                                <div className="pw-field">
                                    <label>{t('End date')}</label>
                                    <DateField
                                        label={t('End date')}
                                        required
                                        value={until}
                                        onChange={setUntil}
                                    />
                                </div>
                            )}
                            {endMode === 'count' && (
                                <label className="pw-field">
                                    {t('Occurrences')}
                                    <input
                                        type="number"
                                        min="1"
                                        max="10000"
                                        value={count}
                                        required
                                        onChange={(e) =>
                                            setCount(e.target.value)
                                        }
                                    />
                                </label>
                            )}
                        </div>
                    </div>
                )}
                {!edit && (
                    <div className="pw-form-grid">
                        <label className="pw-field">
                            {t('Start time')}
                            <input
                                type="time"
                                value={start}
                                onChange={(e) => setStart(e.target.value)}
                            />
                        </label>
                        <label className="pw-field">
                            {t('End time')}
                            <input
                                type="time"
                                value={end}
                                onChange={(e) => setEnd(e.target.value)}
                            />
                        </label>
                    </div>
                )}
                <label className="pw-field">
                    {t('Notes')}
                    <textarea
                        rows={3}
                        maxLength={4000}
                        readOnly={!!edit}
                        value={detail.notes ?? ''}
                        onChange={(e) =>
                            setDetail({ ...detail, notes: e.target.value })
                        }
                    />
                </label>
                {!edit && (
                    <div className="pw-form-grid">
                        <LinkPicker
                            base={base}
                            kind="project"
                            value={project}
                            onChange={setProject}
                        />
                        <LinkPicker
                            base={base}
                            kind="contribution"
                            value={contribution}
                            onChange={setContribution}
                            initial={goal}
                        />
                    </div>
                )}
                {error && (
                    <p role="alert" className="pw-error">
                        {error}
                    </p>
                )}
                <footer className="pw-toolbar pw-task-footer">
                    <Button onClick={close} disabled={busy}>
                        {t('Cancel')}
                    </Button>
                    <Button
                        variant="primary"
                        type="submit"
                        loading={busy}
                        disabled={
                            loading ||
                            !detail.title.trim() ||
                            !detail.due_on ||
                            (frequency === 'weekly' && !weekdays.length)
                        }
                    >
                        {t(edit ? 'Save changes' : 'Create task')}
                    </Button>
                </footer>
            </form>
        </dialog>
    );
}
