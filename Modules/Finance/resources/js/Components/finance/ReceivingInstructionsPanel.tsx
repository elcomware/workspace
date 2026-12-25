import { Banknote, ChevronDown, ChevronUp, ShieldCheck, X } from 'lucide-react';
import { useEffect, useState, type FormEvent } from 'react';
import { Button } from '@/components/design-system/Button';
import { Combobox } from '@/components/design-system/Controls';
import { NativeModalFrame } from '@/components/design-system/NativeModalFrame';
import { Panel } from '@/components/design-system/Panel';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import '@Modules/Finance/resources/css/receiving-instructions.css';

type Method = 'bank' | 'mobile_money';
type Status = 'pending' | 'approved' | 'rejected' | 'revoked';
type Row = {
    id: number;
    version: number;
    method: Method;
    region: string;
    currency: string;
    payee: string;
    institution: string;
    maskedDestination: string;
    effectiveFrom: string;
    effectiveTo: string | null;
    status: Status;
    canReview: boolean;
    canRevoke: boolean;
};
type Workspace = {
    rows: Row[];
    next: number | null;
    currency: string;
    banks: { id: number; name: string; masked: string }[];
    regions: { code: string; name: string }[];
    reviewers: { id: number; name: string }[];
};
type Review = Row & {
    destination: string;
    routing: string | null;
    binding: string;
};

const METHODS = {
    bank: 'Bank transfer',
    mobile_money: 'Mobile money',
} as const;
const STATUSES = {
    pending: 'Awaiting review',
    approved: 'Approved',
    rejected: 'Rejected',
    revoked: 'Revoked',
} as const;

function requestHeaders() {
    const cookie = document.cookie
        .split('; ')
        .find((part) => part.startsWith('XSRF-TOKEN='));
    return {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-XSRF-TOKEN': decodeURIComponent(cookie?.slice(11) ?? ''),
    };
}
async function request<T>(
    url: string,
    signal?: AbortSignal,
    body?: object,
): Promise<T> {
    const response = await fetch(url, {
        method: body ? 'POST' : 'GET',
        headers: requestHeaders(),
        cache: 'no-store',
        signal,
        body: body ? JSON.stringify(body) : undefined,
    });
    if (!response.ok) {
        let message = '';
        if (response.status === 422) {
            const data = (await response.json()) as {
                errors?: Record<string, string[]>;
            };
            message = Object.values(data.errors ?? {})[0]?.[0] ?? '';
        }
        throw new Error(message);
    }
    return (await response.json()) as T;
}

