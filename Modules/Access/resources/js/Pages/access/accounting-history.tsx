import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, CalendarRange } from 'lucide-react';
import type { FormEvent } from 'react';
import { Button } from '@/components/design-system/Button';
import { DateField } from '@/components/design-system/DateField';
import { HelpTip } from '@/components/design-system/HelpTip';
import { Panel } from '@/components/design-system/Panel';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import '../../Components/desk/calendars.css';

type Window = { start: string; end: string };
type Props = {
    organization: string;
    entity: { id: number; name: string; status: 'active' | 'archived' };
    windows: { data: Window[]; currentPage: number; lastPage: number };
    lookup: { date: string; window: Window | null } | null;
};

export default function AccountingHistory({
    organization,
    entity,
    windows,
    lookup,
}: Props) {
    const { t } = useT();
    const f = useFormat();
    const base = `/work/${organization}/access/calendars`;
    const href = `${base}/entities/${entity.id}/history`;
    const form = useForm({ as_of: lookup?.date ?? '' });
    const format = ({ start, end }: Window) =>
        `${f.date(start)} – ${f.date(end)}`;
    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.get(href, { preserveScroll: true });
    };
    const navigate = (page: number) =>
        router.get(
            href,
            { page, ...(lookup ? { as_of: lookup.date } : {}) },
            { preserveScroll: true },
        );

    return (
        <div className="calendar-desk">
            <Head title={t('Accounting year history')} />
            <Link href={base} className="calendar-back">
                <ArrowLeft size={16} aria-hidden="true" />
                {t('Calendars')}
            </Link>
            <header className="calendar-heading">
                <span className="v-icon-tile">
                    <CalendarRange size={20} aria-hidden="true" />
                </span>
                <h1>{t('Accounting year history')}</h1>
                <HelpTip label={t('Accounting year history')}>
                    {t(
                        'Only recorded accounting years are shown. Dates are not inferred.',
                    )}
                </HelpTip>
            </header>
            <div className="calendar-grid">
                <Panel className="calendar-panel" title={entity.name}>
                    {entity.status === 'archived' && (
                        <span>{t('Archived')}</span>
                    )}
                    <form className="calendar-form" onSubmit={submit}>
                        <div className="calendar-field">
                            <DateField
                                name="as_of"
                                label={t('Date')}
                                emptyLabel={t('Select a date')}
                                value={form.data.as_of}
                                onChange={(date) => form.setData('as_of', date)}
                                required
                            />
                        </div>
                        <div className="calendar-buttons">
                            <Button
                                type="submit"
                                size="sm"
                                variant="primary"
                                loading={form.processing}
                            >
                                {t('Find recorded year')}
                            </Button>
                            {lookup && (
                                <Link className="calendar-back" href={href}>
                                    {t('Clear date')}
                                </Link>
                            )}
                        </div>
                        {form.errors.as_of && (
                            <small role="alert">{form.errors.as_of}</small>
                        )}
                    </form>
                    {lookup && (
                        <div className="calendar-window" role="status">
                            <span>{f.date(lookup.date)}</span>
                            <strong>
                                {lookup.window
                                    ? format(lookup.window)
                                    : t(
                                          'No recorded accounting year includes this date.',
                                      )}
                            </strong>
                        </div>
                    )}
                </Panel>
                <Panel
                    className="calendar-panel"
                    title={t('Recorded accounting years')}
                >
                    {windows.data.length ? (
                        <ul className="calendar-entities">
                            {windows.data.map((window) => (
                                <li key={window.start}>
                                    <strong>{format(window)}</strong>
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <p>{t('No recorded accounting years on this page.')}</p>
                    )}
                    {(windows.lastPage > 1 || windows.currentPage > 1) && (
                        <div className="calendar-buttons">
                            <Button
                                size="sm"
                                disabled={windows.currentPage <= 1}
                                onClick={() =>
                                    navigate(
                                        Math.min(
                                            windows.lastPage,
                                            windows.currentPage - 1,
                                        ),
                                    )
                                }
                            >
                                {t('Previous')}
                            </Button>
                            <Button
                                size="sm"
                                disabled={
                                    windows.currentPage >= windows.lastPage
                                }
                                onClick={() =>
                                    navigate(windows.currentPage + 1)
                                }
                            >
                                {t('Next')}
                            </Button>
                        </div>
                    )}
                </Panel>
            </div>
        </div>
    );
}
