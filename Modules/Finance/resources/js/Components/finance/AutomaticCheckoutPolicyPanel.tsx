import { useEffect, useState } from 'react';
import { ClipboardCheck, ShieldCheck, Settings2 } from 'lucide-react';
import { Button } from '@/components/design-system/Button';
import { Combobox } from '@/components/design-system/Controls';
import { Panel } from '@/components/design-system/Panel';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import {
    orderReviewJson as json,
    OrderReviewModal as Modal,
} from './OrderReviewShared';

type Status = 'pending' | 'approved' | 'rejected' | 'revoked';
type Row = {
    id: number;
    version: number;
    seller: string;
    orderReference: string | null;
    publication: string | null;
    incomeVersion: number | null;
    clearingVersion: number | null;
    activationId: number;
    provider: string;
    mode: string;
    currency: string;
    from: string;
    to: string;
    dueDays: number;
    locale: string;
    status: Status;
    author: string;
    reviewer: string;
    decidedAt: string | null;
    canReview: boolean;
    canRevoke: boolean;
};
type Page = {
    rows: Row[];
    next: number | null;
    executionEnabled: boolean;
    available: boolean;
    currency: string;
};
type Source = { titleEn: string; titleFr: string; offerCode: string };
type Options = {
    handle: string;
    source: Source & {
        reference: string;
        publication: string;
        purchasePolicyId: number;
        currency: string;
        fulfilment: string;
    };
    seller: string;
    income: { version: number };
    tax: { activationId: number; source: string; rate: string };
    clearing: { version: number; provider: string; mode: string };
    starts: string;
    ends: string;
    blocked: boolean;
    reviewers: { id: number; name: string }[];
};
type Review = {
    row: Row;
    source: Source | null;
    canApprove: boolean;
    reviewHandle: string;
};
const statuses: Record<Status, string> = {
    pending: 'Awaiting review',
    approved: 'Approved',
    rejected: 'Rejected',
    revoked: 'Revoked',
};
const info =
    'This policy reviews a commercial scope, not individual buyers. It does not enable checkout or move funds.';

