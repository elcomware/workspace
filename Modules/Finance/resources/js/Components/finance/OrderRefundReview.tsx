import { ClipboardCheck, ShieldCheck } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/design-system/Button';
import { Combobox } from '@/components/design-system/Controls';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import {
    orderReviewJson as json,
    OrderReviewModal as Modal,
} from './OrderReviewShared';

import {
    ReservationReturns,
    ReturnNetFacts,
    type NetReturn,
    type ReturnRecord,
} from './OrderRefundReturnReview';

type RefundState = 'pending' | 'approved' | 'declined';
type RecordData = {
    id: number;
    status: RefundState;
    amount: string;
    currency: string;
    minorUnits: number;
    requested: string;
    decided: string | null;
    requester: string;
    reviewer: string;
    canReview: boolean;
    returnReviews: ReturnRecord[];
    returnHasMore: boolean;
    canRequestReturn: boolean;
};
export type RefundSummary = {
    returnEnabled: boolean;
    net: NetReturn | null;
    enabled: boolean;
    canRequest: boolean;
    history: RecordData[];
    hasMore: boolean;
};
type Source = {
    key: string;
    verifiedAt: string;
    amount: string;
    currency: string;
    minorUnits: number;
};
type Options = { sources: Source[]; reviewers: { id: number; name: string }[] };
type Quote = {
    quoteHandle: string;
    sourceAmount: string;
    unreservedAmount: string;
    currency: string;
    minorUnits: number;
};
type Review = Omit<Quote, 'quoteHandle' | 'unreservedAmount'> & {
    reviewHandle: string;
    amount: string;
    quotedUnreserved: string;
    canApprove: boolean;
};
const labels: Record<RefundState, string> = {
    pending: 'Refund review pending',
    approved: 'Reservation approved',
    declined: 'Reservation declined',
};
const help =
    'Reservation approval reserves capacity only; it does not return funds.';

function RequestReview({
    url,
    close,
    finished,
}: {
    url: string;
    close: () => void;
    finished: () => void;
}) {
    const { t } = useT();
    const f = useFormat();
    const [options, setOptions] = useState<Options | null>(null);
    const [source, setSource] = useState('');
    const [quote, setQuote] = useState<Quote | null>(null);
    const [amount, setAmount] = useState('');
    const [reviewer, setReviewer] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [requestId] = useState(() => crypto.randomUUID());
    useEffect(() => {
        const controller = new AbortController();
        void json<Options>(url + '/options', controller.signal)
            .then((result) => {
                if (!controller.signal.aborted) setOptions(result);
            })
            .catch(() => {
                if (!controller.signal.aborted)
                    setError(t('Review evidence is unavailable.'));
            });
        return () => controller.abort();
    }, [url, t]);
    async function choose(value: string) {
        if (busy) return;
        setSource(value);
        setQuote(null);
        setAmount('');
        setError('');
        if (!value) return;
        setBusy(true);
        try {
            setQuote(
                await json<Quote>(url + '/quote', undefined, { source: value }),
            );
        } catch (e) {
            setError(
                e instanceof Error && e.message
                    ? e.message
                    : t('Review evidence is unavailable.'),
            );
        } finally {
            setBusy(false);
        }
    }
    async function submit() {
        if (!quote || !reviewer || !amount || busy) return;
        setError('');
        setBusy(true);
        try {
            await json(url, undefined, {
                quote: quote.quoteHandle,
                amount,
                reviewer_id: Number(reviewer),
                request_id: requestId,
            });
            finished();
        } catch (e) {
            setError(
                e instanceof Error && e.message
                    ? e.message
                    : t('Could not complete the action.'),
            );
            setBusy(false);
        }
    }
    return (
        <Modal title={t('Request refund review')} close={close} busy={busy}>
            <form
                className="fr-review-form"
                onSubmit={(e) => {
                    e.preventDefault();
                    void submit();
                }}
            >
                <p className="fr-review-help">{t(help)}</p>
                {!options && !error && <p role="status">{t('Loading…')}</p>}
                {options && (
                    <>
                        <label>{t('Verified manual receipt')}</label>
                        <Combobox
                            label={t('Verified manual receipt')}
                            value={source}
                            onChange={(value) => void choose(value)}
                            required
                            options={options.sources.map((item) => ({
                                value: item.key,
                                label:
                                    f.money(
                                        item.amount,
                                        item.currency,
                                        item.minorUnits,
                                    ) +
                                    ' · ' +
                                    f.dateTime(item.verifiedAt),
                            }))}
                        />
                        {quote && (
                            <>
                                <dl className="fr-review-evidence">
                                    <div>
                                        <dt>
                                            {t('Original verified receipt')}
                                        </dt>
                                        <dd>
                                            {f.money(
                                                quote.sourceAmount,
                                                quote.currency,
                                                quote.minorUnits,
                                            )}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt>{t('Unreserved amount')}</dt>
                                        <dd>
                                            {f.money(
                                                quote.unreservedAmount,
                                                quote.currency,
                                                quote.minorUnits,
                                            )}
                                        </dd>
                                    </div>
                                </dl>
                                <label>
                                    {t('Amount to reserve')} ({quote.currency})
                                    <input
                                        inputMode="decimal"
                                        type="text"
                                        value={amount}
                                        onChange={(e) =>
                                            setAmount(e.target.value)
                                        }
                                        required
                                        pattern={
                                            quote.minorUnits === 0
                                                ? '[0-9]{1,14}'
                                                : '[0-9]{1,14}(\\.[0-9]{1,' +
                                                  quote.minorUnits +
                                                  '})?'
                                        }
                                    />
                                </label>
                            </>
                        )}
                        <label>{t('Independent reviewer')}</label>
                        <Combobox
                            label={t('Independent reviewer')}
                            value={reviewer}
                            onChange={setReviewer}
                            required
                            options={options.reviewers.map((item) => ({
                                value: String(item.id),
                                label: item.name,
                            }))}
                        />
                        {options.reviewers.length === 0 && (
                            <small>
                                {t('No independent reviewer is available.')}
                            </small>
                        )}
                    </>
                )}
                {error && (
                    <p className="fr-review-error" role="alert">
                        {error}
                    </p>
                )}
                <div className="fr-review-actions">
                    <Button disabled={busy} onClick={close}>
                        {t('Cancel')}
                    </Button>
                    <Button
                        type="submit"
                        variant="primary"
                        loading={busy}
                        disabled={
                            !quote ||
                            !reviewer ||
                            !amount ||
                            Number(quote.unreservedAmount) <= 0
                        }
                    >
                        <ClipboardCheck size={16} />
                        {t('Submit refund review')}
                    </Button>
                </div>
            </form>
        </Modal>
    );
}

