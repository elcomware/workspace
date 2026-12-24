import { Button } from '@/components/design-system/Button';
import { StatusChip } from '@/components/design-system/Controls';
import { HelpTip } from '@/components/design-system/HelpTip';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { useEffect, useState, type FormEvent } from 'react';

export const treatments = [
    'taxable',
    'zero_rated',
    'exempt',
    'out_of_scope',
] as const;
export type Treatment = (typeof treatments)[number];
type Reason = 'disabled' | 'requires_postgresql' | null;
type Activation = {
    id: number;
    versionId: number;
    startsOn: string;
    endsOn: string;
    fiscalYearStartsOn: string;
    fiscalYearEndsOn: string;
    revokedAt: string | null;
};
type FiscalWindow = { start: string; end: string };
type PolicyState = {
    canActivate: boolean;
    reason: Reason;
    activation: Activation | null;
    fiscalYear: FiscalWindow | null;
};
type Estimate = {
    id: number;
    assessmentDate: string;
    fiscalYearStartsOn: string;
    fiscalYearEndsOn: string;
    currency: string;
    treatment: Treatment;
    rate: string;
    net: string;
    estimatedTax: string;
    gross: string;
    calculationBasis: { source_reference: string; version_id: number };
};
export type ReviewedHistory = {
    reason: Reason;
    estimates: Estimate[];
    nextBefore: number | null;
};
type Entity = { id: number; fiscalYearStartMonth: number };
type Policy = {
    id: number;
    sourceReference: string;
    effectiveFrom: string;
    effectiveTo: string | null;
};

export function entityUrl(
    url: string,
    entity: number,
    options: Record<string, string> = {},
) {
    return (
        url + '?' + new URLSearchParams({ entity: String(entity), ...options })
    );
}

export async function taxRequest<T>(
    url: string,
    options: { signal: AbortSignal } | { payload: Record<string, unknown> },
) {
    const write = 'payload' in options;
    const token = write
        ? document.cookie
              .split('; ')
              .find((item) => item.startsWith('XSRF-TOKEN='))
        : undefined;
    const response = await fetch(url, {
        method: write ? 'POST' : 'GET',
        signal: write ? undefined : options.signal,
        headers: {
            Accept: 'application/json',
            ...(write
                ? {
                      'Content-Type': 'application/json',
                      'X-XSRF-TOKEN': decodeURIComponent(
                          token?.slice(11) ?? '',
                      ),
                  }
                : {}),
        },
        body: write ? JSON.stringify(options.payload) : undefined,
        cache: 'no-store',
    });
    if (!response.ok) {
        if (response.status === 422) {
            const failure: { errors?: Record<string, string[]> } =
                await response.json();
            const first = Object.values(failure.errors ?? {}).flat()[0];
            if (first) throw new Error(first);
        }
        if (response.status === 403)
            throw new Error('You cannot manage this tax setting.');
        if (response.status === 409)
            throw new Error('Tax estimates are unavailable.');
        throw new Error('Tax estimate request could not be completed.');
    }
    return (await response.json()) as T;
}

