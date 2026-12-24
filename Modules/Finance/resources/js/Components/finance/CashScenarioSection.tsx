import { Link } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import { Button } from '@/components/design-system/Button';
import { Combobox } from '@/components/design-system/Controls';
import { DateField } from '@/components/design-system/DateField';
import { HelpTip } from '@/components/design-system/HelpTip';
import { Panel } from '@/components/design-system/Panel';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import '@Modules/Finance/resources/css/income-statement.css';

type Direction = 'inflow' | 'outflow';
type Draft = {
    id: number;
    date: string;
    direction: Direction;
    amount: string;
    label: string;
};
type Day = { date: string; inflow: string; outflow: string; closing: string };
type Projection = {
    days: Day[];
    inflow: string;
    outflow: string;
    net: string;
    closing: string;
    lowestDayEnd: string;
    firstNegativeDay: string | null;
};
type Success = {
    historical: { closing: string; accounts: number };
    projection: Projection;
};
const scopeReasons = {
    requires_postgresql: 'Exact cash balances are unavailable on this server.',
    invalid_bank_mapping:
        'A bank account points to an invalid cash ledger account.',
    ambiguous_bank_mapping:
        'Multiple bank accounts point to the same cash ledger account.',
    bank_currency_mismatch: 'A linked bank account uses a different currency.',
    mixed_ledger_currency:
        'Cash postings use different currencies, including earlier entries.',
    no_identified_accounts: 'No cash accounts are identified for this entity.',
    malformed_posted_entry:
        'A posted cash journal has an invalid account or unbalanced entry.',
    does_not_reconcile: 'Opening, movements and closing do not agree.',
    currency_changed:
        'The entity currency has changed. Check the scenario amounts.',
} as const;
function plusDays(value: string, n: number): string {
    const date = new Date(value + 'T12:00:00Z');
    date.setUTCDate(date.getUTCDate() + n);
    return date.toISOString().slice(0, 10);
}
function iso(value: string): boolean {
    if (!/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/.test(value)) return false;
    const date = new Date(value + 'T12:00:00Z');
    return (
        Number.isFinite(date.getTime()) &&
        date.toISOString().slice(0, 10) === value
    );
}
function exactAmount(value: string): string | null {
    const normalized = value.trim().replace(',', '.');
    return /^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$/.test(normalized) &&
        !/^0(?:\.0+)?$/.test(normalized)
        ? normalized
        : null;
}
const record = (v: unknown): v is Record<string, unknown> =>
    typeof v === 'object' && v !== null && !Array.isArray(v);
const decimal = (v: unknown): v is string =>
    typeof v === 'string' && /^-?[0-9]+\.[0-9]{4}$/.test(v);
