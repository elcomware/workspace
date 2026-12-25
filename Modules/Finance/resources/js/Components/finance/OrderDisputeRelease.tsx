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

type ReleaseState = 'pending' | 'approved' | 'rejected' | 'expired';
type ReleaseRecord = {
    id: number;
    status: ReleaseState;
    requested: string;
    expires: string;
    decided: string | null;
    requester: string;
    reviewer: string;
    canReview: boolean;
};
export type ReleaseSummary = {
    canRequest: boolean;
    available: boolean;
    latest: ReleaseRecord | null;
    history: ReleaseRecord[];
    hasMore: boolean;
};
type ReleaseCase = {
    id: number;
    invoice: string;
    order: string | null;
    currency: string;
    minorUnits: number;
    status: string;
    currentState: string | null;
    currentReceived: string | null;
};
const releaseLabels: Record<ReleaseState, string> = {
    pending: 'Release awaiting review',
    approved: 'Case hold released',
    rejected: 'Release declined',
    expired: 'Release request expired',
};
const reasonLabels = {
    evidence_reconciled: 'Evidence reconciled',
    dispute_resolved: 'Dispute resolved',
    duplicate_resolved: 'Duplicate resolved',
};
type ReleaseReason = keyof typeof reasonLabels;
type ReleaseReview = {
    reviewHandle: string;
    reason: ReleaseReason;
    observedState: 'collectible' | 'settled';
    observedReceived: string;
    observedRemaining: string;
    expires: string;
    canApprove: boolean;
};
function ReleaseChip({ status }: { status: ReleaseState }) {
    const { t } = useT();
    return (
        <span className="fr-review-status" data-kind={status}>
            <span aria-hidden />
            {t(releaseLabels[status])}
        </span>
    );
}

