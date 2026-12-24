import { useState } from 'react';
import { Button } from '@/components/design-system/Button';
import { HelpTip } from '@/components/design-system/HelpTip';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { Preview } from './BankStatementComparison';

type RecordRow = {
    id: number;
    from: string;
    through: string;
    currency: string;
    closing: string;
    sourceReference: string;
    recordedAt: string;
    evidenceAt: string;
};
type Evidence = Omit<RecordRow, 'closing'> & {
    statement: Preview['statement'];
    matches: Preview['matches'];
    ledger: Omit<
        Extract<Preview['ledger'], { state: 'available' }>,
        'accountId' | 'state'
    >;
};
type Result = {
    eligible: boolean;
    reason: string | null;
    receipt: string | null;
    report: Preview;
};

function csrf() {
    const cookie = document.cookie
        .split('; ')
        .find((part) => part.startsWith('XSRF-TOKEN='));
    return decodeURIComponent(cookie?.slice(11) ?? '');
}

export function BankReconciliationPanel({
    base,
    report,
    onPreview,
}: {
    base: string;
    report: Preview;
    onPreview: (report: Preview) => void;
}) {
    const { t } = useT(),
        f = useFormat();
    const [source, setSource] = useState(''),
        [complete, setComplete] = useState(false),
        [receipt, setReceipt] = useState<string>(),
        [notice, setNotice] = useState<string>(),
        [busy, setBusy] = useState(false),
        [history, setHistory] = useState<{
            rows: RecordRow[];
            olderBefore: string | null;
        }>(),
        [readingOlder, setReadingOlder] = useState(false),
        [evidence, setEvidence] = useState<Evidence>();
    const body = {
        entity: report.entityId,
        bank_id: report.bank.id,
        from: report.from,
        through: report.through,
        opening: report.statement.opening,
        closing: report.statement.closing,
        source_reference: source,
        complete_statement: complete,
    };
    const reset = () => {
        setReceipt(undefined);
        setNotice(undefined);
    };
    const loadHistory = async (before?: string) => {
        setEvidence(undefined);
        setBusy(true);
        try {
            const q = new URLSearchParams({
                entity: String(report.entityId),
                bank_id: String(report.bank.id),
            });
            if (before) q.set('before', before);
            const res = await fetch(
                base + '/bank-reconciliations/history?' + q.toString(),
                { headers: { Accept: 'application/json' }, cache: 'no-store' },
            );
            if (!res.ok) throw new Error();
            setHistory(await res.json());
            setReadingOlder(Boolean(before));
        } catch {
            setNotice(t('Reconciliation history could not load.'));
        } finally {
            setBusy(false);
        }
    };
    async function loadEvidence(row: RecordRow) {
        if (evidence?.id === row.id) {
            setEvidence(undefined);
            return;
        }
        setBusy(true);
        setNotice(undefined);
        setEvidence(undefined);
        try {
            const q = new URLSearchParams({
                entity: String(report.entityId),
                bank_id: String(report.bank.id),
            });
            const res = await fetch(
                base + '/bank-reconciliations/' + row.id + '/evidence?' + q,
                { headers: { Accept: 'application/json' }, cache: 'no-store' },
            );
            if (!res.ok) throw new Error();
            const result: Evidence = await res.json();
            if (result.id !== row.id) throw new Error();
            setEvidence(result);
        } catch {
            setNotice(t('Recorded evidence could not load.'));
        } finally {
            setBusy(false);
        }
    }
    const send = async (confirm: boolean) => {
        if (busy || !complete || !source.trim()) return;
        setBusy(true);
        setNotice(undefined);
        try {
            const res = await fetch(
                base + '/bank-reconciliations' + (confirm ? '' : '/preview'),
                {
                    method: 'POST',
                    cache: 'no-store',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-XSRF-TOKEN': csrf(),
                    },
                    body: JSON.stringify(
                        confirm ? { ...body, confirmed: true, receipt } : body,
                    ),
                },
            );
            if (!res.ok) {
                setReceipt(undefined);
                setNotice(
                    t(
                        'Reconciliation evidence changed or could not be recorded. Refresh the comparison.',
                    ),
                );
                return;
            }
            if (confirm) {
                setReceipt(undefined);
                setNotice(t('Reconciliation recorded.'));
                return;
            }
            const data: Result = await res.json();
            // Confirmation must show the exact freshly captured report, never an older comparison.
            if (
                data.report?.entityId !== report.entityId ||
                data.report?.bank?.id !== report.bank.id ||
                data.report.from !== report.from ||
                data.report.through !== report.through ||
                data.report.statement.opening !== report.statement.opening ||
                data.report.statement.closing !== report.statement.closing ||
                (data.eligible && data.report.ledger.state !== 'available')
            )
                throw new Error('review mismatch');
            onPreview(data.report);
            setReceipt(
                data.eligible && data.receipt ? data.receipt : undefined,
            );
            setNotice(
                data.eligible
                    ? t('Review the updated balances above before recording.')
                    : t(
                          data.reason === 'overlap'
                              ? 'A reconciliation already covers this period.'
                              : data.reason === 'continuity'
                                ? 'The period does not continue the previous recorded balance.'
                                : data.reason === 'evidence_limit'
                                  ? 'The evidence exceeds the supported reconciliation size.'
                                  : 'The complete statement and posted ledger must match exactly.',
                      ),
            );
        } catch {
            setReceipt(undefined);
            setNotice(
                t(
                    'Reconciliation evidence changed or could not be recorded. Refresh the comparison.',
                ),
            );
        } finally {
            setBusy(false);
        }
    };
    return (
        <section className="bank-compare-reconciliation">
            <h4 className="bank-compare-match-heading">
                {t('Record reconciliation')}{' '}
                <HelpTip label={t('About reconciliation')}>
                    {t(
                        'Records matched evidence at this time. No transactions, matches or journal entries change.',
                    )}
                </HelpTip>
            </h4>
            <div className="bank-compare-fields">
                <label className="bank-compare-field">
                    <span>{t('Complete statement source reference')}</span>
                    <input
                        value={source}
                        maxLength={180}
                        onChange={(e) => {
                            setSource(e.target.value);
                            reset();
                        }}
                        disabled={busy}
                    />
                </label>
                <label className="bank-reconcile-confirm">
                    <input
                        type="checkbox"
                        checked={complete}
                        onChange={(e) => {
                            setComplete(e.target.checked);
                            reset();
                        }}
                        disabled={busy}
                    />
                    <span>
                        {t(
                            'I confirm this is the complete statement for the period.',
                        )}
                    </span>
                </label>
            </div>
            <div className="bank-compare-controls">
                <Button
                    type="button"
                    disabled={busy || !complete || !source.trim()}
                    onClick={() => void send(false)}
                >
                    {t('Check reconciliation')}
                </Button>
                {receipt && (
                    <Button
                        variant="primary"
                        type="button"
                        disabled={busy}
                        onClick={() => void send(true)}
                    >
                        {t('Confirm reconciliation')}
                    </Button>
                )}
                <Button
                    type="button"
                    disabled={busy}
                    onClick={() => void loadHistory()}
                >
                    {t('Recorded reconciliations')}
                </Button>
            </div>
            {notice && (
                <p className="bank-compare-hint" role="status">
                    {notice}
                </p>
            )}
            {history && (
                <div className="bank-reconcile-history">
                    <h4>
                        {t(
                            readingOlder
                                ? 'Older recorded reconciliations'
                                : 'Latest 20 recorded reconciliations',
                        )}
                    </h4>
                    {(readingOlder || history.olderBefore) && (
                        <div className="bank-compare-controls">
                            {history.olderBefore && (
                                <Button
                                    size="sm"
                                    disabled={busy}
                                    onClick={() =>
                                        void loadHistory(
                                            history.olderBefore ?? undefined,
                                        )
                                    }
                                >
                                    {t('Older records')}
                                </Button>
                            )}
                            {readingOlder && (
                                <Button
                                    size="sm"
                                    disabled={busy}
                                    onClick={() => void loadHistory()}
                                >
                                    {t('Latest records')}
                                </Button>
                            )}
                        </div>
                    )}
                    {history.rows.length ? (
                        history.rows.map((row) => (
                            <div key={row.id}>
                                <dl className="bank-compare-facts">
                                    <div>
                                        <dt>
                                            {t(':from to :to', {
                                                from: f.date(row.from),
                                                to: f.date(row.through),
                                            })}
                                        </dt>
                                        <dd>
                                            {f.decimal(row.closing)}{' '}
                                            {row.currency}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt>{row.sourceReference}</dt>
                                        <dd>
                                            {f.date(
                                                row.recordedAt.slice(0, 10),
                                            )}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt>{t('Recorded evidence')}</dt>
                                        <dd>
                                            <Button
                                                size="sm"
                                                disabled={busy}
                                                aria-expanded={
                                                    evidence?.id === row.id
                                                }
                                                aria-label={t(
                                                    evidence?.id === row.id
                                                        ? 'Hide evidence for :reference'
                                                        : 'View evidence for :reference',
                                                    {
                                                        reference:
                                                            row.sourceReference,
                                                    },
                                                )}
                                                onClick={() =>
                                                    void loadEvidence(row)
                                                }
                                            >
                                                {t(
                                                    evidence?.id === row.id
                                                        ? 'Hide evidence'
                                                        : 'View evidence',
                                                )}
                                            </Button>
                                        </dd>
                                    </div>
                                </dl>
                                {evidence?.id === row.id && (
                                    <section className="bank-reconcile-recorded-detail">
                                        <h4>
                                            {t('Captured on :date', {
                                                date: f.dateTime(
                                                    evidence.evidenceAt,
                                                ),
                                            })}
                                        </h4>
                                        <p className="bank-compare-hint">
                                            {t(
                                                'Recorded values, not recalculated.',
                                            )}
                                        </p>
                                        <dl className="bank-compare-facts">
                                            {[
                                                [
                                                    'Statement opening balance',
                                                    evidence.statement.opening,
                                                ],
                                                [
                                                    'Statement closing balance',
                                                    evidence.statement.closing,
                                                ],
                                                [
                                                    'Statement inflows',
                                                    evidence.statement.inflow,
                                                ],
                                                [
                                                    'Statement outflows',
                                                    evidence.statement.outflow,
                                                ],
                                                [
                                                    'Ledger opening balance',
                                                    evidence.ledger.opening,
                                                ],
                                                [
                                                    'Ledger closing balance',
                                                    evidence.ledger.closing,
                                                ],
                                                [
                                                    'Opening gap',
                                                    evidence.ledger.openingGap,
                                                ],
                                                [
                                                    'Closing gap',
                                                    evidence.ledger.closingGap,
                                                ],
                                                [
                                                    'Movement gap',
                                                    evidence.ledger.movementGap,
                                                ],
                                            ].map(([label, value]) => (
                                                <div key={label}>
                                                    <dt>{t(label)}</dt>
                                                    <dd>
                                                        {f.decimal(value)}{' '}
                                                        {evidence.currency}
                                                    </dd>
                                                </div>
                                            ))}
                                            <div>
                                                <dt>{t('Statement rows')}</dt>
                                                <dd>
                                                    {f.number(
                                                        evidence.statement.rows,
                                                    )}
                                                </dd>
                                            </div>
                                            <div>
                                                <dt>{t('Matched')}</dt>
                                                <dd>
                                                    {f.number(
                                                        evidence.matches.matched
                                                            .rows,
                                                    )}
                                                </dd>
                                            </div>
                                            <div>
                                                <dt>
                                                    {t(
                                                        'Unmatched ledger lines',
                                                    )}
                                                </dt>
                                                <dd>
                                                    {f.number(
                                                        evidence.ledger
                                                            .unmatchedLines,
                                                    )}
                                                </dd>
                                            </div>
                                        </dl>
                                    </section>
                                )}
                            </div>
                        ))
                    ) : (
                        <p className="bank-compare-hint">
                            {t('No reconciliations recorded.')}
                        </p>
                    )}
                </div>
            )}
        </section>
    );
}
