import { Link, router } from '@inertiajs/react';
import { ArrowRight, Link2, Unlink2 } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import { Button } from '@/components/design-system/Button';
import { Panel } from '@/components/design-system/Panel';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { financeUrl } from './books';
import '@Modules/Finance/resources/css/bank-transaction-match.css';

export type BankMatchRow = {
    id: number;
    date: string;
    reference: string;
    bank: string;
    bankId: number;
    currency: string;
    amount: string;
    entryId: number | null;
    matchId: number | null;
    matchStatus: 'unmatched' | 'matched' | 'legacy' | 'review';
};

type CandidatePage = {
    rows: {
        id: number;
        entryId: number;
        reference: string;
        description: string;
    }[];
    next: number | null;
};

const headers = { Accept: 'application/json' };

function actionHeaders() {
    const token = document.cookie
        .split('; ')
        .find((cookie) => cookie.startsWith('XSRF-TOKEN='));
    return {
        ...headers,
        'Content-Type': 'application/json',
        'X-XSRF-TOKEN': decodeURIComponent(token?.slice(11) ?? ''),
    };
}

export function BankTransactionMatch({
    base,
    entity,
    row,
    close,
}: {
    base: string;
    entity: number;
    row: BankMatchRow;
    close: () => void;
}) {
    const { t } = useT();
    const f = useFormat();
    const titleId = useId();
    const title = useRef<HTMLSpanElement>(null);
    const [after, setAfter] = useState(0);
    const [page, setPage] = useState<CandidatePage>();
    const [selection, setSelection] = useState<number>();
    const [busy, setBusy] = useState(false);
    const [problem, setProblem] = useState<'changed' | 'load' | 'save'>();
    const [attempt, setAttempt] = useState(0);
    const unmatching = row.matchId !== null;

    useEffect(() => title.current?.focus(), []);

    useEffect(() => {
        if (unmatching) return;
        const abort = new AbortController();
        const query = new URLSearchParams({
            entity: String(entity),
            bank_id: String(row.bankId),
            bank_transaction_id: String(row.id),
        });
        if (after > 0) query.set('after', String(after));
        void fetch(base + '/bank-matches/candidates?' + query, {
            headers,
            cache: 'no-store',
            signal: abort.signal,
        })
            .then(async (response) => {
                if (abort.signal.aborted) return;
                if (!response.ok) {
                    setProblem(response.status === 409 ? 'changed' : 'load');
                    return;
                }
                const result: CandidatePage = await response.json();
                if (!abort.signal.aborted) setPage(result);
            })
            .catch(() => {
                if (!abort.signal.aborted) setProblem('load');
            });
        return () => abort.abort();
    }, [after, attempt, base, entity, row.bankId, row.id, unmatching]);

    const anotherPage = (next: number) => {
        setPage(undefined);
        setSelection(undefined);
        setProblem(undefined);
        if (after === next) setAttempt((value) => value + 1);
        else setAfter(next);
        requestAnimationFrame(() => title.current?.focus());
    };

    const refresh = () => {
        router.reload({ only: ['data'], onSuccess: close });
    };

    const save = async () => {
        if (busy || (!unmatching && selection === undefined)) return;
        setBusy(true);
        setProblem(undefined);
        try {
            const response = await fetch(base + '/bank-matches', {
                method: unmatching ? 'DELETE' : 'POST',
                headers: actionHeaders(),
                body: JSON.stringify({
                    entity,
                    bank_id: row.bankId,
                    bank_transaction_id: row.id,
                    ...(unmatching
                        ? { match_id: row.matchId }
                        : { journal_line_id: selection }),
                }),
                cache: 'no-store',
            });
            if (!response.ok) {
                setProblem(
                    [404, 409, 422].includes(response.status)
                        ? 'changed'
                        : 'save',
                );
                return;
            }
            refresh();
        } catch {
            setProblem('save');
        } finally {
            setBusy(false);
        }
    };

    return (
        <Panel
            className="bank-match"
            aria-labelledby={titleId}
            title={
                <span id={titleId} ref={title} tabIndex={-1}>
                    {t(unmatching ? 'Remove bank match' : 'Match to journal')}
                </span>
            }
            description={row.bank + ' · ' + row.reference}
            actions={
                <Button variant="ghost" disabled={busy} onClick={close}>
                    {t('Cancel')}
                </Button>
            }
        >
            <div className="bank-match-summary">
                <span>{f.date(row.date)}</span>
                <strong>{f.decimal(row.amount) + ' ' + row.currency}</strong>
            </div>
            {unmatching ? (
                <p>
                    {t(
                        'This removes the link only. The bank transaction and journal entry stay unchanged.',
                    )}
                </p>
            ) : (
                <p>
                    {t(
                        'Choose a posted line with the same date and signed amount. Nothing will be posted.',
                    )}
                </p>
            )}
            {problem && (
                <p role="alert" className="bank-match-error">
                    {t(
                        problem === 'changed'
                            ? 'This match is out of date. Refresh the bank transactions and review it again.'
                            : problem === 'load'
                              ? 'Journal lines could not be loaded.'
                              : 'The bank match could not be saved. Try again.',
                    )}
                </p>
            )}
            {!unmatching && !problem && !page && (
                <p role="status">{t('Loading journal lines…')}</p>
            )}
            {!unmatching && page && page.rows.length === 0 && (
                <p>{t('No eligible journal lines were found.')}</p>
            )}
            {!unmatching && page && page.rows.length > 0 && (
                <fieldset className="bank-match-options" disabled={busy}>
                    <legend>{t('Journal lines')}</legend>
                    {page.rows.map((line) => (
                        <div key={line.id} className="bank-match-option">
                            <label>
                                <input
                                    type="radio"
                                    name={titleId}
                                    checked={line.id === selection}
                                    onChange={() => setSelection(line.id)}
                                />
                                <span>
                                    <strong>
                                        {line.reference}
                                        {' · '}
                                        {t('Line :number', { number: line.id })}
                                    </strong>
                                    <small>{line.description}</small>
                                </span>
                            </label>
                            <Link
                                className="fw-chip"
                                href={financeUrl(base, entity, 'journals', {
                                    open: line.entryId,
                                })}
                                target="_blank"
                                rel="noopener"
                            >
                                {t('View entry')}
                                <ArrowRight size={13} aria-hidden="true" />
                            </Link>
                        </div>
                    ))}
                </fieldset>
            )}
            <div className="bank-match-footer">
                {problem === 'changed' ? (
                    <Button variant="primary" onClick={refresh}>
                        {t('Refresh bank transactions')}
                    </Button>
                ) : problem === 'load' ? (
                    <Button onClick={() => anotherPage(after)}>
                        {t('Try again')}
                    </Button>
                ) : (
                    <Button
                        variant="primary"
                        loading={busy}
                        disabled={!unmatching && selection === undefined}
                        onClick={() => void save()}
                    >
                        {unmatching ? (
                            <Unlink2 size={16} aria-hidden="true" />
                        ) : (
                            <Link2 size={16} aria-hidden="true" />
                        )}
                        {t(
                            unmatching
                                ? 'Remove bank match'
                                : 'Save bank match',
                        )}
                    </Button>
                )}
                {!problem && after > 0 && (
                    <Button disabled={busy} onClick={() => anotherPage(0)}>
                        {t('First page')}
                    </Button>
                )}
                {!problem && page?.next && (
                    <Button
                        disabled={busy}
                        onClick={() => {
                            if (page.next !== null) anotherPage(page.next);
                        }}
                    >
                        {t('More journal lines')}
                    </Button>
                )}
            </div>
        </Panel>
    );
}
