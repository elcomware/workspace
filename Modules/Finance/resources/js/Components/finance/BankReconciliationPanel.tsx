import { useState } from 'react';
import { Button } from '@/components/v11/Button';
import { HelpTip } from '@/components/v11/HelpTip';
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
        [history, setHistory] = useState<RecordRow[]>();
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
    const loadHistory = async () => {
        setBusy(true);
        try {
            const q = new URLSearchParams({
                entity: String(report.entityId),
                bank_id: String(report.bank.id),
            });
            const res = await fetch(
                base + '/bank-reconciliations?' + q.toString(),
                { headers: { Accept: 'application/json' }, cache: 'no-store' },
            );
            if (!res.ok) throw new Error();
            setHistory(await res.json());
        } catch {
            setNotice(t('Reconciliation history could not load.'));
        } finally {
            setBusy(false);
        }
    };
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
                    <h4>{t('Latest 20 recorded reconciliations')}</h4>
                    {history.length ? (
                        history.map((row) => (
                            <dl key={row.id} className="bank-compare-facts">
                                <div>
                                    <dt>
                                        {t(':from to :to', {
                                            from: f.date(row.from),
                                            to: f.date(row.through),
                                        })}
                                    </dt>
                                    <dd>
                                        {f.decimal(row.closing)} {row.currency}
                                    </dd>
                                </div>
                                <div>
                                    <dt>{row.sourceReference}</dt>
                                    <dd>
                                        {f.date(row.recordedAt.slice(0, 10))}
                                    </dd>
                                </div>
                            </dl>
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
