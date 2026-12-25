import { ClipboardCheck, Search } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/design-system/Button';
import { Combobox } from '@/components/design-system/Controls';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import {
    orderReviewJson as json,
    OrderReviewModal as Modal,
} from './OrderReviewShared';

export type ReturnRecord = {
    id: number;
    status: 'pending' | 'verified' | 'declined' | 'unavailable';
    amount: string;
    currency: string;
    requested: string;
    decided: string | null;
    verifiedAt: string | null;
    requester: string;
    reviewer: string;
    canReview: boolean;
};
export type NetReturn = {
    gross: string;
    returned: string;
    net: string;
    currency: string;
    minorUnits: number;
};
type Reservation = {
    id: number;
    amount: string;
    currency: string;
    minorUnits: number;
    returnReviews: ReturnRecord[];
    returnHasMore: boolean;
    canRequestReturn: boolean;
};
type Source = {
    key: string;
    bank: string;
    maskedNumber: string;
    bookedOn: string;
    amount: string;
    currency: string;
    minorUnits: number;
    reviewers: { id: number; name: string }[];
};
type Review = {
    reviewHandle: string;
    amount: string;
    currency: string;
    payee: string;
    evidence: string;
    sourceReference: string | null;
    bookedOn: string | null;
    canApprove: boolean;
};
const help =
    'Only independently matched outgoing bank and posted journal evidence can be recorded. This does not initiate a payout.';
const labels: Record<ReturnRecord['status'], string> = {
    pending: 'Return evidence pending',
    verified: 'Verified returned funds',
    declined: 'Return evidence declined',
    unavailable: 'Evidence unavailable',
};

export function ReturnNetFacts({ net }: { net: NetReturn | null }) {
    const { t } = useT();
    const f = useFormat();
    return (
        <section className="fr-return-net">
            <h3>{t('Verified cash history')}</h3>
            {net ? (
                <dl className="fr-review-evidence">
                    <div>
                        <dt>{t('Gross verified receipts')}</dt>
                        <dd>
                            {f.money(net.gross, net.currency, net.minorUnits)}
                        </dd>
                    </div>
                    <div>
                        <dt>{t('Verified returned funds')}</dt>
                        <dd>
                            {f.money(
                                net.returned,
                                net.currency,
                                net.minorUnits,
                            )}
                        </dd>
                    </div>
                    <div>
                        <dt>{t('Net verified receipts')}</dt>
                        <dd>
                            <strong>
                                {f.money(net.net, net.currency, net.minorUnits)}
                            </strong>
                        </dd>
                    </div>
                </dl>
            ) : (
                <p className="fr-review-help">{t('Evidence unavailable')}</p>
            )}
            <p className="fr-review-help">
                {t(
                    'Historical cash evidence only. It does not establish a collectible balance or release a hold.',
                )}
            </p>
        </section>
    );
}

