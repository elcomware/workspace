import { ArrowRight, Scale } from 'lucide-react';
import { Link } from '@inertiajs/react';
import { useEffect, useId, useRef, useState, type FormEvent } from 'react';
import { Button } from '@/components/design-system/Button';
import { Combobox } from '@/components/design-system/Controls';
import { DateField } from '@/components/design-system/DateField';
import { HelpTip } from '@/components/design-system/HelpTip';
import { Panel } from '@/components/design-system/Panel';
import { field } from '@/lib/form';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { financeUrl } from './books';
import '@Modules/Finance/resources/css/bank-statement-comparison.css';
import { BankReconciliationPanel } from './BankReconciliationPanel';

const MATCHES = {
    matched: 'Matched',
    unmatched: 'Unreconciled',
    legacy: 'Legacy journal link',
    reversed: 'Reversed journal match',
    review: 'Match needs review',
} as const;
const BOOK_ISSUES = {
    bank_currency_mismatch:
        'The bank account uses a different currency from the entity.',
    invalid_ledger_mapping:
        'The bank account has no suitable linked ledger account.',
    shared_ledger_mapping:
        'More than one bank account uses the linked ledger account.',
    mixed_ledger_currency:
        'The linked ledger contains posted amounts in another currency.',
} as const;
export type ComparisonAvailability = 'available' | 'requires_postgresql';

export type ComparisonBank = { id: number; name: string; currency: string };

export type Preview = {
    entityId: number;
    bank: { id: number; name: string; currency: string };
    from: string;
    through: string;
    statement: {
        opening: string;
        closing: string;
        inflow: string;
        outflow: string;
        movement: string;
        computedClosing: string;
        difference: string;
        rows: number;
    };
    matches: Record<keyof typeof MATCHES, { rows: number; movement: string }>;
    ledger:
        | {
              state: 'available';
              accountId: number;
              opening: string;
              closing: string;
              movement: string;
              openingGap: string;
              closingGap: string;
              movementGap: string;
              unmatchedLines: number;
          }
        | { state: 'unavailable'; reason: keyof typeof BOOK_ISSUES };
};

function csrf(): string {
    const cookie = document.cookie
        .split('; ')
        .find((part) => part.startsWith('XSRF-TOKEN='));
    return decodeURIComponent(cookie?.slice(11) ?? '');
}

function Facts({ rows }: { rows: [string, string][] }) {
    return (
        <dl className="bank-compare-facts">
            {rows.map(([label, value]) => (
                <div key={label}>
                    <dt>{label}</dt>
                    <dd>{value}</dd>
                </div>
            ))}
        </dl>
    );
}