function ReviewReservation({
    url,
    close,
    finished,
}: {
    url: string;
    close: () => void;
    finished: () => void;
}) {
    const { t } = useT();
    const f = useFormat();
    const [data, setData] = useState<Review | null>(null);
    const [outcome, setOutcome] = useState<'approved' | 'declined' | null>(
        null,
    );
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    useEffect(() => {
        const controller = new AbortController();
        void json<Review>(url + '/review', controller.signal)
            .then((result) => {
                if (!controller.signal.aborted) setData(result);
            })
            .catch(() => {
                if (!controller.signal.aborted)
                    setError(t('Review evidence is unavailable.'));
            });
        return () => controller.abort();
    }, [url, t]);
    async function confirm() {
        if (
            !data ||
            !outcome ||
            busy ||
            (outcome === 'approved' && !data.canApprove)
        )
            return;
        setBusy(true);
        setError('');
        try {
            await json(url + '/decision', undefined, {
                review: data.reviewHandle,
                outcome,
            });
            finished();
        } catch (e) {
            setError(
                e instanceof Error && e.message
                    ? e.message
                    : t('Could not complete the action.'),
            );
            setBusy(false);
        }
    }
    return (
        <Modal title={t('Review refund reservation')} close={close} busy={busy}>
            <div className="fr-review-form">
                {data ? (
                    <>
                        <div className="fr-review-amount">
                            <span>{t('Amount to reserve')}</span>
                            <strong>
                                {f.money(
                                    data.amount,
                                    data.currency,
                                    data.minorUnits,
                                )}
                            </strong>
                        </div>
                        <dl className="fr-review-evidence">
                            <div>
                                <dt>{t('Original verified receipt')}</dt>
                                <dd>
                                    {f.money(
                                        data.sourceAmount,
                                        data.currency,
                                        data.minorUnits,
                                    )}
                                </dd>
                            </div>
                            <div>
                                <dt>{t('Unreserved when requested')}</dt>
                                <dd>
                                    {f.money(
                                        data.quotedUnreserved,
                                        data.currency,
                                        data.minorUnits,
                                    )}
                                </dd>
                            </div>
                        </dl>
                        <p className="fr-review-help">{t(help)}</p>
                        {!data.canApprove && (
                            <p className="fr-review-help">
                                {t('Review evidence is unavailable.')}
                            </p>
                        )}
                        {outcome ? (
                            <div className="fr-review-confirm">
                                <strong>
                                    {t(
                                        outcome === 'approved'
                                            ? 'Confirm reservation approval?'
                                            : 'Confirm reservation decline?',
                                    )}
                                </strong>
                                <div className="fr-review-actions">
                                    <Button
                                        onClick={() => setOutcome(null)}
                                        disabled={busy}
                                    >
                                        {t('Cancel')}
                                    </Button>
                                    <Button
                                        variant="primary"
                                        loading={busy}
                                        onClick={() => void confirm()}
                                    >
                                        {t(
                                            outcome === 'approved'
                                                ? 'Approve reservation'
                                                : 'Decline reservation',
                                        )}
                                    </Button>
                                </div>
                            </div>
                        ) : (
                            <div className="fr-review-actions">
                                <Button onClick={close}>{t('Close')}</Button>
                                <Button onClick={() => setOutcome('declined')}>
                                    {t('Decline reservation')}
                                </Button>
                                <Button
                                    variant="primary"
                                    disabled={!data.canApprove}
                                    onClick={() => setOutcome('approved')}
                                >
                                    <ShieldCheck size={16} />
                                    {t('Approve reservation')}
                                </Button>
                            </div>
                        )}
                    </>
                ) : (
                    !error && <p role="status">{t('Loading…')}</p>
                )}
                {error && (
                    <p className="fr-review-error" role="alert">
                        {error}
                    </p>
                )}
            </div>
        </Modal>
    );
}