function RequestReturn({
    base,
    reservation,
    close,
    finished,
}: {
    base: string;
    reservation: Reservation;
    close: () => void;
    finished: () => void;
}) {
    const { t } = useT();
    const f = useFormat();
    const url = base + '/refunds/' + reservation.id + '/returns';
    const [reference, setReference] = useState('');
    const [sources, setSources] = useState<Source[] | null>(null);
    const [selected, setSelected] = useState('');
    const [reviewer, setReviewer] = useState('');
    const [payee, setPayee] = useState('');
    const [evidence, setEvidence] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [requestId] = useState(() => crypto.randomUUID());
    const source = sources?.find((item) => item.key === selected);
    async function search() {
        if (!reference.trim() || busy) return;
        setBusy(true);
        setError('');
        setSources(null);
        setSelected('');
        setReviewer('');
        try {
            const result = await json<{ sources: Source[] }>(
                url + '/sources',
                undefined,
                { reference: reference.trim() },
            );
            setSources(result.sources);
        } catch (error) {
            setError(
                error instanceof Error && error.message
                    ? error.message
                    : t('Review evidence is unavailable.'),
            );
        } finally {
            setBusy(false);
        }
    }
    async function submit() {
        if (!source || !reviewer || !payee.trim() || !evidence.trim() || busy)
            return;
        setBusy(true);
        setError('');
        try {
            await json(url, undefined, {
                source: source.key,
                reviewer_id: Number(reviewer),
                payee,
                evidence,
                request_id: requestId,
            });
            finished();
        } catch (error) {
            setError(
                error instanceof Error && error.message
                    ? error.message
                    : t('Could not complete the action.'),
            );
            setBusy(false);
        }
    }
    return (
        <Modal
            title={t('Request return evidence review')}
            close={close}
            busy={busy}
        >
            <div className="fr-review-form">
                <div className="fr-review-amount">
                    <span>{t('Approved reservation')}</span>
                    <strong>
                        {f.money(
                            reservation.amount,
                            reservation.currency,
                            reservation.minorUnits,
                        )}
                    </strong>
                </div>
                <p className="fr-review-help">{t(help)}</p>
                <label>
                    {t('Outgoing bank reference')}
                    <input
                        value={reference}
                        onChange={(event) => {
                            setReference(event.target.value);
                            setSources(null);
                            setSelected('');
                            setReviewer('');
                        }}
                        maxLength={160}
                        autoComplete="off"
                        disabled={busy}
                    />
                </label>
                <div className="fr-review-actions">
                    <Button
                        onClick={() => void search()}
                        loading={busy}
                        disabled={!reference.trim()}
                    >
                        <Search size={15} />
                        {t('Find matched return')}
                    </Button>
                </div>
                {sources?.length === 0 && (
                    <p className="fr-review-help">
                        {t('No matching outgoing return found.')}
                    </p>
                )}
                {!!sources?.length && (
                    <>
                        <label>{t('Matched outgoing return')}</label>
                        <Combobox
                            label={t('Matched outgoing return')}
                            value={selected}
                            onChange={(key) => {
                                setSelected(key);
                                setReviewer('');
                            }}
                            options={sources.map((item) => ({
                                value: item.key,
                                label:
                                    item.bank +
                                    ' ' +
                                    item.maskedNumber +
                                    ' · ' +
                                    f.money(
                                        item.amount,
                                        item.currency,
                                        item.minorUnits,
                                    ) +
                                    ' · ' +
                                    f.date(item.bookedOn),
                            }))}
                            required
                        />
                    </>
                )}
                {source && (
                    <>
                        <label>
                            {t('Payee to corroborate')}
                            <input
                                value={payee}
                                onChange={(event) =>
                                    setPayee(event.target.value)
                                }
                                required
                                maxLength={160}
                                autoComplete="off"
                            />
                        </label>
                        <label>
                            {t('Return evidence reference')}
                            <textarea
                                value={evidence}
                                onChange={(event) =>
                                    setEvidence(event.target.value)
                                }
                                required
                                maxLength={1000}
                                rows={3}
                            />
                        </label>
                        <label>{t('Independent reviewer')}</label>
                        <Combobox
                            label={t('Independent reviewer')}
                            value={reviewer}
                            onChange={setReviewer}
                            required
                            options={source.reviewers.map((item) => ({
                                value: String(item.id),
                                label: item.name,
                            }))}
                        />
                    </>
                )}
                {error && (
                    <p role="alert" className="fr-review-error">
                        {error}
                    </p>
                )}
                <div className="fr-review-actions">
                    <Button onClick={close} disabled={busy}>
                        {t('Cancel')}
                    </Button>
                    <Button
                        variant="primary"
                        loading={busy}
                        disabled={
                            !source ||
                            !reviewer ||
                            !payee.trim() ||
                            !evidence.trim()
                        }
                        onClick={() => void submit()}
                    >
                        <ClipboardCheck size={16} />
                        {t('Submit return evidence')}
                    </Button>
                </div>
            </div>
        </Modal>
    );
}