export function BankStatementComparison({
    base,
    entity,
    banks,
    close,
}: {
    base: string;
    entity: number;
    banks: ComparisonBank[];
    close: () => void;
}) {
    const f = useFormat();
    const { t, locale } = useT();
    const startId = useId();
    const title = useRef<HTMLSpanElement>(null);
    const resultHeading = useRef<HTMLHeadingElement>(null);
    const active = useRef<AbortController | null>(null);
    const [bankId, setBankId] = useState('');
    const [pending, setPending] = useState(false);
    const [report, setReport] = useState<Preview>();
    const [issue, setIssue] = useState<
        'input' | 'access' | 'load' | 'precision'
    >();
    const selected = banks.find((bank) => String(bank.id) === bankId);
    const reset = () => {
        setReport(undefined);
        setIssue(undefined);
    };
    useEffect(() => {
        title.current?.focus();
        return () => active.current?.abort();
    }, []);
    useEffect(() => {
        if (report) resultHeading.current?.focus();
    }, [report]);

    const submit = async (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (active.current) return;
        reset();
        const body = new FormData(event.currentTarget);
        const readAmount = (key: string) => {
            const text = field(body, key);
            return locale === 'fr' ? text.replace(',', '.') : text;
        };
        const opening = readAmount('opening');
        const closing = readAmount('closing');
        const from = field(body, 'from');
        const through = field(body, 'through');
        const amount = /^[+-]?\d{1,16}(?:\.\d{1,4})?$/;
        if (
            !selected ||
            !from ||
            !through ||
            from > through ||
            !amount.test(opening) ||
            !amount.test(closing)
        ) {
            setIssue('input');
            return;
        }
        const request = new AbortController();
        active.current = request;
        setPending(true);
        try {
            const reply = await fetch(base + '/bank-statements/comparison', {
                method: 'POST',
                cache: 'no-store',
                signal: request.signal,
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': csrf(),
                },
                body: JSON.stringify({
                    entity,
                    bank_id: selected.id,
                    from,
                    through,
                    opening,
                    closing,
                }),
            });
            if (request.signal.aborted) return;
            if (reply.status === 409) {
                const unavailable: { reason?: string } = await reply.json();
                if (!request.signal.aborted)
                    setIssue(
                        unavailable.reason === 'requires_postgresql'
                            ? 'precision'
                            : 'load',
                    );
                return;
            }
            if (!reply.ok) {
                setIssue(
                    reply.status === 422
                        ? 'input'
                        : [401, 403, 404].includes(reply.status)
                          ? 'access'
                          : 'load',
                );
                return;
            }
            const preview: Preview = await reply.json();
            if (request.signal.aborted) return;
            if (
                preview.entityId !== entity ||
                preview.bank?.id !== selected.id ||
                preview.from !== from ||
                preview.through !== through ||
                !preview.statement ||
                !preview.matches ||
                !preview.ledger
            ) {
                setIssue('load');
                return;
            }
            setReport(preview);
        } catch {
            if (!request.signal.aborted) setIssue('load');
        } finally {
            if (active.current === request) active.current = null;
            if (!request.signal.aborted) setPending(false);
        }
    };

    const book = report?.ledger;
    const s = report?.statement;
    const amountText = (value: string) => f.decimal(value);
    return (
        <Panel
            className="bank-compare"
            title={
                <span
                    className="bank-compare-match-heading"
                    tabIndex={-1}
                    ref={title}
                >
                    {t('Statement comparison')}
                    <HelpTip label={t('About statement comparison')}>
                        {t('Preview only. No entries or matches change.')}
                    </HelpTip>
                </span>
            }
            actions={
                <Button variant="ghost" disabled={pending} onClick={close}>
                    {t('Close')}
                </Button>
            }
        >
            <form
                className="bank-compare-form"
                onSubmit={(event) => void submit(event)}
                onChange={reset}
            >
                <div className="bank-compare-fields">
                    <Combobox
                        label={t('Bank account')}
                        value={bankId}
                        placeholder={t('Choose a bank account')}
                        options={banks.map((bank) => ({
                            value: String(bank.id),
                            label: bank.name + ' · ' + bank.currency,
                        }))}
                        onChange={(value) => {
                            setBankId(value);
                            reset();
                        }}
                        required
                        disabled={pending}
                    />
                    <div className="bank-compare-field">
                        <span>{t('Period start')}</span>
                        <DateField
                            name="from"
                            label={t('Period start')}
                            required
                            disabled={pending}
                        />
                    </div>
                    <div className="bank-compare-field">
                        <span>{t('Period end')}</span>
                        <DateField
                            name="through"
                            label={t('Period end')}
                            required
                            disabled={pending}
                        />
                    </div>
                    <label className="bank-compare-field">
                        <span>{t('Statement opening balance')}</span>
                        <input
                            name="opening"
                            inputMode="decimal"
                            maxLength={22}
                            aria-describedby={startId}
                            required
                            disabled={pending}
                        />
                    </label>
                    <label className="bank-compare-field">
                        <span>{t('Statement closing balance')}</span>
                        <input
                            name="closing"
                            inputMode="decimal"
                            maxLength={22}
                            aria-describedby={startId}
                            required
                            disabled={pending}
                        />
                    </label>
                </div>
                <div className="bank-compare-controls">
                    <Button
                        variant="primary"
                        type="submit"
                        loading={pending}
                        disabled={!selected}
                    >
                        <Scale size={15} aria-hidden="true" />
                        {t('Compare balances')}
                    </Button>
                    <span id={startId} className="bank-compare-hint">
                        {t(
                            'Statement balances: up to 4 decimals, no thousands separators.',
                        )}
                    </span>
                </div>
            </form>
            {issue && (
                <p role="alert" className="fw-notice" data-tone="bad">
                    {t(
                        issue === 'input'
                            ? 'Check the statement dates and both signed balances.'
                            : issue === 'access'
                              ? 'You cannot compare this bank account.'
                              : issue === 'precision'
                                ? 'Exact statement comparison requires PostgreSQL.'
                                : 'The statement comparison could not load. Try again.',
                    )}
                </p>
            )}
            {report && s && book && (
                <section className="bank-compare-result">
                    <h3 tabIndex={-1} ref={resultHeading}>
                        {report.bank.name} · {report.bank.currency}
                    </h3>
                    <p className="bank-compare-hint">
                        {t(':from to :to', {
                            from: f.date(report.from),
                            to: f.date(report.through),
                        })}
                    </p>
                    <div className="bank-compare-grid">
                        <section>
                            <h4>{t('Statement check')}</h4>
                            <Facts
                                rows={[
                                    [
                                        t('Statement opening balance'),
                                        amountText(s.opening),
                                    ],
                                    [t('Gross inflow'), amountText(s.inflow)],
                                    [t('Gross outflow'), amountText(s.outflow)],
                                    [
                                        t('Imported net movement'),
                                        amountText(s.movement),
                                    ],
                                    [t('Imported rows'), f.number(s.rows)],
                                    [
                                        t('Calculated closing balance'),
                                        amountText(s.computedClosing),
                                    ],
                                    [
                                        t('Statement closing balance'),
                                        amountText(s.closing),
                                    ],
                                    [
                                        t('Unexplained statement difference'),
                                        amountText(s.difference),
                                    ],
                                ]}
                            />
                        </section>
                        <section>
                            <h4>{t('Posted ledger comparison')}</h4>
                            {book.state === 'unavailable' ? (
                                <p>{t(BOOK_ISSUES[book.reason])}</p>
                            ) : (
                                <>
                                    <Facts
                                        rows={[
                                            [
                                                t('Ledger opening balance'),
                                                amountText(book.opening),
                                            ],
                                            [
                                                t('Ledger closing balance'),
                                                amountText(book.closing),
                                            ],
                                            [
                                                t('Ledger net movement'),
                                                amountText(book.movement),
                                            ],
                                            [
                                                t(
                                                    'Opening difference (statement minus ledger)',
                                                ),
                                                amountText(book.openingGap),
                                            ],
                                            [
                                                t(
                                                    'Closing difference (statement minus ledger)',
                                                ),
                                                amountText(book.closingGap),
                                            ],
                                            [
                                                t(
                                                    'Movement difference (imported minus posted)',
                                                ),
                                                amountText(book.movementGap),
                                            ],
                                            [
                                                t(
                                                    'Posted lines without a verified match',
                                                ),
                                                f.number(book.unmatchedLines),
                                            ],
                                        ]}
                                    />
                                    <Link
                                        className="fw-chip bank-compare-link"
                                        href={financeUrl(
                                            base,
                                            entity,
                                            'ledger',
                                            {
                                                account: book.accountId,
                                                from: report.from,
                                                to: report.through,
                                            },
                                        )}
                                    >
                                        {t('Open ledger')}{' '}
                                        <ArrowRight
                                            size={13}
                                            aria-hidden="true"
                                        />
                                    </Link>
                                </>
                            )}
                        </section>
                    </div>
                    <section>
                        <h4 className="bank-compare-match-heading">
                            {t('Current match status')}
                            <HelpTip label={t('Current match status')}>
                                {t(
                                    'Match status is checked now, including reversals posted after this statement period.',
                                )}
                            </HelpTip>
                        </h4>
                        <Facts
                            rows={(
                                Object.keys(MATCHES) as (keyof typeof MATCHES)[]
                            ).map((key) => [
                                t(MATCHES[key]),
                                f.number(report.matches[key].rows) +
                                    ' · ' +
                                    amountText(report.matches[key].movement),
                            ])}
                        />
                    </section>
                    <BankReconciliationPanel
                        key={JSON.stringify([
                            report.entityId,
                            report.bank.id,
                            report.from,
                            report.through,
                            s.opening,
                            s.closing,
                        ])}
                        base={base}
                        report={report}
                        onPreview={(fresh) =>
                            setReport((current) =>
                                current === report ? fresh : current,
                            )
                        }
                    />
                </section>
            )}
        </Panel>
    );
}

export function BankComparisonOnly({
    base,
    entity,
    banks,
    availability,
}: {
    base: string;
    entity: number;
    banks: ComparisonBank[];
    availability: ComparisonAvailability;
}) {
    const { t } = useT();
    const [open, setOpen] = useState(false);
    const action = useRef<HTMLButtonElement>(null);
    if (availability !== 'available') {
        return (
            <Panel
                title={t('Statement comparison')}
                description={t(
                    'Exact statement comparison requires PostgreSQL.',
                )}
            />
        );
    }
    if (!banks.length) return null;
    return open ? (
        <BankStatementComparison
            base={base}
            entity={entity}
            banks={banks}
            close={() => {
                setOpen(false);
                requestAnimationFrame(() => action.current?.focus());
            }}
        />
    ) : (
        <Panel
            title={t('Statement comparison')}
            actions={
                <Button ref={action} onClick={() => setOpen(true)}>
                    <Scale size={16} aria-hidden="true" />
                    {t('Compare statement')}
                </Button>
            }
        />
    );
}