function Facts({ row, source }: { row: Row; source?: Source | null }) {
    const { t, locale } = useT();
    const f = useFormat();
    return (
        <dl className="fr-review-evidence">
            {source && (
                <div>
                    <dt>{t('Offer')}</dt>
                    <dd>
                        {locale.startsWith('fr')
                            ? source.titleFr
                            : source.titleEn}{' '}
                        · {source.offerCode}
                    </dd>
                </div>
            )}
            <div>
                <dt>{t('Legal entity')}</dt>
                <dd>{row.seller}</dd>
            </div>
            <div>
                <dt>{t('Accepted order')}</dt>
                <dd>{row.orderReference ?? '—'}</dd>
            </div>
            <div>
                <dt>{t('Publication')}</dt>
                <dd>{row.publication ?? '—'}</dd>
            </div>
            <div>
                <dt>{t('Order income mapping')}</dt>
                <dd>
                    {t('Version')} {row.incomeVersion ?? '—'}
                </dd>
            </div>
            <div>
                <dt>{t('Reviewed tax activation')}</dt>
                <dd>#{row.activationId}</dd>
            </div>
            <div>
                <dt>{t('Provider clearing policy')}</dt>
                <dd>
                    {t('Version')} {row.clearingVersion ?? '—'}
                </dd>
            </div>
            <div>
                <dt>{t('Provider')}</dt>
                <dd>
                    {row.provider} ·{' '}
                    {t(row.mode === 'sandbox' ? 'Sandbox' : 'Live')}
                </dd>
            </div>
            <div>
                <dt>{t('Effective dates')}</dt>
                <dd>
                    {f.date(row.from)} – {f.date(row.to)}
                </dd>
            </div>
            <div>
                <dt>{t('Invoice due in days')}</dt>
                <dd>{f.number(row.dueDays)}</dd>
            </div>
            <div>
                <dt>{t('Invoice language')}</dt>
                <dd>{t(row.locale === 'fr' ? 'French' : 'English')}</dd>
            </div>
            <div>
                <dt>{t('Independent reviewer')}</dt>
                <dd>{row.reviewer}</dd>
            </div>
        </dl>
    );
}
function CreatePolicy({
    endpoint,
    entity,
    mapping,
    close,
    finished,
}: {
    endpoint: string;
    entity: number;
    mapping: number;
    close: () => void;
    finished: () => void;
}) {
    const { t, locale } = useT();
    const f = useFormat();
    const [data, setData] = useState<Options | null>(null),
        [busy, setBusy] = useState(false),
        [error, setError] = useState('');
    const [from, setFrom] = useState(''),
        [to, setTo] = useState(''),
        [due, setDue] = useState(''),
        [language, setLanguage] = useState(''),
        [reviewer, setReviewer] = useState('');
    const url = endpoint + '/mappings/' + mapping;
    useEffect(() => {
        const ctrl = new AbortController();
        void json<Options>(url + '/options?entity=' + entity, ctrl.signal)
            .then((result) => {
                if (ctrl.signal.aborted) return;
                setData(result);
                setFrom(result.starts);
                setTo(result.ends);
            })
            .catch((e) => {
                if (!ctrl.signal.aborted)
                    setError(
                        e instanceof Error && e.message
                            ? e.message
                            : t('Review evidence is unavailable.'),
                    );
            });
        return () => ctrl.abort();
    }, [url, entity, t]);
    async function submit() {
        if (
            !data ||
            data.blocked ||
            busy ||
            !reviewer ||
            !language ||
            due === '' ||
            !from ||
            !to
        )
            return;
        setBusy(true);
        setError('');
        try {
            await json(url, undefined, {
                entity,
                handle: data.handle,
                from,
                to,
                due_days: Number(due),
                locale: language,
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
        <Modal
            title={t('Request automatic checkout review')}
            close={close}
            busy={busy}
        >
            <form
                className="fr-review-form fr-auto-policy-form"
                onSubmit={(event) => {
                    event.preventDefault();
                    void submit();
                }}
            >
                {data ? (
                    <>
                        <div className="fr-review-amount">
                            <span>{data.seller}</span>
                            <strong>
                                {locale.startsWith('fr')
                                    ? data.source.titleFr
                                    : data.source.titleEn}
                            </strong>
                        </div>
                        <dl className="fr-review-evidence">
                            <div>
                                <dt>{t('Publication')}</dt>
                                <dd>
                                    {data.source.offerCode} ·{' '}
                                    {data.source.publication}
                                </dd>
                            </div>
                            <div>
                                <dt>{t('Accepted order')}</dt>
                                <dd>{data.source.reference}</dd>
                            </div>
                            <div>
                                <dt>{t('Order income mapping')}</dt>
                                <dd>
                                    {t('Version')} {data.income.version}
                                </dd>
                            </div>
                            <div>
                                <dt>{t('Reviewed tax activation')}</dt>
                                <dd>
                                    #{data.tax.activationId} ·{' '}
                                    {f.decimal(data.tax.rate)}%
                                </dd>
                            </div>
                            <div>
                                <dt>{t('Source reference')}</dt>
                                <dd>{data.tax.source}</dd>
                            </div>
                            <div>
                                <dt>{t('Provider clearing policy')}</dt>
                                <dd>
                                    {t('Version')} {data.clearing.version} ·{' '}
                                    {data.clearing.provider} · {t('Sandbox')}
                                </dd>
                            </div>
                        </dl>
                        {data.blocked ? (
                            <p className="fr-review-help">
                                {t(
                                    'An approved or pending policy already covers this publication.',
                                )}
                            </p>
                        ) : (
                            <>
                                <div className="fr-review-fieldline">
                                    <label>
                                        {t('Effective from')}
                                        <input
                                            type="date"
                                            value={from}
                                            onChange={(e) =>
                                                setFrom(e.target.value)
                                            }
                                            min={data.starts}
                                            max={data.ends}
                                            required
                                        />
                                    </label>
                                    <label>
                                        {t('Effective to')}
                                        <input
                                            type="date"
                                            value={to}
                                            onChange={(e) =>
                                                setTo(e.target.value)
                                            }
                                            min={from || data.starts}
                                            max={data.ends}
                                            required
                                        />
                                    </label>
                                </div>
                                <div className="fr-review-fieldline">
                                    <label>
                                        {t('Invoice due in days')}
                                        <input
                                            type="number"
                                            value={due}
                                            onChange={(e) =>
                                                setDue(e.target.value)
                                            }
                                            required
                                            min={0}
                                            max={365}
                                            step={1}
                                        />
                                    </label>
                                    <div>
                                        <label>{t('Invoice language')}</label>
                                        <Combobox
                                            label={t('Invoice language')}
                                            value={language}
                                            onChange={setLanguage}
                                            required
                                            options={[
                                                {
                                                    value: 'en',
                                                    label: t('English'),
                                                },
                                                {
                                                    value: 'fr',
                                                    label: t('French'),
                                                },
                                            ]}
                                        />
                                    </div>
                                </div>
                                <small>
                                    {t('Zero days means due on issue.')}
                                </small>
                                <label>{t('Independent reviewer')}</label>
                                <Combobox
                                    label={t('Independent reviewer')}
                                    value={reviewer}
                                    onChange={setReviewer}
                                    required
                                    options={data.reviewers.map((item) => ({
                                        value: String(item.id),
                                        label: item.name,
                                    }))}
                                />
                                {!data.reviewers.length && (
                                    <small>
                                        {t(
                                            'No independent reviewer is available.',
                                        )}
                                    </small>
                                )}
                            </>
                        )}
                        <p className="fr-review-help">{t(info)}</p>
                    </>
                ) : (
                    !error && <p role="status">{t('Loading…')}</p>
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
                        loading={busy}
                        variant="primary"
                        disabled={
                            !data ||
                            data.blocked ||
                            !reviewer ||
                            !language ||
                            due === '' ||
                            !from ||
                            !to
                        }
                    >
                        <ClipboardCheck size={16} />
                        {t('Submit for review')}
                    </Button>
                </div>
            </form>
        </Modal>
    );
}
function ReviewPolicy({
    endpoint,
    entity,
    row,
    close,
    finished,
}: {
    endpoint: string;
    entity: number;
    row: Row;
    close: () => void;
    finished: () => void;
}) {
    const { t } = useT();
    const [data, setData] = useState<Review | null>(null),
        [decision, setDecision] = useState<'approved' | 'rejected' | null>(
            null,
        ),
        [busy, setBusy] = useState(false),
        [error, setError] = useState('');
    const url = endpoint + '/' + row.id;
    useEffect(() => {
        const ctrl = new AbortController();
        void json<Review>(url + '/review?entity=' + entity, ctrl.signal)
            .then((result) => {
                if (!ctrl.signal.aborted) setData(result);
            })
            .catch(() => {
                if (!ctrl.signal.aborted)
                    setError(t('Review evidence is unavailable.'));
            });
        return () => ctrl.abort();
    }, [url, entity, t]);
    async function submit() {
        if (
            !decision ||
            !data ||
            busy ||
            (decision === 'approved' && !data.canApprove)
        )
            return;
        setBusy(true);
        try {
            await json(url + '/decide', undefined, {
                entity,
                review: data.reviewHandle,
                decision,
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
        <Modal
            title={t('Review automatic checkout policy')}
            close={close}
            busy={busy}
        >
            <div className="fr-review-form fr-auto-policy-form">
                {data ? (
                    <>
                        <Facts row={data.row} source={data.source} />
                        <p className="fr-review-help">{t(info)}</p>
                        {!data.canApprove && (
                            <p className="fr-review-help">
                                {t('Review evidence is unavailable.')}
                            </p>
                        )}
                        {decision ? (
                            <div className="fr-review-confirm">
                                <strong>
                                    {t(
                                        decision === 'approved'
                                            ? 'Confirm policy approval?'
                                            : 'Confirm policy rejection?',
                                    )}
                                </strong>
                                <div className="fr-review-actions">
                                    <Button
                                        disabled={busy}
                                        onClick={() => setDecision(null)}
                                    >
                                        {t('Cancel')}
                                    </Button>
                                    <Button
                                        loading={busy}
                                        variant="primary"
                                        onClick={() => void submit()}
                                    >
                                        {t(
                                            decision === 'approved'
                                                ? 'Approve'
                                                : 'Reject',
                                        )}
                                    </Button>
                                </div>
                            </div>
                        ) : (
                            <div className="fr-review-actions">
                                <Button onClick={close}>{t('Close')}</Button>
                                <Button onClick={() => setDecision('rejected')}>
                                    {t('Reject')}
                                </Button>
                                <Button
                                    disabled={!data.canApprove}
                                    variant="primary"
                                    onClick={() => setDecision('approved')}
                                >
                                    <ShieldCheck size={15} />
                                    {t('Approve')}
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
function RevokePolicy({
    endpoint,
    entity,
    row,
    close,
    finished,
}: {
    endpoint: string;
    entity: number;
    row: Row;
    close: () => void;
    finished: () => void;
}) {
    const { t } = useT();
    const [busy, setBusy] = useState(false),
        [error, setError] = useState('');
    async function revoke() {
        setBusy(true);
        try {
            await json(endpoint + '/' + row.id + '/revoke', undefined, {
                entity,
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
        <Modal
            title={t('Revoke automatic checkout policy')}
            close={close}
            busy={busy}
        >
            <div className="fr-review-form fr-auto-policy-form">
                <Facts row={row} />
                <p className="fr-review-help">
                    {t(
                        'Revocation prevents future use of this policy; existing financial history is preserved.',
                    )}
                </p>
                {error && (
                    <p role="alert" className="fr-review-error">
                        {error}
                    </p>
                )}
                <div className="fr-review-actions">
                    <Button disabled={busy} onClick={close}>
                        {t('Cancel')}
                    </Button>
                    <Button
                        loading={busy}
                        variant="danger"
                        onClick={() => void revoke()}
                    >
                        {t('Revoke')}
                    </Button>
                </div>
            </div>
        </Modal>
    );
}

export function AutomaticCheckoutPolicyPanel({
    base,
    entity,
    mapping,
    clearMapping,
}: {
    base: string;
    entity: number;
    mapping: number | null;
    clearMapping: () => void;
}) {
    const { t } = useT();
    const f = useFormat();
    const endpoint = base + '/automatic-checkout-policies';
    const [page, setPage] = useState<Page | null>(null),
        [before, setBefore] = useState<number[]>([0]),
        [refresh, setRefresh] = useState(0),
        [error, setError] = useState(false),
        [dialog, setDialog] = useState<
            { review: Row } | { revoke: Row } | null
        >(null);
    const cursor = before.at(-1) ?? 0;
    useEffect(() => {
        const ctrl = new AbortController();
        setPage(null);
        setError(false);
        void json<Page>(
            endpoint +
                '?entity=' +
                entity +
                (cursor ? '&before=' + cursor : ''),
            ctrl.signal,
        )
            .then((result) => {
                if (!ctrl.signal.aborted) setPage(result);
            })
            .catch(() => {
                if (!ctrl.signal.aborted) setError(true);
            });
        return () => ctrl.abort();
    }, [endpoint, entity, cursor, refresh]);
    function done() {
        clearMapping();
        setDialog(null);
        setBefore([0]);
        setRefresh((value) => value + 1);
    }
    return (
        <Panel
            title={
                <span className="fw-actions">
                    <Settings2 size={18} />
                    {t('Automatic checkout policies')}
                </span>
            }
            description={t(
                'Independent review of the exact digital offer, tax, income and clearing configuration.',
            )}
        >
            {page ? (
                <div className="fw-form">
                    <p className="fw-notice" data-tone="warn">
                        {t(
                            page.executionEnabled
                                ? 'Automatic preparation is configured; only current approved sandbox policies may be used.'
                                : 'Automatic preparation is disabled. Policies can be reviewed without enabling it.',
                        )}
                    </p>
                    {page.rows.length ? (
                        <ul className="fw-list income-mapping-list">
                            {page.rows.map((row) => (
                                <li key={row.id}>
                                    <div>
                                        <strong>
                                            {row.orderReference ?? '—'}
                                        </strong>
                                        <small>
                                            {t('Version')} {row.version} ·{' '}
                                            {row.publication ?? '—'}
                                        </small>
                                        <small>
                                            {row.provider} ·{' '}
                                            {t(
                                                row.mode === 'sandbox'
                                                    ? 'Sandbox'
                                                    : 'Live',
                                            )}
                                        </small>
                                    </div>
                                    <div>
                                        <strong>
                                            {f.date(row.from)} –{' '}
                                            {f.date(row.to)}
                                        </strong>
                                        <small>
                                            {t('Invoice due in days')}:{' '}
                                            {f.number(row.dueDays)} ·{' '}
                                            {t(
                                                row.locale === 'fr'
                                                    ? 'French'
                                                    : 'English',
                                            )}
                                        </small>
                                        <small>
                                            {t('Reviewed tax activation')} #
                                            {row.activationId}
                                        </small>
                                    </div>
                                    <div>
                                        <p>
                                            {t('Independent reviewer')}:{' '}
                                            {row.reviewer}
                                        </p>
                                        <small>
                                            {t('Order income mapping')}{' '}
                                            {row.incomeVersion ?? '—'} ·{' '}
                                            {t('Provider clearing policy')}{' '}
                                            {row.clearingVersion ?? '—'}
                                        </small>
                                    </div>
                                    <div className="fw-actions">
                                        <span
                                            className="fw-chip"
                                            data-tone={
                                                row.status === 'approved'
                                                    ? 'good'
                                                    : row.status === 'pending'
                                                      ? 'warn'
                                                      : 'bad'
                                            }
                                        >
                                            {t(statuses[row.status])}
                                        </span>
                                        {row.canReview && (
                                            <Button
                                                size="sm"
                                                variant="primary"
                                                onClick={() =>
                                                    setDialog({ review: row })
                                                }
                                            >
                                                {t(
                                                    'Review automatic checkout policy',
                                                )}
                                            </Button>
                                        )}
                                        {row.canRevoke && (
                                            <Button
                                                size="sm"
                                                onClick={() =>
                                                    setDialog({ revoke: row })
                                                }
                                            >
                                                {t('Revoke')}
                                            </Button>
                                        )}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <p className="fw-empty">
                            {t(
                                'No automatic checkout policies yet. Choose an approved digital income mapping above.',
                            )}
                        </p>
                    )}
                    {(before.length > 1 || page.next !== null) && (
                        <div className="fw-actions">
                            <Button
                                size="sm"
                                disabled={before.length === 1}
                                onClick={() =>
                                    setBefore((value) => value.slice(0, -1))
                                }
                            >
                                {t('Previous')}
                            </Button>
                            <Button
                                size="sm"
                                disabled={page.next === null}
                                onClick={() => {
                                    if (page.next !== null)
                                        setBefore((value) => [
                                            ...value,
                                            page.next!,
                                        ]);
                                }}
                            >
                                {t('Next')}
                            </Button>
                        </div>
                    )}
                </div>
            ) : error ? (
                <p role="alert" className="fr-review-error">
                    {t('Review evidence is unavailable.')}{' '}
                    <Button
                        size="sm"
                        onClick={() => setRefresh((value) => value + 1)}
                    >
                        {t('Try again')}
                    </Button>
                </p>
            ) : (
                <p role="status">{t('Loading…')}</p>
            )}
            {mapping !== null && (
                <CreatePolicy
                    key={mapping}
                    endpoint={endpoint}
                    entity={entity}
                    mapping={mapping}
                    close={clearMapping}
                    finished={done}
                />
            )}
            {dialog && 'review' in dialog && (
                <ReviewPolicy
                    endpoint={endpoint}
                    entity={entity}
                    row={dialog.review}
                    close={() => setDialog(null)}
                    finished={done}
                />
            )}
            {dialog && 'revoke' in dialog && (
                <RevokePolicy
                    endpoint={endpoint}
                    entity={entity}
                    row={dialog.revoke}
                    close={() => setDialog(null)}
                    finished={done}
                />
            )}
        </Panel>
    );
}