function ReviewReturn({
    base,
    record,
    minorUnits,
    close,
    finished,
}: {
    base: string;
    record: ReturnRecord;
    minorUnits: number;
    close: () => void;
    finished: () => void;
}) {
    const { t } = useT();
    const f = useFormat();
    const url = base + '/returns/' + record.id;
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
        } catch (error) {
            setError(
                error instanceof Error && error.message
                    ? error.message
                    : t('Could not complete the action.'),
            );
            setBusy(false);
        }
    }
    return (
        <Modal
            title={t('Review returned funds evidence')}
            close={close}
            busy={busy}
        >
            <div className="fr-review-form">
                {data ? (
                    <>
                        <div className="fr-review-amount">
                            <span>{t('Approved reservation')}</span>
                            <strong>
                                {f.money(
                                    data.amount,
                                    data.currency,
                                    minorUnits,
                                )}
                            </strong>
                        </div>
                        <dl className="fr-review-evidence fr-return-proof">
                            <div>
                                <dt>{t('Outgoing bank reference')}</dt>
                                <dd>
                                    {data.sourceReference ?? t('Unavailable')}
                                </dd>
                            </div>
                            <div>
                                <dt>{t('Date')}</dt>
                                <dd>
                                    {data.bookedOn
                                        ? f.date(data.bookedOn)
                                        : t('Unavailable')}
                                </dd>
                            </div>
                            <div>
                                <dt>{t('Payee to corroborate')}</dt>
                                <dd>{data.payee}</dd>
                            </div>
                            <div>
                                <dt>{t('Return evidence reference')}</dt>
                                <dd>{data.evidence}</dd>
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
                                            ? 'Confirm verified returned funds?'
                                            : 'Confirm return evidence decline?',
                                    )}
                                </strong>
                                <div className="fr-review-actions">
                                    <Button
                                        disabled={busy}
                                        onClick={() => setOutcome(null)}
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
                                                ? 'Verify returned funds'
                                                : 'Decline return evidence',
                                        )}
                                    </Button>
                                </div>
                            </div>
                        ) : (
                            <div className="fr-review-actions">
                                <Button onClick={close}>{t('Close')}</Button>
                                <Button onClick={() => setOutcome('declined')}>
                                    {t('Decline return evidence')}
                                </Button>
                                <Button
                                    variant="primary"
                                    disabled={!data.canApprove}
                                    onClick={() => setOutcome('approved')}
                                >
                                    {t('Verify returned funds')}
                                </Button>
                            </div>
                        )}
                    </>
                ) : (
                    !error && <p role="status">{t('Loading…')}</p>
                )}
                {error && (
                    <p role="alert" className="fr-review-error">
                        {error}
                    </p>
                )}
            </div>
        </Modal>
    );
}

export function ReservationReturns({
    base,
    reservation,
    finished,
}: {
    base: string;
    reservation: Reservation;
    finished: () => void;
}) {
    const { t } = useT();
    const f = useFormat();
    const [dialog, setDialog] = useState<'request' | ReturnRecord | null>(null);
    if (!reservation.canRequestReturn && !reservation.returnReviews.length)
        return null;
    function complete() {
        setDialog(null);
        finished();
    }
    return (
        <section className="fr-return-net">
            <h4>{t('Returned funds evidence')}</h4>
            {reservation.canRequestReturn && (
                <div className="fr-review-actions">
                    <Button onClick={() => setDialog('request')}>
                        <ClipboardCheck size={15} />
                        {t('Request return evidence review')}
                    </Button>
                </div>
            )}
            {reservation.returnReviews.map((record) => (
                <article key={record.id} className="fr-return-history">
                    <div className="fr-review-inspector-title">
                        <strong>
                            {f.money(
                                record.amount,
                                record.currency,
                                reservation.minorUnits,
                            )}
                        </strong>
                        <span
                            className="fr-review-status"
                            data-kind={
                                record.status === 'verified'
                                    ? 'approved'
                                    : record.status
                            }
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
                        {record.verifiedAt && (
                            <div>
                                <dt>{t('Verified at')}</dt>
                                <dd>{f.dateTime(record.verifiedAt)}</dd>
                            </div>
                        )}
                    </dl>
                    {record.canReview && (
                        <div className="fr-review-actions">
                            <Button
                                variant="primary"
                                onClick={() => setDialog(record)}
                            >
                                {t('Review returned funds evidence')}
                            </Button>
                        </div>
                    )}
                </article>
            ))}
            {reservation.returnHasMore && (
                <small>
                    {t('Showing the three most recent return reviews.')}
                </small>
            )}
            {dialog === 'request' && (
                <RequestReturn
                    base={base}
                    reservation={reservation}
                    close={() => setDialog(null)}
                    finished={complete}
                />
            )}
            {dialog && dialog !== 'request' && (
                <ReviewReturn
                    base={base}
                    record={dialog}
                    minorUnits={reservation.minorUnits}
                    close={() => setDialog(null)}
                    finished={complete}
                />
            )}
        </section>
    );
}