function RequestRelease({
    base,
    row,
    close,
    finished,
}: {
    base: string;
    row: ReleaseCase;
    close: () => void;
    finished: () => void;
}) {
    const { t } = useT();
    const f = useFormat();
    const [reason, setReason] = useState('');
    const [reviewer, setReviewer] = useState('');
    const [reviewers, setReviewers] = useState<
        { id: number; name: string }[] | null
    >(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [requestId] = useState(() => crypto.randomUUID());
    const url = base + '/' + row.id + '/release';
    useEffect(() => {
        const controller = new AbortController();
        void json<{ reviewers: { id: number; name: string }[] }>(
            url + '/options',
            controller.signal,
        )
            .then((data) => {
                if (!controller.signal.aborted) setReviewers(data.reviewers);
            })
            .catch(() => {
                if (!controller.signal.aborted)
                    setError(t('Review evidence is unavailable.'));
            });
        return () => controller.abort();
    }, [url, t]);
    async function submit() {
        if (!reviewers || !reason || !reviewer || busy) return;
        setBusy(true);
        setError('');
        try {
            await json(url, undefined, {
                request_id: requestId,
                reason,
                reviewer_id: Number(reviewer),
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
        <Modal title={t('Request hold release')} close={close} busy={busy}>
            <form
                className="fr-review-form"
                onSubmit={(event) => {
                    event.preventDefault();
                    void submit();
                }}
            >
                <div className="fr-review-amount">
                    <span>{t('Case #:id', { id: row.id })}</span>
                    <strong>{row.invoice}</strong>
                </div>
                <p className="fr-review-help">
                    {t(
                        'The hold remains active until a separate reviewer approves release. No money moves.',
                    )}
                </p>
                <dl className="fr-review-evidence">
                    <div>
                        <dt>{t('Current verified billing')}</dt>
                        <dd>
                            {row.currentState === 'settled'
                                ? t('Verified settled')
                                : row.currentState === 'collectible'
                                  ? t('Collectible')
                                  : t('Unavailable')}
                        </dd>
                    </div>
                    <div>
                        <dt>{t('Verified received')}</dt>
                        <dd>
                            {row.currentReceived === null
                                ? t('Unavailable')
                                : f.money(
                                      row.currentReceived,
                                      row.currency,
                                      row.minorUnits,
                                  )}
                        </dd>
                    </div>
                </dl>
                {!reviewers && !error && <p role="status">{t('Loading…')}</p>}
                {reviewers && (
                    <>
                        <label>{t('Release reason')}</label>
                        <Combobox
                            label={t('Release reason')}
                            value={reason}
                            onChange={setReason}
                            required
                            options={Object.entries(reasonLabels).map(
                                ([value, label]) => ({
                                    value,
                                    label: t(label),
                                }),
                            )}
                        />
                        <label>{t('Independent reviewer')}</label>
                        <Combobox
                            label={t('Independent reviewer')}
                            value={reviewer}
                            onChange={setReviewer}
                            required
                            options={reviewers.map((entry) => ({
                                value: String(entry.id),
                                label: entry.name,
                            }))}
                        />
                        {reviewers.length === 0 && (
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
                        disabled={!reviewers || !reason || !reviewer}
                    >
                        <ClipboardCheck size={16} />
                        {t('Submit release review')}
                    </Button>
                </div>
            </form>
        </Modal>
    );
}

function ReviewRelease({
    base,
    row,
    record,
    close,
    finished,
}: {
    base: string;
    row: ReleaseCase;
    record: ReleaseRecord;
    close: () => void;
    finished: () => void;
}) {
    const { t } = useT();
    const f = useFormat();
    const [data, setData] = useState<ReleaseReview | null>(null);
    const [outcome, setOutcome] = useState<'approved' | 'rejected' | null>(
        null,
    );
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const url = base + '/releases/' + record.id;
    useEffect(() => {
        const controller = new AbortController();
        void json<ReleaseReview>(url + '/review', controller.signal)
            .then((details) => {
                if (!controller.signal.aborted) setData(details);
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
        <Modal title={t('Review hold release')} close={close} busy={busy}>
            <div className="fr-review-form">
                {data ? (
                    <>
                        <div className="fr-review-amount">
                            <span>{t('Case #:id', { id: row.id })}</span>
                            <strong>{row.invoice}</strong>
                        </div>
                        <dl className="fr-review-evidence">
                            <div>
                                <dt>{t('Release reason')}</dt>
                                <dd>{t(reasonLabels[data.reason])}</dd>
                            </div>
                            <div>
                                <dt>{t('Evidence recorded at request')}</dt>
                                <dd>{f.dateTime(record.requested)}</dd>
                            </div>
                            <div>
                                <dt>{t('Billing state')}</dt>
                                <dd>
                                    {t(
                                        data.observedState === 'settled'
                                            ? 'Verified settled'
                                            : 'Collectible',
                                    )}
                                </dd>
                            </div>
                            <div>
                                <dt>{t('Verified received')}</dt>
                                <dd>
                                    {f.money(
                                        data.observedReceived,
                                        row.currency,
                                        row.minorUnits,
                                    )}
                                </dd>
                            </div>
                            <div>
                                <dt>{t('Remaining balance')}</dt>
                                <dd>
                                    {f.money(
                                        data.observedRemaining,
                                        row.currency,
                                        row.minorUnits,
                                    )}
                                </dd>
                            </div>
                            <div>
                                <dt>{t('Review expires')}</dt>
                                <dd>{f.dateTime(data.expires)}</dd>
                            </div>
                        </dl>
                        <p className="fr-review-help">
                            {t(
                                'Only this case’s hold is released. No payment or refund is made.',
                            )}
                        </p>
                        {!data.canApprove && (
                            <p className="fr-review-help">
                                {t(
                                    'Release unavailable: reconcile the billing or refund review first.',
                                )}
                            </p>
                        )}
                        {outcome ? (
                            <div className="fr-review-confirm">
                                <strong>
                                    {t(
                                        outcome === 'approved'
                                            ? 'Confirm case hold release?'
                                            : 'Confirm release decline?',
                                    )}
                                </strong>
                                <small>
                                    {t(
                                        outcome === 'approved'
                                            ? 'Other case holds remain active independently.'
                                            : 'This case remains on hold after the decision.',
                                    )}
                                </small>
                                <div className="fr-review-actions">
                                    <Button
                                        disabled={busy}
                                        onClick={() => setOutcome(null)}
                                    >
                                        {t('Cancel')}
                                    </Button>
                                    <Button
                                        loading={busy}
                                        variant={
                                            outcome === 'approved'
                                                ? 'primary'
                                                : 'secondary'
                                        }
                                        onClick={() => void confirm()}
                                    >
                                        {t(
                                            outcome === 'approved'
                                                ? 'Approve hold release'
                                                : 'Decline release',
                                        )}
                                    </Button>
                                </div>
                            </div>
                        ) : (
                            <div className="fr-review-actions">
                                <Button onClick={close}>{t('Close')}</Button>
                                <Button onClick={() => setOutcome('rejected')}>
                                    {t('Decline release')}
                                </Button>
                                <Button
                                    variant="primary"
                                    disabled={!data.canApprove}
                                    onClick={() => setOutcome('approved')}
                                >
                                    <ShieldCheck size={16} />
                                    {t('Approve hold release')}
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

export function OrderDisputeRelease({
    base,
    row,
    release,
    finished,
}: {
    base: string;
    row: ReleaseCase;
    release: ReleaseSummary;
    finished: () => void;
}) {
    const { t } = useT();
    const f = useFormat();
    const [dialog, setDialog] = useState<'request' | 'review' | null>(null);
    function complete() {
        setDialog(null);
        finished();
    }
    const latest = release.latest;
    return (
        <div className="fr-release-panel">
            <div className="fr-review-inspector-title">
                <strong>{t('Independent hold release')}</strong>
                {latest && <ReleaseChip status={latest.status} />}
            </div>
            {latest ? (
                <dl className="fr-review-evidence">
                    <div>
                        <dt>{t('Requested by')}</dt>
                        <dd>{latest.requester}</dd>
                    </div>
                    <div>
                        <dt>{t('Independent reviewer')}</dt>
                        <dd>{latest.reviewer}</dd>
                    </div>
                    <div>
                        <dt>{t('Requested')}</dt>
                        <dd>{f.dateTime(latest.requested)}</dd>
                    </div>
                    {latest.decided ? (
                        <div>
                            <dt>{t('Decision date')}</dt>
                            <dd>{f.dateTime(latest.decided)}</dd>
                        </div>
                    ) : (
                        <div>
                            <dt>{t('Review expires')}</dt>
                            <dd>{f.dateTime(latest.expires)}</dd>
                        </div>
                    )}
                </dl>
            ) : (
                <p className="fr-review-help">
                    {t('No release review requested.')}
                </p>
            )}
            <p className="fr-review-help">
                {t(
                    row.status === 'released'
                        ? 'Only this case’s hold is released. No payment or refund is made.'
                        : 'The hold remains active until a separate reviewer approves release. No money moves.',
                )}
            </p>
            {row.status === 'continued' && !release.available && (
                <p className="fr-review-help">
                    {t(
                        'Release unavailable: reconcile the billing or refund review first.',
                    )}
                </p>
            )}
            <div className="fr-review-actions">
                {release.canRequest && (
                    <Button
                        variant="primary"
                        onClick={() => setDialog('request')}
                    >
                        <ClipboardCheck size={16} />
                        {t('Request hold release')}
                    </Button>
                )}
                {latest?.canReview && (
                    <Button
                        variant="primary"
                        onClick={() => setDialog('review')}
                    >
                        <ShieldCheck size={16} />
                        {t('Review hold release')}
                    </Button>
                )}
            </div>
            {release.history.length > 1 && (
                <section className="fr-release-history">
                    <h3>{t('Recent release requests')}</h3>
                    <ul>
                        {release.history.slice(1).map((record) => (
                            <li key={record.id}>
                                <span>{f.dateTime(record.requested)}</span>
                                <ReleaseChip status={record.status} />
                            </li>
                        ))}
                    </ul>
                    {release.hasMore && (
                        <small>
                            {t('Showing the 10 most recent release requests.')}
                        </small>
                    )}
                </section>
            )}
            {dialog === 'request' && (
                <RequestRelease
                    base={base}
                    row={row}
                    close={() => setDialog(null)}
                    finished={complete}
                />
            )}
            {dialog === 'review' && latest && (
                <ReviewRelease
                    base={base}
                    row={row}
                    record={latest}
                    close={() => setDialog(null)}
                    finished={complete}
                />
            )}
        </div>
    );
}
