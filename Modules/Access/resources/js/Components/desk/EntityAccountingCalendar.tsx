import { useForm } from '@inertiajs/react';
import { useEffect, useState, type FormEvent } from 'react';
import { Button } from '@/components/design-system/Button';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { MONTHS } from '../access/entity-helpers';

import type { AccountingWindow } from '../access/types';

type State = {
    candidate: AccountingWindow;
    confirmed: AccountingWindow | null;
    current: AccountingWindow | null;
    baselineConflict: boolean;
    history: AccountingWindow[];
    scheduled: AccountingWindow[];
    preview: {
        first: AccountingWindow;
        next: AccountingWindow;
        sameReferenceYear: boolean;
        hasFutureEvidence: boolean;
        hasScheduledWindow: boolean;
        hasFiscalCounters: boolean;
    } | null;
};

export function EntityAccountingCalendar({
    href,
    name,
}: {
    href: string;
    name: string;
}) {
    const { t } = useT();
    const f = useFormat();
    const [state, setState] = useState<State>();
    const [failed, setFailed] = useState(false);
    const [loading, setLoading] = useState(true);
    const [request, setRequest] = useState({ month: '', revision: 0 });
    const form = useForm({ starts_on: '', ends_on: '', confirmed: false });
    const format = ({ start, end }: AccountingWindow) =>
        `${f.date(start)} – ${f.date(end)}`;
    const reload = (month = '') => {
        setLoading(true);
        setFailed(false);
        setRequest((current) => ({ month, revision: current.revision + 1 }));
    };

    useEffect(() => {
        const controller = new AbortController();
        const endpoint = request.month
            ? `${href}?start_month=${encodeURIComponent(request.month)}`
            : href;
        fetch(endpoint, {
            headers: { Accept: 'application/json' },
            signal: controller.signal,
        })
            .then((response) => {
                if (!response.ok) throw new Error(String(response.status));
                return response.json() as Promise<State>;
            })
            .then((data) => {
                if (!controller.signal.aborted) setState(data);
            })
            .catch(() => {
                if (!controller.signal.aborted) setFailed(true);
            })
            .finally(() => {
                if (!controller.signal.aborted) setLoading(false);
            });
        return () => controller.abort();
    }, [href, request]);

    const confirm = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (
            !state ||
            state.confirmed ||
            state.baselineConflict ||
            !form.data.confirmed ||
            loading
        )
            return;
        form.transform(({ confirmed }) => ({
            starts_on: state.candidate.start,
            ends_on: state.candidate.end,
            confirmed,
        }));
        form.post(`${href}/confirm`, {
            preserveScroll: true,
            onSuccess: () => reload(),
        });
    };
    const preview = loading || failed ? null : state?.preview;
    const formError = Object.values(form.errors)[0];

    return (
        <section
            className="calendar-entity-detail"
            aria-labelledby="entity-accounting-heading"
        >
            <h3 id="entity-accounting-heading">{name}</h3>
            {loading && <p role="status">{t('Loading calendar…')}</p>}
            {failed && (
                <div className="calendar-fetch-error">
                    <p role="alert">{t('Calendar could not be loaded.')}</p>
                    <Button size="sm" onClick={() => reload(request.month)}>
                        {t('Try again')}
                    </Button>
                </div>
            )}
            {state && !state.confirmed && !failed && (
                <form className="calendar-baseline" onSubmit={confirm}>
                    <span>{t('Accounting year to confirm')}</span>
                    <strong>{format(state.candidate)}</strong>
                    {state.baselineConflict ? (
                        <p role="status">
                            {t(
                                'Existing accounting records conflict with these dates.',
                            )}
                        </p>
                    ) : (
                        <>
                            <label>
                                <input
                                    type="checkbox"
                                    required
                                    checked={form.data.confirmed}
                                    onChange={(event) =>
                                        form.setData(
                                            'confirmed',
                                            event.target.checked,
                                        )
                                    }
                                />
                                {t('I confirm these dates for this entity.')}
                            </label>
                            {formError && (
                                <small role="alert">{formError}</small>
                            )}
                            <Button
                                type="submit"
                                variant="primary"
                                size="sm"
                                disabled={!form.data.confirmed || loading}
                                loading={form.processing}
                            >
                                {t('Confirm accounting year')}
                            </Button>
                        </>
                    )}
                </form>
            )}
            {state?.confirmed && !failed && (
                <div className="calendar-boundary">
                    <span>
                        {t(
                            state.current && !state.current.confirmed
                                ? 'Projected accounting year'
                                : 'Current accounting year',
                        )}
                    </span>
                    <strong>
                        {state.current
                            ? format(state.current)
                            : t('Fiscal year not recorded')}
                    </strong>
                </div>
            )}
            {state?.confirmed &&
                !failed &&
                (state.history.length > 0 || state.scheduled.length > 0) && (
                    <dl className="calendar-transition-preview">
                        {state.history.length > 0 && (
                            <div>
                                <dt>{t('Recorded past years')}</dt>
                                {state.history.map((window) => (
                                    <dd key={window.start}>{format(window)}</dd>
                                ))}
                            </div>
                        )}
                        {state.scheduled.length > 0 && (
                            <div>
                                <dt>{t('Upcoming confirmed years')}</dt>
                                {state.scheduled.map((window) => (
                                    <dd key={window.start}>{format(window)}</dd>
                                ))}
                            </div>
                        )}
                    </dl>
                )}
            {state?.confirmed && state.current && !failed && (
                <>
                    <div className="calendar-boundary">
                        <span>{t('Confirmed starting year')}</span>
                        <strong>{format(state.confirmed)}</strong>
                    </div>
                    <div className="calendar-field">
                        <label htmlFor="entity-accounting-preview-month">
                            {t('Preview a different start month')}
                        </label>
                        <select
                            id="entity-accounting-preview-month"
                            value={request.month}
                            onChange={(event) => reload(event.target.value)}
                        >
                            <option value="">
                                {t('Choose a start month.')}
                            </option>
                            {MONTHS.map((month, index) => (
                                <option
                                    key={month}
                                    value={index + 1}
                                    disabled={
                                        state.current?.startMonth === index + 1
                                    }
                                >
                                    {t(month)}
                                </option>
                            ))}
                        </select>
                    </div>
                </>
            )}
            {preview && (
                <div className="calendar-transition-preview" aria-live="polite">
                    <strong>
                        {t('Preview only. No accounting dates have changed.')}
                    </strong>
                    <dl>
                        <div>
                            <dt>{t('Transition year')}</dt>
                            <dd>{format(preview.first)}</dd>
                        </div>
                        <div>
                            <dt>{t('Next full year')}</dt>
                            <dd>{format(preview.next)}</dd>
                        </div>
                    </dl>
                    <p>{t('Scheduling is not available yet.')}</p>
                    {preview.hasScheduledWindow && (
                        <p>
                            {t(
                                'An accounting year is already recorded for future dates.',
                            )}
                        </p>
                    )}
                    {preview.hasFutureEvidence && (
                        <p>{t('Existing records cover these future dates.')}</p>
                    )}
                    {preview.sameReferenceYear && (
                        <p>
                            {t('Both years use the same reference sequence.')}
                        </p>
                    )}
                    {preview.hasFiscalCounters && (
                        <p>
                            {t(
                                'Existing reference numbers and counters are kept.',
                            )}
                        </p>
                    )}
                </div>
            )}
        </section>
    );
}