function csrf() {
    const cookie = document.cookie
        .split('; ')
        .find((part) => part.startsWith('XSRF-TOKEN='));
    return decodeURIComponent(cookie?.slice(11) ?? '');
}
function parsedResult(
    body: unknown,
    entity: number,
    currency: string,
    today: string,
    through: string,
): Success | string {
    if (
        !record(body) ||
        body.entityId !== entity ||
        body.currency !== currency ||
        body.asAt !== today ||
        body.through !== through ||
        !record(body.recordedCommitments) ||
        body.recordedCommitments.state !== 'not_included'
    )
        return 'Cash scenario could not be calculated.';
    if (
        body.state === 'unavailable' &&
        typeof body.reason === 'string' &&
        Object.prototype.hasOwnProperty.call(scopeReasons, body.reason)
    )
        return scopeReasons[body.reason as keyof typeof scopeReasons];
    if (
        body.state !== 'available' ||
        !record(body.historical) ||
        body.historical.basis !== 'posted_cash_books' ||
        !decimal(body.historical.closing) ||
        typeof body.historical.accounts !== 'number' ||
        !Number.isSafeInteger(body.historical.accounts) ||
        body.historical.accounts < 1 ||
        !record(body.projection)
    )
        return 'Cash scenario could not be calculated.';
    const p = body.projection;
    if (
        !decimal(p.inflow) ||
        !decimal(p.outflow) ||
        !decimal(p.net) ||
        !decimal(p.closing) ||
        !decimal(p.lowestDayEnd) ||
        (p.firstNegativeDay !== null &&
            (typeof p.firstNegativeDay !== 'string' ||
                !iso(p.firstNegativeDay) ||
                p.firstNegativeDay <= today ||
                p.firstNegativeDay > through)) ||
        !Array.isArray(p.days) ||
        p.days.length < 1 ||
        p.days.length > 90
    )
        return 'Cash scenario could not be calculated.';
    const days: Day[] = [];
    for (const [i, day] of p.days.entries()) {
        if (
            !record(day) ||
            day.date !== plusDays(today, i + 1) ||
            typeof day.date !== 'string' ||
            !decimal(day.inflow) ||
            !decimal(day.outflow) ||
            !decimal(day.closing)
        )
            return 'Cash scenario could not be calculated.';
        days.push({
            date: day.date,
            inflow: day.inflow,
            outflow: day.outflow,
            closing: day.closing,
        });
    }
    if (days.at(-1)?.date !== through || days.at(-1)?.closing !== p.closing)
        return 'Cash scenario could not be calculated.';
    return {
        historical: {
            closing: body.historical.closing,
            accounts: body.historical.accounts,
        },
        projection: {
            days,
            inflow: p.inflow,
            outflow: p.outflow,
            net: p.net,
            closing: p.closing,
            lowestDayEnd: p.lowestDayEnd,
            firstNegativeDay: p.firstNegativeDay,
        },
    };
}