export function OrderRefundReview({
    base,
    caseId,
    refund,
    finished,
}: {
    base: string;
    caseId: number;
    refund: RefundSummary;
    finished: () => void;
}) {
    const { t } = useT();
    const f = useFormat();
    const [dialog, setDialog] = useState<'request' | number | null>(null);
    function complete() {
        setDialog(null);
        finished();
    }
    return (
        <div className="fr-release-panel">
            <div className="fr-review-inspector-title">
                <strong>{t('Refund review')}</strong>
            </div>
            <p className="fr-review-help">{t(help)}</p>
            {(refund.returnEnabled ||
                refund.history.some(
                    (record) => record.returnReviews.length,
                )) && <ReturnNetFacts net={refund.net} />}
            {refund.canRequest && (
                <div className="fr-review-actions">
                    <Button
                        variant="primary"
                        onClick={() => setDialog('request')}
                    >
                        <ClipboardCheck size={16} />
                        {t('Request refund review')}
                    </Button>
                </div>
            )}
            {!refund.canRequest && (
                <p className="fr-review-help">
                    {t('Review evidence is unavailable.')}
                </p>
            )}
            {refund.history.length === 0 && (
                <p className="fr-review-help">
                    {t('No refund reviews requested.')}
                </p>
            )}
            {refund.history.map((record) => (
                <section key={record.id} className="fr-release-history">
                    <div className="fr-review-inspector-title">
                        <strong>
                            {f.money(
                                record.amount,
                                record.currency,
                                record.minorUnits,
                            )}
                        </strong>
                        <span
                            className="fr-review-status"
                            data-kind={record.status}
                        >
                            <span aria-hidden />
                            {t(labels[record.status])}
                        </span>
                    </div>
                    <dl className="fr-review-evidence">
                        <div>
                            <dt>{t('Requested by')}</dt>
                            <dd>{record.requester}</dd>
                        </div>
                        <div>
                            <dt>{t('Independent reviewer')}</dt>
                            <dd>{record.reviewer}</dd>
                        </div>
                        <div>
                            <dt>{t('Requested')}</dt>
                            <dd>{f.dateTime(record.requested)}</dd>
                        </div>
                        {record.decided && (
                            <div>
                                <dt>{t('Decision date')}</dt>
                                <dd>{f.dateTime(record.decided)}</dd>
                            </div>
                        )}
                    </dl>
                    <ReservationReturns
                        base={base}
                        reservation={record}
                        finished={finished}
                    />
                    {record.canReview && (
                        <div className="fr-review-actions">
                            <Button
                                variant="primary"
                                onClick={() => setDialog(record.id)}
                            >
                                {t('Review refund reservation')}
                            </Button>
                        </div>
                    )}
                </section>
            ))}
            {refund.hasMore && (
                <p className="fr-review-help">
                    {t('Showing the 10 most recent refund reviews.')}
                </p>
            )}
            {dialog === 'request' && (
                <RequestReview
                    url={base + '/' + caseId + '/refund'}
                    close={() => setDialog(null)}
                    finished={complete}
                />
            )}
            {typeof dialog === 'number' && (
                <ReviewReservation
                    key={dialog}
                    url={base + '/refunds/' + dialog}
                    close={() => setDialog(null)}
                    finished={complete}
                />
            )}
        </div>
    );
}
