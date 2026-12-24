import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, ArrowUpRight, CalendarRange, Landmark } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { Button } from '@/components/design-system/Button';
import { HelpTip } from '@/components/design-system/HelpTip';
import { Panel } from '@/components/design-system/Panel';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { MONTHS } from '../../Components/access/entity-helpers';
import type {
    AccountingWindow,
    EntityAccountingSummary,
} from '../../Components/access/types';
import { EntityAccountingCalendar } from '../../Components/desk/EntityAccountingCalendar';
import '../../Components/desk/calendars.css';

type Window = { start: string; end: string; startMonth: number };
type Rule = { startMonth: number; effectiveFrom: string };
type Props = {
    organization: { slug: string };
    today: string;
    nextEffective: string | null;
    reporting: {
        current: Window | null;
        scheduled: Window | null;
        history: Rule[];
    };
    archivedEntities: {
        data: { id: number; name: string }[];
        currentPage: number;
        lastPage: number;
    };
    entities: Array<{
        id: number;
        name: string;
        startMonth: number;
        calendar: EntityAccountingSummary & {
            scheduled: AccountingWindow | null;
        };
    }>;
};

function firstWindowEnd(date: string, month: number): string {
    const selected = new Date(date + 'T00:00:00Z');
    const nextYear =
        selected.getUTCFullYear() + Number(selected.getUTCMonth() + 1 >= month);
    const end = new Date(0);
    end.setUTCFullYear(nextYear, month - 1, 0);
    return end.toISOString().slice(0, 10);
}