export function TaxVersionUse({
    endpoint,
    entity,
    policy,
    today,
    done,
    writing,
}: {
    endpoint: string;
    entity: Entity;
    policy: Policy;
    today: string;
    done: () => void;
    writing: (value: boolean) => void;
}) {
    const { t } = useT();
    const f = useFormat();
    const first = policy.effectiveFrom > today ? policy.effectiveFrom : today;
    const [start, setStart] = useState(first);
    const [end, setEnd] = useState('');
    const [state, setState] = useState<PolicyState>();
    const [loadedDate, setLoadedDate] = useState('');
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    const [confirm, setConfirm] = useState<'activate' | 'revoke'>();
    const calendarDate = start || first;
    const year = loadedDate === calendarDate ? state?.fiscalYear : undefined;
    const maxEnd =
        year && policy.effectiveTo && policy.effectiveTo < year.end
            ? policy.effectiveTo
            : year?.end;
    useEffect(() => {
        const cancel = new AbortController();
        void taxRequest<PolicyState>(
            entityUrl(endpoint, entity.id, { calendar_date: calendarDate }),
            {
                signal: cancel.signal,
            },
        )
            .then((data) => {
                if (!cancel.signal.aborted) {
                    setState(data);
                    setLoadedDate(calendarDate);
                }
            })
            .catch((e: Error) => {
                if (!cancel.signal.aborted) setError(e.message);
            });
        return () => cancel.abort();
    }, [endpoint, entity.id, calendarDate]);
    const activation = state?.activation;
    const fiscal = activation
        ? {
              start: activation.fiscalYearStartsOn,
              end: activation.fiscalYearEndsOn,
          }
        : year;
    async function save() {
        if (!confirm || busy || (confirm === 'activate' && !year)) return;
        setBusy(true);
        writing(true);
        setError('');
        try {
            const { activation: result } = await taxRequest<{
                activation: Activation;
            }>(endpoint + '/' + confirm, {
                payload: {
                    entity: entity.id,
                    ...(confirm === 'activate'
                        ? { starts_on: start, ends_on: end }
                        : {}),
                },
            });
            setState(
                (previous) =>
                    previous && {
                        ...previous,
                        canActivate: false,
                        activation: result,
                    },
            );
            setConfirm(undefined);
        } catch (e) {
            setError(
                e instanceof Error
                    ? e.message
                    : 'Tax estimate request could not be completed.',
            );
        } finally {
            setBusy(false);
            writing(false);
        }
    }
    return (
        <section
            className="inv-tax-record"
            aria-label={t('Use for tax estimates')}
        >
            <div className="inv-tax-title-line">
                <h3>
                    {t('Use for tax estimates')} ·{' '}
                    {t('Version :version', { version: policy.id })}
                </h3>
                <Button
                    size="sm"
                    variant="ghost"
                    onClick={done}
                    disabled={busy}
                >
                    {t('Back to settings')}
                </Button>
            </div>
            <p>
                {t('Source')}: {policy.sourceReference}
            </p>
            {fiscal && (
                <p>
                    {t('Fiscal year')}: {f.date(fiscal.start)} –{' '}
                    {f.date(fiscal.end)}
                </p>
            )}
            {year === null && !activation && (
                <p role="status">
                    {t('No accounting year is recorded for this date.')}
                </p>
            )}
            {!state && !error && (
                <p role="status">{t('Loading tax estimate data…')}</p>
            )}
            {state?.reason && <p>{t('Tax estimates are unavailable.')}</p>}
            {error && <p role="alert">{t(error)}</p>}
            {activation && (
                <>
                    <div className="inv-tax-activation-state">
                        <StatusChip
                            value={
                                activation.revokedAt
                                    ? t('Revoked')
                                    : activation.startsOn > today
                                      ? t('Scheduled')
                                      : activation.endsOn < today
                                        ? t('Ended')
                                        : t('Activated')
                            }
                        />
                        <p>
                            {f.date(activation.startsOn)} –{' '}
                            {f.date(activation.endsOn)}
                        </p>
                    </div>
                    {!activation.revokedAt && (
                        <Button
                            size="sm"
                            className="inv-tax-compact-action"
                            onClick={() => setConfirm('revoke')}
                            disabled={busy || !!confirm}
                        >
                            {t('Revoke use')}
                        </Button>
                    )}
                </>
            )}
            {!activation && state && !state.canActivate && !state.reason && (
                <p>
                    {t('Activation is not available for this version.')}{' '}
                    <HelpTip label={t('About activation')}>
                        {t(
                            'Activation requires a current approved review. The author and requester cannot activate it.',
                        )}
                    </HelpTip>
                </p>
            )}
            {state?.canActivate && !activation && (
                <form
                    className="inv-tax-form"
                    onSubmit={(e) => {
                        e.preventDefault();
                        if (year) setConfirm('activate');
                    }}
                >
                    <div className="inv-tax-fields">
                        <label>
                            {t('Effective from')}
                            <input
                                type="date"
                                required
                                min={first}
                                max={policy.effectiveTo ?? undefined}
                                value={start}
                                disabled={busy || !!confirm}
                                onChange={(e) => {
                                    setStart(e.target.value);
                                    setEnd('');
                                }}
                            />
                        </label>
                        <label>
                            {t('Effective to')}
                            <input
                                type="date"
                                required
                                min={start}
                                max={maxEnd}
                                value={end}
                                disabled={busy || !!confirm || !year}
                                onChange={(e) => setEnd(e.target.value)}
                            />
                        </label>
                    </div>
                    <Button
                        size="sm"
                        type="submit"
                        variant="primary"
                        disabled={busy || !!confirm || !year}
                    >
                        {t('Activate for estimates')}
                    </Button>
                </form>
            )}
            {confirm && (
                <div>
                    <p role="status">
                        {confirm === 'activate'
                            ? t('Activate this version for the selected dates?')
                            : t(
                                  'Revoke future use? Saved estimates will be kept.',
                              )}
                    </p>
                    <Button
                        size="sm"
                        variant="ghost"
                        onClick={() => setConfirm(undefined)}
                        disabled={busy}
                    >
                        {t('Cancel')}
                    </Button>{' '}
                    <Button
                        size="sm"
                        variant="primary"
                        onClick={() => void save()}
                        loading={busy}
                    >
                        {confirm === 'activate'
                            ? t('Confirm activation')
                            : t('Confirm revocation')}
                    </Button>
                </div>
            )}
        </section>
    );
}

