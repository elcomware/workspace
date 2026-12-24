import { router, usePage } from '@inertiajs/react';
import { CalendarDays } from 'lucide-react';
import { useEffect, useState, type FormEvent } from 'react';
import { Button } from '@/components/design-system/Button';
import { DateField } from '@/components/design-system/DateField';
import { HelpTip } from '@/components/design-system/HelpTip';
import { Panel } from '@/components/design-system/Panel';
import { Skeleton } from '@/components/ui/skeleton';
import { field } from '@/lib/form';
import { useT } from '@/lib/i18n';
import { financeUrl } from './books';
import '@Modules/Finance/resources/css/income-statement.css';

import { BridgeAmounts } from './PostedCashBridgeAmounts';
import {
    checkedResult,
    dateInput,
    reasons,
    type Result,
} from './posted-cash-bridge';

export function PostedCashBridgeSection({
    base,
    entity,
    today,
}: {
    base: string;
    entity: { id: number; name: string };
    today: string;
}) {
    const { t } = useT();
    const { url } = usePage();
    const active = new URLSearchParams(url.split('?')[1] ?? '');
    const requestedFrom = active.get('from') ?? '';
    const requestedTo = active.get('to') ?? '';
    const query = new URLSearchParams({ entity: String(entity.id) });
    if (requestedFrom) query.set('from', requestedFrom);
    if (requestedTo) query.set('to', requestedTo);
    const endpoint = base + '/reports/cash-bridge?' + query;
    const [attempt, retry] = useState(0);
    const [result, setResult] = useState<Result>();
    const [formError, setFormError] = useState(false);
    const key = endpoint + '#' + attempt;

    useEffect(() => {
        const abort = new AbortController();
        void (async () => {
            try {
                const response = await fetch(endpoint, {
                    headers: { Accept: 'application/json' },
                    cache: 'no-store',
                    signal: abort.signal,
                });
                if (abort.signal.aborted) return;
                if (!response.ok) {
                    const body: {
                        reportIssue?: { code?: string; entityId?: number };
                    } | null =
                        response.status === 422 ? await response.json() : null;
                    if (abort.signal.aborted) return;
                    setResult({
                        key,
                        state:
                            body?.reportIssue?.code ===
                                'accounting_year_not_recorded' &&
                            body.reportIssue.entityId === entity.id
                                ? 'calendar'
                                : [401, 403, 404].includes(response.status)
                                  ? 'access'
                                  : response.status === 429
                                    ? 'rate'
                                    : response.status === 422
                                      ? 'range'
                                      : 'unavailable',
                    });
                    return;
                }
                const body: unknown = await response.json();
                if (!abort.signal.aborted)
                    setResult(
                        checkedResult(
                            body,
                            entity.id,
                            requestedFrom,
                            requestedTo,
                            today,
                            key,
                        ),
                    );
            } catch {
                if (!abort.signal.aborted)
                    setResult({ key, state: 'unavailable' });
            }
        })();
        return () => abort.abort();
    }, [endpoint, entity.id, key, requestedFrom, requestedTo, today]);

    const current = result?.key === key ? result : undefined;
    const scope =
        current?.state === 'ready' || current?.state === 'blocked'
            ? current.report
            : undefined;
    const from = scope?.from ?? dateInput(requestedFrom);
    const to = scope?.through ?? (dateInput(requestedTo) || today);
    const stay = (params: { from?: string; to?: string }) =>
        router.replace({
            url: financeUrl(base, entity.id, 'reports', {
                view: 'cash-bridge',
                ...params,
            }),
            preserveScroll: true,
            preserveState: true,
        });
    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const data = new FormData(event.currentTarget);
        const start = dateInput(field(data, 'from'));
        const end = dateInput(field(data, 'to'));
        if (!start || !end || start > end || end > today) {
            setFormError(true);
            return;
        }
        setFormError(false);
        if (start === requestedFrom && end === requestedTo)
            retry((value) => value + 1);
        else stay({ from: start, to: end });
    };
    const title = t('Cash balance bridge');

    return (
        <div
            className="income-statement cash-bridge-report"
            aria-busy={!current}
        >
            <Panel
                className="finance-report-controls"
                title={
                    <span className="income-statement-title">
                        {title}
                        <HelpTip label={title} ariaLabel={title}>
                            {t(
                                'Posted books only. This is not a bank reconciliation, statutory cash-flow statement or forecast.',
                            )}
                        </HelpTip>
                    </span>
                }
                description={t('Current identified cash accounts')}
            >
                {current?.state !== 'access' && (
                    <form
                        className="income-statement-period"
                        onSubmit={submit}
                        key={from + '|' + to}
                        onChange={() => setFormError(false)}
                    >
                        <CalendarDays size={16} aria-hidden="true" />
                        <div className="income-date-field">
                            <span>{t('Period start')}</span>
                            <DateField
                                name="from"
                                label={t('Period start')}
                                defaultValue={from}
                                disabled={!current}
                                required
                                emptyLabel={t('Select a date')}
                            />
                        </div>
                        <div className="income-date-field">
                            <span>{t('Period end')}</span>
                            <DateField
                                name="to"
                                label={t('Period end')}
                                defaultValue={to}
                                disabled={!current}
                                required
                                emptyLabel={t('Select a date')}
                            />
                        </div>
                        <Button type="submit" disabled={!current}>
                            {t('Apply period')}
                        </Button>
                        {(requestedFrom || requestedTo) && (
                            <Button
                                variant="ghost"
                                onClick={() => {
                                    setFormError(false);
                                    stay({});
                                }}
                            >
                                {t('Fiscal year to date')}
                            </Button>
                        )}
                    </form>
                )}
                {(formError || current?.state === 'range') && (
                    <p role="alert" className="fw-notice" data-tone="bad">
                        {t(
                            'Choose valid dates with the start on or before the end, and no future dates.',
                        )}
                    </p>
                )}
                {current?.state === 'calendar' && (
                    <p role="alert" className="fw-notice" data-tone="bad">
                        {t(
                            'No accounting year is recorded for this date. Choose a start date to run the report.',
                        )}
                    </p>
                )}
                {current?.state === 'access' && (
                    <p role="alert">
                        {t(
                            'You cannot view the cash balance bridge for this entity.',
                        )}
                    </p>
                )}
                {current?.state === 'rate' && (
                    <p role="alert">
                        {t(
                            'Too many report requests. Wait a minute and try again.',
                        )}
                    </p>
                )}
                {(current?.state === 'unavailable' ||
                    current?.state === 'rate') && (
                    <div className="income-statement-period">
                        {current.state === 'unavailable' && (
                            <p role="alert">
                                {t('Cash balances could not load.')}
                            </p>
                        )}
                        <Button onClick={() => retry((value) => value + 1)}>
                            {t('Try again')}
                        </Button>
                    </div>
                )}
            </Panel>
            {!current && (
                <Panel>
                    <p role="status" className="fw-empty">
                        {t('Calculating posted cash balances…')}
                    </p>
                    <Skeleton className="h-20 w-full" aria-hidden="true" />
                </Panel>
            )}
            {current?.state === 'blocked' && (
                <Panel title={t('Cash balances unavailable')}>
                    <p role="alert">{t(reasons[current.report.reason])}</p>
                    <Button onClick={() => retry((value) => value + 1)}>
                        {t('Try again')}
                    </Button>
                </Panel>
            )}
            {current?.state === 'ready' && (
                <BridgeAmounts report={current.report} />
            )}
        </div>
    );
}