export default function Calendars({
    organization,
    today,
    nextEffective,
    reporting,
    entities,
    archivedEntities,
}: Props) {
    const { t } = useT();
    const f = useFormat();
    const base = `/work/${organization.slug}/access`;
    const [editing, setEditing] = useState(false);
    const [selected, setSelected] = useState<number | null>(null);
    const activeEntity = entities.find((item) => item.id === selected);
    const form = useForm({
        start_month: '',
        effective_from: nextEffective ?? today,
    });
    const month = (m: number) => t(MONTHS[m - 1]);
    const years = (start: string, end: string) =>
        `${f.date(start)} – ${f.date(end)}`;
    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.post(`${base}/calendars`, {
            preserveScroll: true,
            onSuccess: () => {
                setEditing(false);
                form.reset();
            },
        });
    };
    const open = () => {
        form.setData({
            start_month: '',
            effective_from: nextEffective ?? today,
        });
        form.clearErrors();
        setEditing(true);
    };
    const previewEnd =
        form.data.start_month &&
        /^\d{4}-\d{2}-\d{2}$/.test(form.data.effective_from)
            ? firstWindowEnd(
                  form.data.effective_from,
                  Number(form.data.start_month),
              )
            : null;

    return (
        <div className="suite calendar-desk" data-workspace="direction">
            <Head title={t('Calendars')} />
            <Link href={base} className="calendar-back">
                <ArrowLeft size={16} aria-hidden="true" />{' '}
                {t('Organisation settings')}
            </Link>
            <header className="calendar-heading">
                <span className="v-icon-tile">
                    <CalendarRange size={20} aria-hidden="true" />
                </span>
                <h1>{t('Calendars')}</h1>
            </header>
            <div className="calendar-grid">
                <Panel className="calendar-panel">
                    <div className="calendar-title">
                        <h2>{t('Company reporting year')}</h2>
                        <HelpTip label={t('About the reporting year')}>
                            {t(
                                'For company reporting, not accounting, pay cycles or leave. Existing reports keep their saved dates.',
                            )}
                        </HelpTip>
                    </div>
                    <div className="calendar-window">
                        <span>{t('Current reporting year')}</span>
                        <strong>
                            {reporting.current
                                ? years(
                                      reporting.current.start,
                                      reporting.current.end,
                                  )
                                : t('Not configured')}
                        </strong>
                    </div>
                    {reporting.scheduled && (
                        <div className="calendar-window">
                            <span>{t('Scheduled reporting period')}</span>
                            <strong>
                                {years(
                                    reporting.scheduled.start,
                                    reporting.scheduled.end,
                                )}
                            </strong>
                            <small>
                                {t('Year starts')}:{' '}
                                {month(reporting.scheduled.startMonth)}
                            </small>
                        </div>
                    )}
                    {!editing && !reporting.scheduled && (
                        <Button variant="primary" onClick={open}>
                            {t(
                                reporting.current
                                    ? 'Schedule change'
                                    : 'Set reporting year',
                            )}
                        </Button>
                    )}
                    {editing && !reporting.scheduled && (
                        <form className="calendar-form" onSubmit={submit}>
                            <div className="calendar-field">
                                <label htmlFor="reporting-start-month">
                                    {t('Start month')}
                                </label>
                                <select
                                    id="reporting-start-month"
                                    autoFocus
                                    required
                                    value={form.data.start_month}
                                    onChange={(event) =>
                                        form.setData(
                                            'start_month',
                                            event.target.value,
                                        )
                                    }
                                    aria-describedby={
                                        form.errors.start_month
                                            ? 'reporting-month-error'
                                            : undefined
                                    }
                                >
                                    <option value="">
                                        {t('Choose a start month.')}
                                    </option>
                                    {MONTHS.map((name, i) => (
                                        <option
                                            key={name}
                                            value={i + 1}
                                            disabled={
                                                reporting.current
                                                    ?.startMonth ===
                                                i + 1
                                            }
                                        >
                                            {t(name)}
                                        </option>
                                    ))}
                                </select>
                                {form.errors.start_month && (
                                    <small
                                        id="reporting-month-error"
                                        role="alert"
                                    >
                                        {form.errors.start_month}
                                    </small>
                                )}
                            </div>
                            <div className="calendar-field">
                                <label htmlFor="reporting-effective-from">
                                    {t('Effective from')}
                                </label>
                                <input
                                    id="reporting-effective-from"
                                    type="date"
                                    required
                                    min={today}
                                    max="9998-12-31"
                                    value={form.data.effective_from}
                                    readOnly={nextEffective !== null}
                                    onChange={(event) =>
                                        form.setData(
                                            'effective_from',
                                            event.target.value,
                                        )
                                    }
                                    aria-describedby={
                                        form.errors.effective_from
                                            ? 'reporting-date-error'
                                            : undefined
                                    }
                                />
                                {form.errors.effective_from && (
                                    <small
                                        id="reporting-date-error"
                                        role="alert"
                                    >
                                        {form.errors.effective_from}
                                    </small>
                                )}
                            </div>
                            {previewEnd && (
                                <div
                                    className="calendar-preview"
                                    aria-live="polite"
                                >
                                    <span>{t('First reporting period')}</span>
                                    <strong>
                                        {years(
                                            form.data.effective_from,
                                            previewEnd,
                                        )}
                                    </strong>
                                </div>
                            )}
                            <div className="calendar-buttons">
                                <Button
                                    variant="ghost"
                                    onClick={() => setEditing(false)}
                                >
                                    {t('Cancel')}
                                </Button>
                                <Button
                                    variant="primary"
                                    type="submit"
                                    loading={form.processing}
                                >
                                    {t('Save reporting year')}
                                </Button>
                            </div>
                        </form>
                    )}
                    {reporting.history.length > 0 && (
                        <details className="calendar-history">
                            <summary>{t('Change history')}</summary>
                            <ul>
                                {reporting.history.map((rule) => (
                                    <li key={rule.effectiveFrom}>
                                        <time dateTime={rule.effectiveFrom}>
                                            {f.date(rule.effectiveFrom)}
                                        </time>
                                        <strong>
                                            {month(rule.startMonth)}
                                        </strong>
                                    </li>
                                ))}
                            </ul>
                        </details>
                    )}
                </Panel>
                <Panel className="calendar-panel" id="accounting">
                    <div className="calendar-title">
                        <Landmark size={18} aria-hidden="true" />
                        <h2>{t('Accounting fiscal years')}</h2>
                        <HelpTip label={t('About accounting fiscal years')}>
                            {t(
                                'Each legal entity has its own fiscal calendar. These dates use its current settings; past years are not inferred.',
                            )}
                        </HelpTip>
                    </div>
                    {entities.length ? (
                        <ul className="calendar-entities">
                            {entities.map((entity) => (
                                <li key={entity.id}>
                                    <div>
                                        <strong>{entity.name}</strong>
                                        <small>
                                            {entity.calendar.current
                                                ? years(
                                                      entity.calendar.current
                                                          .start,
                                                      entity.calendar.current
                                                          .end,
                                                  )
                                                : entity.calendar.state ===
                                                    'unconfirmed'
                                                  ? `${t('Accounting year not confirmed')} · ${t(MONTHS[entity.startMonth - 1])}`
                                                  : t(
                                                        'Fiscal year not recorded',
                                                    )}
                                            {entity.calendar.state ===
                                                'projected' && (
                                                <>
                                                    {' '}
                                                    ·{' '}
                                                    {t(
                                                        'Projected accounting year',
                                                    )}
                                                </>
                                            )}
                                        </small>
                                    </div>
                                    <div className="calendar-entity-actions">
                                        <Button
                                            size="sm"
                                            variant="ghost"
                                            aria-expanded={
                                                selected === entity.id
                                            }
                                            aria-label={`${t('Accounting calendar')}: ${entity.name}`}
                                            onClick={() =>
                                                setSelected((current) =>
                                                    current === entity.id
                                                        ? null
                                                        : entity.id,
                                                )
                                            }
                                        >
                                            {t('Accounting calendar')}
                                        </Button>
                                        <Link
                                            href={`${base}/entities?open=${entity.id}`}
                                            aria-label={`${t('Open legal entity')}: ${entity.name}`}
                                        >
                                            <ArrowUpRight
                                                size={16}
                                                aria-hidden="true"
                                            />{' '}
                                            {t('Open legal entity')}
                                        </Link>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <p>{t('No active legal entities.')}</p>
                    )}
                    {activeEntity && (
                        <>
                            <EntityAccountingCalendar
                                key={activeEntity.id}
                                href={`${base}/calendars/entities/${activeEntity.id}`}
                                name={activeEntity.name}
                            />
                            <Link
                                className="calendar-back"
                                href={`${base}/calendars/entities/${activeEntity.id}/history`}
                            >
                                {t('View history')}
                            </Link>
                        </>
                    )}
                    {(archivedEntities.data.length > 0 ||
                        archivedEntities.currentPage > 1) && (
                        <section
                            className="calendar-history"
                            aria-labelledby="archived-accounting-calendars"
                        >
                            <h3 id="archived-accounting-calendars">
                                {t('Archived entity calendars')}
                            </h3>
                            <ul className="calendar-entities">
                                {archivedEntities.data.map((entity) => (
                                    <li key={entity.id}>
                                        <strong>{entity.name}</strong>
                                        <Link
                                            href={`${base}/calendars/entities/${entity.id}/history`}
                                            aria-label={`${t('View history')}: ${entity.name}`}
                                        >
                                            {t('View history')}
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                            {(archivedEntities.lastPage > 1 ||
                                archivedEntities.currentPage > 1) && (
                                <div className="calendar-buttons">
                                    {archivedEntities.currentPage > 1 && (
                                        <Link
                                            className="calendar-back"
                                            href={`${base}/calendars?archived_page=${Math.min(archivedEntities.lastPage, archivedEntities.currentPage - 1)}`}
                                        >
                                            {t('Previous')}
                                        </Link>
                                    )}
                                    {archivedEntities.currentPage <
                                        archivedEntities.lastPage && (
                                        <Link
                                            className="calendar-back"
                                            href={`${base}/calendars?archived_page=${archivedEntities.currentPage + 1}`}
                                        >
                                            {t('Next')}
                                        </Link>
                                    )}
                                </div>
                            )}
                        </section>
                    )}
                </Panel>
            </div>
        </div>
    );
}