export function ReviewedTaxHistory({
    endpoint,
    entity,
    today,
    initial,
    draft,
    labels,
    writing,
}: {
    endpoint: string;
    entity: Entity;
    today: string;
    initial: ReviewedHistory;
    draft: boolean;
    labels: Record<Treatment, string>;
    writing: (value: boolean) => void;
}) {
    const { t } = useT();
    const f = useFormat();
    const [data, setData] = useState(initial);
    const [treatment, setTreatment] = useState<Treatment>('taxable');
    const [date, setDate] = useState(today);
    const [year, setYear] = useState('');
    const [selectedYear, selectYear] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [notice, setNotice] = useState(false);
    const [dateWindow, setDateWindow] = useState<{
        date: string;
        year: FiscalWindow | null;
    }>();
    const calendarDate = date || today;
    const current =
        dateWindow?.date === calendarDate ? dateWindow.year : undefined;
    useEffect(() => {
        if (!draft || data.reason) return;
        const cancel = new AbortController();
        void taxRequest<{ fiscalYear: FiscalWindow | null }>(
            entityUrl(endpoint, entity.id, { calendar_date: calendarDate }),
            { signal: cancel.signal },
        )
            .then((response) => {
                if (!cancel.signal.aborted)
                    setDateWindow({
                        date: calendarDate,
                        year: response.fiscalYear,
                    });
            })
            .catch((e: Error) => {
                if (!cancel.signal.aborted) setError(e.message);
            });
        return () => cancel.abort();
    }, [endpoint, entity.id, calendarDate, draft, data.reason]);
    async function history(filter: string, before?: number) {
        setBusy(true);
        setError('');
        setNotice(false);
        try {
            const signal = new AbortController().signal;
            const next = await taxRequest<ReviewedHistory>(
                entityUrl(endpoint, entity.id, {
                    ...(filter ? { fiscal_year_starts_on: filter } : {}),
                    ...(before ? { before: String(before) } : {}),
                }),
                { signal },
            );
            setData((prev) =>
                before
                    ? {
                          ...next,
                          estimates: [...prev.estimates, ...next.estimates],
                      }
                    : next,
            );
            selectYear(filter);
        } catch (e) {
            setError(
                e instanceof Error
                    ? e.message
                    : 'Tax estimate request could not be completed.',
            );
        } finally {
            setBusy(false);
        }
    }
    async function estimate(e: FormEvent) {
        e.preventDefault();
        if (busy || !current) return;
        setBusy(true);
        writing(true);
        setError('');
        setNotice(false);
        try {
            const result = await taxRequest<{ estimate: Estimate }>(endpoint, {
                payload: {
                    entity: entity.id,
                    treatment,
                    assessment_date: date,
                },
            });
            if (
                !selectedYear ||
                selectedYear === result.estimate.fiscalYearStartsOn
            )
                setData((prev) => ({
                    ...prev,
                    estimates: [
                        result.estimate,
                        ...prev.estimates.filter(
                            (row) => row.id !== result.estimate.id,
                        ),
                    ],
                }));
            setNotice(true);
        } catch (e) {
            setError(
                e instanceof Error
                    ? e.message
                    : 'Tax estimate request could not be completed.',
            );
        } finally {
            setBusy(false);
            writing(false);
        }
    }
    return (
        <>
            {data.reason && <p>{t('Tax estimates are unavailable.')}</p>}
            {error && <p role="alert">{t(error)}</p>}
            {notice && <p role="status">{t('Estimate saved.')}</p>}
            {draft && !data.reason && (
                <form
                    className="inv-tax-form"
                    onSubmit={(e) => void estimate(e)}
                >
                    <div className="inv-tax-fields">
                        <label>
                            {t('Tax treatment')}
                            <select
                                value={treatment}
                                disabled={busy}
                                onChange={(e) =>
                                    setTreatment(e.target.value as Treatment)
                                }
                            >
                                {treatments.map((value) => (
                                    <option key={value} value={value}>
                                        {labels[value]}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label>
                            {t('Assessment date')}
                            <input
                                type="date"
                                required
                                value={date}
                                disabled={busy}
                                onChange={(e) => setDate(e.target.value)}
                            />
                        </label>
                    </div>
                    {current && (
                        <p>
                            {t('Fiscal year')}: {f.date(current.start)} –{' '}
                            {f.date(current.end)}
                        </p>
                    )}
                    {current === null && (
                        <p role="status">
                            {t('No accounting year is recorded for this date.')}
                        </p>
                    )}
                    <Button
                        type="submit"
                        variant="primary"
                        className="inv-tax-compact-action"
                        loading={busy}
                        disabled={!current}
                    >
                        {t('Record estimate')}
                    </Button>
                </form>
            )}
            <section
                className="inv-tax-record"
                aria-label={t('Estimate history')}
            >
                <h3>{t('Estimate history')}</h3>
                <form
                    className="inv-tax-form inv-tax-history-filter"
                    onSubmit={(e) => {
                        e.preventDefault();
                        void history(year);
                    }}
                >
                    <div className="inv-tax-fields">
                        <label>
                            {t('Fiscal year start')}
                            <input
                                type="date"
                                value={year}
                                disabled={busy}
                                onChange={(e) => setYear(e.target.value)}
                            />
                        </label>
                    </div>
                    <Button size="sm" type="submit" disabled={busy}>
                        {t('Apply filter')}
                    </Button>{' '}
                    <Button
                        size="sm"
                        variant="ghost"
                        onClick={() => {
                            setYear('');
                            void history('');
                        }}
                        disabled={busy}
                    >
                        {t('All years')}
                    </Button>
                </form>
                {selectedYear && (
                    <p>
                        {t('Fiscal year start')}: {f.date(selectedYear)}
                    </p>
                )}
                {!data.estimates.length && <p>{t('No saved estimates.')}</p>}
                {data.estimates.map((row) => (
                    <section className="inv-tax-record" key={row.id}>
                        <h4>
                            {f.date(row.assessmentDate)} ·{' '}
                            {labels[row.treatment]} · {f.decimal(row.rate)} %
                        </h4>
                        <dl>
                            <div>
                                <dt>{t('Net')}</dt>
                                <dd>
                                    {f.decimal(row.net)} {row.currency}
                                </dd>
                            </div>
                            <div>
                                <dt>{t('Estimated tax')}</dt>
                                <dd>
                                    {f.decimal(row.estimatedTax)} {row.currency}
                                </dd>
                            </div>
                            <div>
                                <dt>{t('Estimated total')}</dt>
                                <dd>
                                    {f.decimal(row.gross)} {row.currency}
                                </dd>
                            </div>
                        </dl>
                        <p>
                            {t('Fiscal year')}: {f.date(row.fiscalYearStartsOn)}{' '}
                            – {f.date(row.fiscalYearEndsOn)}
                        </p>
                        <p>
                            {t('Source')}:{' '}
                            {row.calculationBasis.source_reference} ·{' '}
                            {t('Version :version', {
                                version: row.calculationBasis.version_id,
                            })}
                        </p>
                    </section>
                ))}
                {data.nextBefore && (
                    <Button
                        size="sm"
                        onClick={() =>
                            void history(
                                selectedYear,
                                data.nextBefore ?? undefined,
                            )
                        }
                        disabled={busy}
                    >
                        {t('Load more')}
                    </Button>
                )}
            </section>
        </>
    );
}