export function CashScenarioSection({
    base,
    entity,
    today,
}: {
    base: string;
    entity: { id: number; name: string; currency: string };
    today: string;
}) {
    const { t } = useT();
    const f = useFormat();
    const tomorrow = plusDays(today, 1);
    const maxDate = plusDays(today, 90);
    const [through, setThrough] = useState(() => plusDays(today, 30));
    const [drafts, setDrafts] = useState<Draft[]>([]);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [result, setResult] = useState<Success>();
    const nextId = useRef(1);
    const active = useRef<AbortController | null>(null);
    useEffect(() => () => active.current?.abort(), []);
    const invalidate = () => {
        active.current?.abort();
        active.current = null;
        setBusy(false);
        setResult(undefined);
        setError('');
    };
    const edit = (id: number, patch: Partial<Omit<Draft, 'id'>>) => {
        invalidate();
        setDrafts((rows) =>
            rows.map((r) => (r.id === id ? { ...r, ...patch } : r)),
        );
    };
    const add = () => {
        invalidate();
        const id = nextId.current++;
        setDrafts((rows) => [
            ...rows,
            { id, date: tomorrow, direction: 'outflow', amount: '', label: '' },
        ]);
    };
    const calculate = async (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (busy) return;
        invalidate();
        if (!iso(through) || through < tomorrow || through > maxDate) {
            setError(
                'Choose a scenario end date from tomorrow through 90 days.',
            );
            return;
        }
        const assumptions: {
            date: string;
            direction: Direction;
            amount: string;
            label: string;
        }[] = [];
        for (const row of drafts) {
            const amount = exactAmount(row.amount);
            if (
                !amount ||
                !iso(row.date) ||
                row.date < tomorrow ||
                row.date > through
            ) {
                setError(
                    'Check the scenario dates and enter positive amounts with up to four decimal places.',
                );
                return;
            }
            assumptions.push({
                date: row.date,
                direction: row.direction,
                amount,
                label: row.label,
            });
        }
        const abort = new AbortController();
        active.current = abort;
        setBusy(true);
        try {
            const token = csrf();
            if (!token) {
                setError('Refresh the page and try again.');
                return;
            }
            const reply = await fetch(base + '/reports/cash-scenario', {
                method: 'POST',
                cache: 'no-store',
                credentials: 'same-origin',
                signal: abort.signal,
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': token,
                },
                body: JSON.stringify({
                    entity: entity.id,
                    currency: entity.currency,
                    as_at: today,
                    through,
                    assumptions,
                }),
            });
            if (abort.signal.aborted) return;
            if (!reply.ok) {
                if (reply.status === 422) {
                    const body: unknown = await reply.json();
                    if (!abort.signal.aborted) {
                        const fields =
                            record(body) && record(body.errors)
                                ? body.errors
                                : {};
                        setError(
                            'as_at' in fields
                                ? 'Refresh the scenario to use today’s posted cash.'
                                : 'currency' in fields
                                  ? 'The entity currency has changed. Check the scenario amounts.'
                                  : 'Check the scenario dates and enter positive amounts with up to four decimal places.',
                        );
                    }
                } else
                    setError(
                        reply.status === 429
                            ? 'Too many report requests. Wait a minute and try again.'
                            : [401, 403, 404, 419].includes(reply.status)
                              ? 'Refresh the page and try again.'
                              : 'Cash scenario could not be calculated.',
                    );
                return;
            }
            const parsed = parsedResult(
                await reply.json(),
                entity.id,
                entity.currency,
                today,
                through,
            );
            if (abort.signal.aborted) return;
            if (typeof parsed === 'string') setError(parsed);
            else setResult(parsed);
        } catch {
            if (!abort.signal.aborted)
                setError('Cash scenario could not be calculated.');
        } finally {
            if (active.current === abort) {
                active.current = null;
                setBusy(false);
            }
        }
    };
    const title = t('Cash scenario');
    return (
        <div className="income-statement cash-scenario-report" aria-busy={busy}>
            <Panel
                title={
                    <span className="income-statement-title">
                        {title}
                        <HelpTip label={title} ariaLabel={title}>
                            {t(
                                'This temporary scenario uses posted cash and only the assumptions you enter. It is not a bank balance or a complete forecast.',
                            )}
                        </HelpTip>
                    </span>
                }
                description={entity.currency + ' · ' + f.date(today)}
                actions={
                    <Link
                        href={base + '/receivables-due?entity=' + entity.id}
                        className="fw-overview-link"
                    >
                        {t('Receivables due')}
                    </Link>
                }
            >
                <form onSubmit={calculate}>
                    <div className="income-statement-period">
                        <div className="income-date-field">
                            <span>{t('Scenario through')}</span>
                            <DateField
                                value={through}
                                required
                                label={t('Scenario through')}
                                emptyLabel={t('Select a date')}
                                disabled={busy}
                                onChange={(value) => {
                                    invalidate();
                                    setThrough(value);
                                }}
                            />
                        </div>
                        <Button
                            disabled={busy || drafts.length >= 100}
                            onClick={add}
                        >
                            <Plus size={15} aria-hidden="true" />
                            {t('Add assumption')}
                        </Button>
                        <Button type="submit" variant="primary" loading={busy}>
                            {t('Calculate scenario')}
                        </Button>
                    </div>
                    <p className="fw-notice">
                        {t(
                            'Recorded receivables and payables are not included automatically.',
                        )}
                    </p>
                    {drafts.length === 0 && (
                        <p className="fw-empty">
                            {t(
                                'No assumptions entered. Add expected receipts or payments, or calculate a no-change scenario.',
                            )}
                        </p>
                    )}
                    {drafts.map((row, index) => (
                        <div className="cash-scenario-row" key={row.id}>
                            <div className="income-date-field">
                                <span>{t('Date')}</span>
                                <DateField
                                    value={row.date}
                                    required
                                    label={t('Date')}
                                    onChange={(date) => edit(row.id, { date })}
                                    disabled={busy}
                                />
                            </div>
                            <div className="income-date-field">
                                <span>{t('Direction')}</span>
                                <Combobox
                                    label={t('Direction')}
                                    value={row.direction}
                                    options={[
                                        {
                                            value: 'inflow',
                                            label: t('Expected receipt'),
                                        },
                                        {
                                            value: 'outflow',
                                            label: t('Expected payment'),
                                        },
                                    ]}
                                    onChange={(value) => {
                                        if (
                                            value === 'inflow' ||
                                            value === 'outflow'
                                        )
                                            edit(row.id, { direction: value });
                                    }}
                                    disabled={busy}
                                />
                            </div>
                            <div className="income-date-field">
                                <span className="income-statement-title">
                                    <label
                                        htmlFor={
                                            'cash-scenario-amount-' + row.id
                                        }
                                    >
                                        {t('Amount')} · {entity.currency}
                                    </label>
                                    <HelpTip
                                        label={t('Amount')}
                                        ariaLabel={t('Amount')}
                                    >
                                        {t(
                                            'Use a decimal point or comma, without digit grouping.',
                                        )}
                                    </HelpTip>
                                </span>
                                <input
                                    id={'cash-scenario-amount-' + row.id}
                                    className="fw-input fw-num"
                                    inputMode="decimal"
                                    required
                                    maxLength={22}
                                    value={row.amount}
                                    disabled={busy}
                                    onChange={(e) =>
                                        edit(row.id, { amount: e.target.value })
                                    }
                                />
                            </div>
                            <label className="income-date-field cash-scenario-label">
                                <span>{t('Short note')}</span>
                                <input
                                    className="fw-input"
                                    maxLength={120}
                                    value={row.label}
                                    disabled={busy}
                                    onChange={(e) =>
                                        edit(row.id, { label: e.target.value })
                                    }
                                />
                            </label>
                            <Button
                                variant="icon"
                                disabled={busy}
                                aria-label={t('Remove assumption :number', {
                                    number: index + 1,
                                })}
                                onClick={() => {
                                    invalidate();
                                    setDrafts((rows) =>
                                        rows.filter((r) => r.id !== row.id),
                                    );
                                }}
                            >
                                <Trash2 size={15} aria-hidden="true" />
                            </Button>
                        </div>
                    ))}
                    {error && (
                        <p role="alert" className="fw-notice" data-tone="bad">
                            {t(error)}
                        </p>
                    )}
                    {busy && (
                        <p role="status">{t('Calculating cash scenario…')}</p>
                    )}
                </form>
            </Panel>
            {result && (
                <Panel
                    title={t('Scenario results')}
                    description={t('Assumptions only · End-of-day balances')}
                >
                    <dl className="income-statement-period-facts">
                        <div>
                            <dt>{t('Posted cash at cutoff')}</dt>
                            <dd>
                                <strong>
                                    {f.decimal(result.historical.closing)}
                                </strong>
                            </dd>
                        </div>
                        <div>
                            <dt>{t('Projected closing cash')}</dt>
                            <dd>
                                <strong>
                                    {f.decimal(result.projection.closing)}
                                </strong>
                            </dd>
                        </div>
                        <div>
                            <dt>{t('Lowest projected day-end cash')}</dt>
                            <dd>{f.decimal(result.projection.lowestDayEnd)}</dd>
                        </div>
                        <div>
                            <dt>{t('First negative day-end')}</dt>
                            <dd>
                                {result.projection.firstNegativeDay
                                    ? f.date(result.projection.firstNegativeDay)
                                    : t('None in this scenario')}
                            </dd>
                        </div>
                    </dl>
                    <table
                        className="income-statement-table"
                        aria-label={t('Projected daily cash')}
                        role="table"
                    >
                        <thead role="rowgroup">
                            <tr role="row">
                                <th scope="col">{t('Date')}</th>
                                <th scope="col">{t('Expected receipt')}</th>
                                <th scope="col">{t('Expected payment')}</th>
                                <th scope="col">{t('Day-end cash')}</th>
                            </tr>
                        </thead>
                        <tbody role="rowgroup">
                            {result.projection.days.map((day) => (
                                <tr role="row" key={day.date}>
                                    <th scope="row">{f.date(day.date)}</th>
                                    {(
                                        [
                                            ['inflow', 'Expected receipt'],
                                            ['outflow', 'Expected payment'],
                                            ['closing', 'Day-end cash'],
                                        ] as const
                                    ).map(([key, label]) => (
                                        <td
                                            key={key}
                                            className={
                                                key === 'closing' &&
                                                day.closing.startsWith('-')
                                                    ? 'fin-negative'
                                                    : undefined
                                            }
                                        >
                                            <span
                                                className="income-statement-phone-label"
                                                aria-hidden="true"
                                            >
                                                {t(label)}
                                            </span>
                                            <span>{f.decimal(day[key])}</span>
                                        </td>
                                    ))}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </Panel>
            )}
        </div>
    );
}