export function ReceivingInstructionsPanel({
    base,
    entity,
}: {
    base: string;
    entity: number;
}) {
    const { t } = useT();
    const f = useFormat();
    const endpoint = base + '/receiving-instructions';
    const query = '?entity=' + entity;
    const [expanded, setExpanded] = useState(false);
    const [page, setPage] = useState<Workspace>();
    const [visited, setVisited] = useState<number[]>([0]);
    const [refresh, setRefresh] = useState(0);
    const [problem, setProblem] = useState(false);
    const [dialog, setDialog] = useState<
        'create' | { review: Row } | { revoke: Row }
    >();
    const before = visited[visited.length - 1] ?? 0;
    useEffect(() => {
        if (!expanded) return;
        const abort = new AbortController();
        setProblem(false);
        setPage(undefined);
        void request<Workspace>(
            endpoint + query + (before ? '&before=' + before : ''),
            abort.signal,
        )
            .then((result) => {
                if (!abort.signal.aborted) setPage(result);
            })
            .catch(() => {
                if (!abort.signal.aborted) setProblem(true);
            });
        return () => abort.abort();
    }, [endpoint, query, before, refresh, expanded]);

    function completed() {
        setDialog(undefined);
        setVisited([0]);
        setRefresh((value) => value + 1);
    }

    return (
        <Panel
            title={t('Receiving instructions')}
            description={t('Independent review before use.')}
            actions={
                <Button
                    aria-expanded={expanded}
                    onClick={() => setExpanded(!expanded)}
                    size="sm"
                >
                    {expanded ? (
                        <ChevronUp size={15} />
                    ) : (
                        <ChevronDown size={15} />
                    )}
                    {t(expanded ? 'Collapse' : 'Manage methods')}
                </Button>
            }
        >
            {expanded && (
                <div className="fw-form">
                    {problem ? (
                        <p role="alert" className="fw-notice" data-tone="bad">
                            {t('Receiving instructions could not load.')}{' '}
                            <Button
                                size="sm"
                                onClick={() => setRefresh((v) => v + 1)}
                            >
                                {t('Try again')}
                            </Button>
                        </p>
                    ) : !page ? (
                        <p className="fw-empty" role="status">
                            {t('Loading…')}
                        </p>
                    ) : (
                        <>
                            <div className="fw-actions">
                                <Button
                                    variant="primary"
                                    size="sm"
                                    disabled={
                                        !page.banks.length ||
                                        !page.reviewers.length ||
                                        !page.regions.length
                                    }
                                    onClick={() => setDialog('create')}
                                >
                                    <Banknote size={15} aria-hidden="true" />
                                    {t('New receiving method')}
                                </Button>
                                <small className="fw-empty">
                                    {page.currency}
                                </small>
                            </div>
                            {!page.banks.length && (
                                <p className="fw-notice" data-tone="warn">
                                    {t(
                                        'Set up a valid receiving ledger mapping first.',
                                    )}
                                </p>
                            )}
                            {!page.reviewers.length && (
                                <p className="fw-notice" data-tone="warn">
                                    {t(
                                        'An independent access manager is required.',
                                    )}
                                </p>
                            )}
                            {page.rows.length ? (
                                <ul className="fw-list receiving-list">
                                    {page.rows.map((row) => (
                                        <li key={row.id}>
                                            <div>
                                                <strong>
                                                    {t(METHODS[row.method])} ·{' '}
                                                    {row.region} ·{' '}
                                                    {row.currency}
                                                </strong>
                                                <small>
                                                    {row.institution} ·{' '}
                                                    {row.maskedDestination}
                                                </small>
                                                <small>
                                                    {t('Version')} {row.version}{' '}
                                                    ·{' '}
                                                    {f.date(row.effectiveFrom)}{' '}
                                                    –{' '}
                                                    {row.effectiveTo
                                                        ? f.date(
                                                              row.effectiveTo,
                                                          )
                                                        : t('No end date')}
                                                </small>
                                            </div>
                                            <span
                                                className="fw-chip"
                                                data-tone={
                                                    row.status === 'approved'
                                                        ? 'good'
                                                        : row.status ===
                                                            'pending'
                                                          ? 'warn'
                                                          : 'neutral'
                                                }
                                            >
                                                {t(STATUSES[row.status])}
                                            </span>
                                            {row.canReview && (
                                                <Button
                                                    size="sm"
                                                    onClick={() =>
                                                        setDialog({
                                                            review: row,
                                                        })
                                                    }
                                                >
                                                    {t('Review')}
                                                </Button>
                                            )}
                                            {row.canRevoke && (
                                                <Button
                                                    size="sm"
                                                    onClick={() =>
                                                        setDialog({
                                                            revoke: row,
                                                        })
                                                    }
                                                >
                                                    {t('Revoke')}
                                                </Button>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            ) : (
                                <p className="fw-empty">
                                    {t('No receiving instructions configured.')}
                                </p>
                            )}
                            {(visited.length > 1 || page.next !== null) && (
                                <div className="fw-actions">
                                    <Button
                                        size="sm"
                                        disabled={visited.length === 1}
                                        onClick={() =>
                                            setVisited((v) => v.slice(0, -1))
                                        }
                                    >
                                        {t('Previous')}
                                    </Button>
                                    <Button
                                        size="sm"
                                        disabled={page.next === null}
                                        onClick={() =>
                                            page.next !== null &&
                                            setVisited((v) => [
                                                ...v,
                                                page.next!,
                                            ])
                                        }
                                    >
                                        {t('Next')}
                                    </Button>
                                </div>
                            )}
                        </>
                    )}
                </div>
            )}
            {dialog === 'create' && page && (
                <ReceivingForm
                    endpoint={endpoint}
                    entity={entity}
                    page={page}
                    close={() => setDialog(undefined)}
                    completed={completed}
                />
            )}
            {dialog && dialog !== 'create' && 'review' in dialog && (
                <ReceivingReview
                    endpoint={endpoint}
                    entity={entity}
                    row={dialog.review}
                    close={() => setDialog(undefined)}
                    completed={completed}
                />
            )}
            {dialog && dialog !== 'create' && 'revoke' in dialog && (
                <ReceivingRevoke
                    endpoint={endpoint}
                    entity={entity}
                    row={dialog.revoke}
                    close={() => setDialog(undefined)}
                    completed={completed}
                />
            )}
        </Panel>
    );
}

function ReceivingForm({
    endpoint,
    entity,
    page,
    close,
    completed,
}: {
    endpoint: string;
    entity: number;
    page: Workspace;
    close: () => void;
    completed: () => void;
}) {
    const { t } = useT();
    const [method, setMethod] = useState<Method>('bank');
    const [region, setRegion] = useState('');
    const [latest, setLatest] = useState<number | null>();
    const [busy, setBusy] = useState(false);
    const [problem, setProblem] = useState('');
    const [dirty, setDirty] = useState(false);
    const [discard, setDiscard] = useState(false);
    useEffect(() => {
        setLatest(undefined);
        if (!region) return;
        const abort = new AbortController();
        const query = new URLSearchParams({
            entity: String(entity),
            method,
            region,
        });
        void request<{ latest: number | null }>(
            endpoint + '/latest?' + query,
            abort.signal,
        )
            .then((result) => {
                if (!abort.signal.aborted) {
                    setLatest(result.latest);
                    setProblem('');
                }
            })
            .catch(() => {
                if (!abort.signal.aborted)
                    setProblem(t('Receiving instructions could not load.'));
            });
        return () => abort.abort();
    }, [endpoint, method, region, entity, t]);

    async function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (busy || latest === undefined) return;
        setBusy(true);
        setProblem('');
        const data = Object.fromEntries(
            new FormData(event.currentTarget).entries(),
        );
        try {
            await request(endpoint, undefined, {
                ...data,
                entity,
                method,
                region,
                expected_latest: latest,
            });
            completed();
        } catch (error) {
            setProblem(
                error instanceof Error && error.message
                    ? error.message
                    : t('Receiving instructions could not be saved.'),
            );
        } finally {
            setBusy(false);
        }
    }

    const requestClose = () => {
        if (busy) return;
        if (dirty) setDiscard(true);
        else close();
    };
    return (
        <NativeModalFrame
            className="receiving-dialog"
            aria-label={t('New receiving method')}
            onRequestClose={requestClose}
        >
            <header className="receiving-head">
                <h2 className="ew-modal-title">
                    <Banknote size={18} aria-hidden="true" />
                    {t('New receiving method')}
                </h2>
                <Button
                    variant="icon"
                    size="sm"
                    aria-label={t('Close')}
                    onClick={requestClose}
                >
                    <X size={15} />
                </Button>
            </header>
            <form
                className="fw-form receiving-body"
                onSubmit={submit}
                onChange={() => setDirty(true)}
            >
                <label className="fw-field">
                    <span>{t('Receiving account')}</span>
                    <Combobox
                        name="bank_id"
                        onChange={() => setDirty(true)}
                        label={t('Receiving account')}
                        required
                        options={page.banks.map((bank) => ({
                            value: bank.id,
                            label: bank.name + ' · ' + bank.masked,
                        }))}
                    />
                </label>
                <div className="receiving-fields">
                    <label className="fw-field">
                        <span>{t('Payment method')}</span>
                        <Combobox
                            label={t('Payment method')}
                            value={method}
                            onChange={(value) => {
                                if (
                                    value === 'bank' ||
                                    value === 'mobile_money'
                                ) {
                                    setMethod(value);
                                    setDirty(true);
                                }
                            }}
                            options={Object.entries(METHODS).map(
                                ([value, label]) => ({
                                    value,
                                    label: t(label),
                                }),
                            )}
                        />
                    </label>
                    <label className="fw-field">
                        <span>{t('Region')}</span>
                        <Combobox
                            label={t('Region')}
                            required
                            value={region}
                            onChange={(value) => {
                                setRegion(value);
                                setDirty(true);
                            }}
                            options={page.regions.map((r) => ({
                                value: r.code,
                                label: r.name + ' · ' + r.code,
                            }))}
                        />
                    </label>
                </div>
                <label className="fw-field">
                    <span>{t('Beneficiary name')}</span>
                    <input
                        name="payee"
                        required
                        maxLength={100}
                        autoComplete="off"
                    />
                </label>
                <label className="fw-field">
                    <span>{t('Bank or provider')}</span>
                    <input
                        name="institution"
                        required
                        maxLength={100}
                        autoComplete="off"
                    />
                </label>
                <label className="fw-field">
                    <span>{t('Receiving identifier')}</span>
                    <input
                        name="destination"
                        required
                        maxLength={80}
                        autoComplete="off"
                        spellCheck={false}
                        type="text"
                    />
                    <small className="fw-empty">
                        {t(
                            'Account or wallet identifier only. Never enter passwords, PINs or access tokens.',
                        )}
                    </small>
                </label>
                {method === 'bank' && (
                    <label className="fw-field">
                        <span>{t('Routing code (optional)')}</span>
                        <input
                            name="routing"
                            maxLength={20}
                            autoComplete="off"
                            spellCheck={false}
                        />
                    </label>
                )}
                <div className="receiving-fields">
                    <label className="fw-field">
                        <span>{t('Effective from')}</span>
                        <input type="date" name="effective_from" required />
                    </label>
                    <label className="fw-field">
                        <span>{t('Effective to')}</span>
                        <input type="date" name="effective_to" />
                    </label>
                </div>
                <label className="fw-field">
                    <span>{t('Reviewer')}</span>
                    <Combobox
                        label={t('Reviewer')}
                        name="reviewer_id"
                        onChange={() => setDirty(true)}
                        required
                        options={page.reviewers.map((r) => ({
                            value: r.id,
                            label: r.name,
                        }))}
                    />
                </label>
                {problem && (
                    <p className="fw-notice" data-tone="bad" role="alert">
                        {problem}
                    </p>
                )}
                <footer className="receiving-footer">
                    {discard ? (
                        <>
                            <span role="status">
                                {t('Discard unsaved changes?')}
                            </span>
                            <Button onClick={() => setDiscard(false)}>
                                {t('Keep editing')}
                            </Button>
                            <Button variant="danger" onClick={close}>
                                {t('Discard changes')}
                            </Button>
                        </>
                    ) : (
                        <>
                            <Button disabled={busy} onClick={requestClose}>
                                {t('Cancel')}
                            </Button>
                            <Button
                                variant="primary"
                                type="submit"
                                loading={busy}
                                disabled={busy || latest === undefined}
                            >
                                {t('Request review')}
                            </Button>
                        </>
                    )}
                </footer>
            </form>
        </NativeModalFrame>
    );
}

function ReceivingReview({
    endpoint,
    entity,
    row,
    close,
    completed,
}: {
    endpoint: string;
    entity: number;
    row: Row;
    close: () => void;
    completed: () => void;
}) {
    const { t } = useT();
    const f = useFormat();
    const [review, setReview] = useState<Review>();
    const [problem, setProblem] = useState('');
    const [busy, setBusy] = useState(false);
    useEffect(() => {
        const abort = new AbortController();
        void request<Review>(
            endpoint + '/' + row.id + '/review?entity=' + entity,
            abort.signal,
        )
            .then((result) => {
                if (!abort.signal.aborted) setReview(result);
            })
            .catch(() => {
                if (!abort.signal.aborted)
                    setProblem(t('Receiving instructions could not load.'));
            });
        return () => abort.abort();
    }, [endpoint, entity, row.id, t]);

    async function decide(decision: 'approved' | 'rejected') {
        if (!review || busy) return;
        setBusy(true);
        setProblem('');
        try {
            await request(endpoint + '/' + row.id + '/decision', undefined, {
                entity,
                binding: review.binding,
                decision,
            });
            setReview(undefined);
            completed();
        } catch (error) {
            setProblem(
                error instanceof Error && error.message
                    ? error.message
                    : t('Receiving instructions could not be saved.'),
            );
        } finally {
            setBusy(false);
        }
    }

    return (
        <NativeModalFrame
            className="receiving-dialog"
            aria-label={t('Review receiving instructions')}
            onRequestClose={() => {
                if (!busy) close();
            }}
        >
            <header className="receiving-head">
                <h2 className="ew-modal-title">
                    <ShieldCheck size={18} aria-hidden="true" />
                    {t('Review receiving instructions')}
                </h2>
                <Button
                    variant="icon"
                    size="sm"
                    aria-label={t('Close')}
                    onClick={close}
                    disabled={busy}
                >
                    <X size={15} />
                </Button>
            </header>
            <div className="receiving-body fw-form">
                {review ? (
                    <>
                        <p className="fw-notice" data-tone="warn">
                            {t(
                                'Verify the beneficiary and destination against independent bank or wallet records before approving.',
                            )}
                        </p>
                        <dl className="receiving-review">
                            <dt>{t('Version')}</dt>
                            <dd>{row.version}</dd>
                            <dt>{t('Payment method')}</dt>
                            <dd>
                                {t(METHODS[row.method])} · {row.region} ·{' '}
                                {row.currency}
                            </dd>
                            <dt>{t('Beneficiary name')}</dt>
                            <dd>{review.payee}</dd>
                            <dt>{t('Bank or provider')}</dt>
                            <dd>{review.institution}</dd>
                            <dt>{t('Receiving identifier')}</dt>
                            <dd>{review.destination}</dd>
                            {review.routing && (
                                <>
                                    <dt>{t('Routing code (optional)')}</dt>
                                    <dd>{review.routing}</dd>
                                </>
                            )}
                            <dt>{t('Effective from')}</dt>
                            <dd>{f.date(row.effectiveFrom)}</dd>
                            <dt>{t('Effective to')}</dt>
                            <dd>
                                {row.effectiveTo
                                    ? f.date(row.effectiveTo)
                                    : t('No end date')}
                            </dd>
                        </dl>
                    </>
                ) : (
                    !problem && <p role="status">{t('Loading…')}</p>
                )}
                {problem && (
                    <p className="fw-notice" data-tone="bad" role="alert">
                        {problem}
                    </p>
                )}
            </div>
            <footer className="receiving-footer">
                <Button onClick={close} disabled={busy}>
                    {t('Cancel')}
                </Button>
                <Button
                    disabled={!review || busy}
                    onClick={() => void decide('rejected')}
                >
                    {t('Reject')}
                </Button>
                <Button
                    variant="primary"
                    loading={busy}
                    disabled={!review || busy}
                    onClick={() => void decide('approved')}
                >
                    {t('Approve')}
                </Button>
            </footer>
        </NativeModalFrame>
    );
}
function ReceivingRevoke({
    endpoint,
    entity,
    row,
    close,
    completed,
}: {
    endpoint: string;
    entity: number;
    row: Row;
    close: () => void;
    completed: () => void;
}) {
    const { t } = useT();
    const [busy, setBusy] = useState(false);
    const [problem, setProblem] = useState('');
    async function revoke() {
        setBusy(true);
        try {
            await request(endpoint + '/' + row.id + '/revoke', undefined, {
                entity,
            });
            completed();
        } catch (error) {
            setProblem(
                error instanceof Error && error.message
                    ? error.message
                    : t('Receiving instructions could not be saved.'),
            );
        } finally {
            setBusy(false);
        }
    }
    return (
        <NativeModalFrame
            className="receiving-dialog"
            aria-label={t('Revoke receiving method')}
            onRequestClose={() => {
                if (!busy) close();
            }}
        >
            <header className="receiving-head">
                <h2 className="ew-modal-title">
                    {t('Revoke receiving method')}
                </h2>
                <Button
                    variant="icon"
                    size="sm"
                    aria-label={t('Close')}
                    onClick={close}
                    disabled={busy}
                >
                    <X size={15} />
                </Button>
            </header>
            <div className="receiving-body fw-form">
                <strong>
                    {row.institution} · {row.maskedDestination}
                </strong>
                <p>
                    {t(
                        'Stop using this version. Its approval history is preserved.',
                    )}
                </p>
                {problem && (
                    <p className="fw-notice" data-tone="bad" role="alert">
                        {problem}
                    </p>
                )}
            </div>
            <footer className="receiving-footer">
                <Button
                    onClick={close}
                    disabled={busy}
                    data-dialog-initial-focus
                >
                    {t('Cancel')}
                </Button>
                <Button
                    variant="danger"
                    loading={busy}
                    disabled={busy}
                    onClick={() => void revoke()}
                >
                    {t('Revoke')}
                </Button>
            </footer>
        </NativeModalFrame>
    );
}
