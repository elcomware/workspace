import { useEffect, useState, type FormEvent, type ReactNode } from 'react';
import { CheckCircle2, Landmark, Plus, ShieldCheck, X } from 'lucide-react';
import { Button } from '@/components/design-system/Button';
import { Combobox } from '@/components/design-system/Controls';
import { DateField } from '@/components/design-system/DateField';
import { NativeModalFrame } from '@/components/design-system/NativeModalFrame';
import { Panel } from '@/components/design-system/Panel';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import '@Modules/Finance/resources/css/receiving-instructions.css';
import '@Modules/Finance/resources/css/provider-clearing.css';

type Account = { id: number; code: string; name: string };
type Reviewer = { id: number; name: string };
type Mode = 'sandbox' | 'live';
type Status = 'pending' | 'approved' | 'rejected' | 'revoked';
type Row = {
    id: number;
    version: number;
    provider: string;
    merchantMasked: string;
    mode: Mode;
    currency: string;
    clearing: Account | null;
    receivable: Account | null;
    effectiveFrom: string;
    effectiveTo: string | null;
    status: Status;
    authorName: string;
    reviewerName: string;
    decidedAt: string | null;
    revokedAt: string | null;
    canReview: boolean;
    canRevoke: boolean;
};
type Workspace = {
    rows: Row[];
    next: number | null;
    contextAvailable: boolean;
    currency: string;
};
type Context = {
    provider: string;
    merchantMasked: string;
    mode: Mode;
    currency: string;
    fingerprint: string;
};
type Options = {
    context: Context | null;
    latest: number | null;
    pending: boolean;
    clearingAccounts: Account[];
    receivable: Account | null;
    reviewers: Reviewer[];
};
type Review = { row: Row; binding: string };
const statusText = {
    pending: 'Awaiting review',
    approved: 'Approved',
    rejected: 'Rejected',
    revoked: 'Revoked',
} as const;
const modeText = { sandbox: 'Sandbox', live: 'Live' } as const;
const accountText = (a: Account | null) => (a ? `${a.code} · ${a.name}` : '—');
const providerText = (p: string) => (p === 'paydunya' ? 'PayDunya' : p);

async function request<T>(
    url: string,
    signal?: AbortSignal,
    body?: object,
): Promise<T> {
    const token = document.cookie
        .split('; ')
        .find((part) => part.startsWith('XSRF-TOKEN='));
    const response = await fetch(url, {
        method: body ? 'POST' : 'GET',
        signal,
        cache: 'no-store',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-XSRF-TOKEN': decodeURIComponent(token?.slice(11) ?? ''),
        },
        body: body ? JSON.stringify(body) : undefined,
    });
    if (!response.ok) {
        let message = '';
        if (response.status === 422) {
            const payload = (await response.json()) as {
                errors?: Record<string, string[]>;
            };
            message = Object.values(payload.errors ?? {})[0]?.[0] ?? '';
        }
        throw new Error(message);
    }
    return (await response.json()) as T;
}
function Dialog({
    title,
    close,
    children,
    busy,
}: {
    title: string;
    close: () => void;
    children: ReactNode;
    busy: boolean;
}) {
    const { t } = useT();
    return (
        <NativeModalFrame
            className="receiving-dialog"
            aria-label={title}
            onRequestClose={() => {
                if (!busy) close();
            }}
        >
            <header className="receiving-head">
                <h2 className="ew-modal-title">
                    <ShieldCheck size={18} aria-hidden="true" />
                    {title}
                </h2>
                <Button
                    variant="icon"
                    size="sm"
                    disabled={busy}
                    aria-label={t('Close')}
                    onClick={close}
                >
                    <X size={15} />
                </Button>
            </header>
            {children}
        </NativeModalFrame>
    );
}
function PolicyFacts({ row }: { row: Row }) {
    const { t } = useT();
    const f = useFormat();
    return (
        <dl className="receiving-review">
            <dt>{t('Payment provider')}</dt>
            <dd>
                {providerText(row.provider)} · {row.merchantMasked}
            </dd>
            <dt>{t('Mode')}</dt>
            <dd>
                {t(modeText[row.mode])} · {row.currency}
            </dd>
            <dt>{t('Clearing account')}</dt>
            <dd>{accountText(row.clearing)}</dd>
            <dt>{t('Receivable account')}</dt>
            <dd>{accountText(row.receivable)}</dd>
            <dt>{t('Requested by')}</dt>
            <dd>{row.authorName || '—'}</dd>
            <dt>{t('Independent reviewer')}</dt>
            <dd>{row.reviewerName || '—'}</dd>
            <dt>{t('Effective from')}</dt>
            <dd>{f.date(row.effectiveFrom)}</dd>
            <dt>{t('Effective to')}</dt>
            <dd>
                {row.effectiveTo ? f.date(row.effectiveTo) : t('No end date')}
            </dd>
        </dl>
    );
}
export function ProviderClearingPanel({
    base,
    entity,
    today,
}: {
    base: string;
    entity: number;
    today: string;
}) {
    const { t } = useT();
    const f = useFormat();
    const endpoint = base + '/provider-clearing';
    const [page, setPage] = useState<Workspace>();
    const [visited, setVisited] = useState([0]);
    const [refresh, setRefresh] = useState(0);
    const [problem, setProblem] = useState(false);
    const [dialog, setDialog] = useState<
        'create' | { review: Row } | { revoke: Row }
    >();
    const before = visited[visited.length - 1] ?? 0;
    useEffect(() => {
        const abort = new AbortController();
        setPage(undefined);
        setProblem(false);
        void request<Workspace>(
            `${endpoint}?entity=${entity}${before ? '&before=' + before : ''}`,
            abort.signal,
        )
            .then((value) => {
                if (!abort.signal.aborted) setPage(value);
            })
            .catch(() => {
                if (!abort.signal.aborted) setProblem(true);
            });
        return () => abort.abort();
    }, [endpoint, entity, before, refresh]);
    const done = () => {
        setDialog(undefined);
        setVisited([0]);
        setRefresh((v) => v + 1);
    };
    return (
        <Panel
            title={
                <span className="fw-actions">
                    <Landmark size={18} aria-hidden="true" />
                    {t('Clearing policies')}
                </span>
            }
            description={t(
                'Review how provider funds will be classified before payouts.',
            )}
            actions={
                <Button
                    variant="primary"
                    size="sm"
                    disabled={!page?.contextAvailable}
                    onClick={() => setDialog('create')}
                >
                    <Plus size={16} />
                    {t('New clearing policy')}
                </Button>
            }
        >
            <div className="fw-form">
                {problem ? (
                    <p role="alert" className="fw-notice" data-tone="bad">
                        {t('Clearing policies could not load.')}{' '}
                        <Button
                            size="sm"
                            onClick={() => setRefresh((v) => v + 1)}
                        >
                            {t('Try again')}
                        </Button>
                    </p>
                ) : !page ? (
                    <p role="status" className="fw-empty">
                        {t('Loading…')}
                    </p>
                ) : (
                    <>
                        <div className="fw-actions">
                            <span
                                className="fw-chip"
                                data-tone={
                                    page.contextAvailable ? 'good' : 'warn'
                                }
                            >
                                {t(
                                    page.contextAvailable
                                        ? 'Provider identity configured'
                                        : 'Provider identity not configured',
                                )}
                            </span>
                            <span>{page.currency}</span>
                        </div>
                        {!page.contextAvailable && (
                            <p className="fw-notice" data-tone="warn">
                                {t(
                                    'Configure the provider identity before requesting a clearing policy.',
                                )}
                            </p>
                        )}
                        {page.rows.length ? (
                            <ul className="fw-list provider-clearing-list">
                                {page.rows.map((row) => (
                                    <li key={row.id}>
                                        <div>
                                            <strong>
                                                {providerText(row.provider)} ·{' '}
                                                {row.merchantMasked}
                                            </strong>
                                            <p>
                                                {t(modeText[row.mode])} ·{' '}
                                                {row.currency} · {t('Version')}{' '}
                                                {row.version}
                                            </p>
                                        </div>
                                        <div>
                                            <p>
                                                {t('Clearing account')}:{' '}
                                                {accountText(row.clearing)}
                                            </p>
                                            <p>
                                                {t('Receivable account')}:{' '}
                                                {accountText(row.receivable)}
                                            </p>
                                        </div>
                                        <div>
                                            <small>
                                                {t('Independent reviewer')}:{' '}
                                                {row.reviewerName || '—'}
                                            </small>
                                            <small>
                                                {f.date(row.effectiveFrom)} –{' '}
                                                {row.effectiveTo
                                                    ? f.date(row.effectiveTo)
                                                    : t('No end date')}
                                            </small>
                                        </div>
                                        <div className="fw-actions">
                                            <span
                                                className="fw-chip"
                                                data-tone={
                                                    row.status === 'approved'
                                                        ? 'good'
                                                        : row.status ===
                                                            'pending'
                                                          ? 'warn'
                                                          : 'bad'
                                                }
                                            >
                                                {t(statusText[row.status])}
                                            </span>
                                            {(row.revokedAt ||
                                                row.decidedAt) && (
                                                <small>
                                                    {f.dateTime(
                                                        row.revokedAt ??
                                                            row.decidedAt ??
                                                            '',
                                                    )}
                                                </small>
                                            )}
                                            {row.canReview && (
                                                <Button
                                                    variant="primary"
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
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        ) : (
                            <p className="fw-empty">
                                {t('No clearing policies configured.')}
                            </p>
                        )}
                        {(visited.length > 1 || page.next) && (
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
                                    onClick={() => {
                                        if (page.next !== null)
                                            setVisited((v) => [
                                                ...v,
                                                page.next!,
                                            ]);
                                    }}
                                >
                                    {t('Next')}
                                </Button>
                            </div>
                        )}
                    </>
                )}
                <p className="fw-empty">
                    {t(
                        'Policy approval does not enable payment collection or post transactions.',
                    )}
                </p>
            </div>
            {dialog === 'create' && (
                <CreatePolicy
                    endpoint={endpoint}
                    entity={entity}
                    today={today}
                    close={() => setDialog(undefined)}
                    done={done}
                />
            )}
            {dialog && dialog !== 'create' && 'review' in dialog && (
                <ReviewPolicy
                    endpoint={endpoint}
                    entity={entity}
                    row={dialog.review}
                    close={() => setDialog(undefined)}
                    done={done}
                />
            )}
            {dialog && dialog !== 'create' && 'revoke' in dialog && (
                <RevokePolicy
                    endpoint={endpoint}
                    entity={entity}
                    row={dialog.revoke}
                    close={() => setDialog(undefined)}
                    done={done}
                />
            )}
        </Panel>
    );
}
function CreatePolicy({
    endpoint,
    entity,
    today,
    close,
    done,
}: {
    endpoint: string;
    entity: number;
    today: string;
    close: () => void;
    done: () => void;
}) {
    const { t } = useT();
    const [options, setOptions] = useState<Options>();
    const [initial, setInitial] = useState<Options>();
    const [accountSearch, setAccountSearch] = useState('');
    const [reviewerSearch, setReviewerSearch] = useState('');
    const [account, setAccount] = useState<Account>();
    const [reviewer, setReviewer] = useState<Reviewer>();
    const [from, setFrom] = useState(today);
    const [to, setTo] = useState('');
    const [searching, setSearching] = useState(true);
    const [busy, setBusy] = useState(false);
    const [problem, setProblem] = useState('');
    const [discard, setDiscard] = useState(false);
    useEffect(() => {
        const abort = new AbortController();
        setSearching(true);
        const timer = setTimeout(() => {
            const query = new URLSearchParams({
                entity: String(entity),
                account_search: accountSearch,
                reviewer_search: reviewerSearch,
            });
            void request<Options>(endpoint + '/options?' + query, abort.signal)
                .then((value) => {
                    if (abort.signal.aborted) return;
                    setOptions(value);
                    setInitial((old) => old ?? value);
                    setSearching(false);
                })
                .catch(() => {
                    if (!abort.signal.aborted) {
                        setSearching(false);
                        setProblem(t('Clearing policies could not load.'));
                    }
                });
        }, 150);
        return () => {
            clearTimeout(timer);
            abort.abort();
        };
    }, [endpoint, entity, accountSearch, reviewerSearch, t]);
    const stale =
        !!initial &&
        !!options &&
        (initial.context?.fingerprint !== options.context?.fingerprint ||
            initial.latest !== options.latest);
    const context = initial?.context;
    const receivable = initial?.receivable;
    const dirty = !!account || !!reviewer || from !== today || !!to;
    const requestClose = () => {
        if (busy) return;
        if (dirty) setDiscard(true);
        else close();
    };
    const accounts = [...(options?.clearingAccounts ?? [])];
    if (account && !accounts.some((a) => a.id === account.id))
        accounts.push(account);
    const reviewers = [...(options?.reviewers ?? [])];
    if (reviewer && !reviewers.some((r) => r.id === reviewer.id))
        reviewers.push(reviewer);
    async function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (
            !context ||
            !receivable ||
            !account ||
            !reviewer ||
            !initial ||
            stale ||
            searching ||
            busy ||
            initial.pending
        )
            return;
        setBusy(true);
        setProblem('');
        try {
            await request(endpoint, undefined, {
                entity,
                clearing_account_id: account.id,
                receivable_account_id: receivable.id,
                reviewer_id: reviewer.id,
                effective_from: from,
                effective_to: to || null,
                expected_latest: initial.latest,
                context_fingerprint: context.fingerprint,
            });
            done();
        } catch (error) {
            setProblem(
                error instanceof Error && error.message
                    ? error.message
                    : t('Clearing policy could not be saved.'),
            );
        } finally {
            setBusy(false);
        }
    }
    return (
        <Dialog
            title={t('New clearing policy')}
            close={requestClose}
            busy={busy}
        >
            <form className="fw-form receiving-body" onSubmit={submit}>
                {discard ? (
                    <>
                        <p className="fw-notice">
                            {t('Discard unsaved changes?')}
                        </p>
                        <div className="receiving-footer">
                            <Button onClick={() => setDiscard(false)}>
                                {t('Keep editing')}
                            </Button>
                            <Button variant="danger" onClick={close}>
                                {t('Discard')}
                            </Button>
                        </div>
                    </>
                ) : (
                    <>
                        {!initial && <p role="status">{t('Loading…')}</p>}
                        {context && (
                            <dl className="receiving-review">
                                <dt>{t('Payment provider')}</dt>
                                <dd>
                                    {providerText(context.provider)} ·{' '}
                                    {context.merchantMasked}
                                </dd>
                                <dt>{t('Mode')}</dt>
                                <dd>
                                    {t(modeText[context.mode])} ·{' '}
                                    {context.currency}
                                </dd>
                                <dt>{t('Receivable account')}</dt>
                                <dd>{accountText(receivable ?? null)}</dd>
                            </dl>
                        )}
                        {initial && !context && (
                            <p className="fw-notice" data-tone="warn">
                                {t(
                                    'Configure the provider identity before requesting a clearing policy.',
                                )}
                            </p>
                        )}
                        {initial?.pending && (
                            <p className="fw-notice" data-tone="warn">
                                {t(
                                    'The current policy version is awaiting review.',
                                )}
                            </p>
                        )}
                        {stale && (
                            <p
                                role="alert"
                                className="fw-notice"
                                data-tone="warn"
                            >
                                {t(
                                    'The configured payment identity has changed. Open a new review request.',
                                )}
                            </p>
                        )}
                        {context && (
                            <>
                                <label className="fw-field">
                                    <span>{t('Clearing account')}</span>
                                    <Combobox
                                        label={t('Clearing account')}
                                        value={account?.id ?? ''}
                                        required
                                        disabled={busy || !!initial?.pending}
                                        options={accounts.map((a) => ({
                                            value: a.id,
                                            label: accountText(a),
                                        }))}
                                        onChange={(v) =>
                                            setAccount(
                                                accounts.find(
                                                    (a) => a.id === Number(v),
                                                ),
                                            )
                                        }
                                        remote={{
                                            onSearch: setAccountSearch,
                                            pending: searching,
                                            emptyText: t(
                                                'No eligible clearing accounts.',
                                            ),
                                        }}
                                    />
                                </label>
                                {initial && !receivable && (
                                    <p className="fw-notice" data-tone="warn">
                                        {t(
                                            'Set up an eligible receivable account first.',
                                        )}
                                    </p>
                                )}
                                <div className="receiving-fields">
                                    <label className="fw-field">
                                        <span>{t('Effective from')}</span>
                                        <DateField
                                            required
                                            label={t('Effective from')}
                                            value={from}
                                            onChange={setFrom}
                                            disabled={busy}
                                        />
                                    </label>
                                    <label className="fw-field">
                                        <span>{t('Effective to')}</span>
                                        <DateField
                                            label={t('Effective to')}
                                            value={to}
                                            onChange={setTo}
                                            disabled={busy}
                                        />
                                    </label>
                                </div>
                                <label className="fw-field">
                                    <span>{t('Independent reviewer')}</span>
                                    <Combobox
                                        required
                                        label={t('Independent reviewer')}
                                        value={reviewer?.id ?? ''}
                                        options={reviewers.map((r) => ({
                                            value: r.id,
                                            label: r.name,
                                        }))}
                                        disabled={busy || !!initial?.pending}
                                        onChange={(v) =>
                                            setReviewer(
                                                reviewers.find(
                                                    (r) => r.id === Number(v),
                                                ),
                                            )
                                        }
                                        remote={{
                                            onSearch: setReviewerSearch,
                                            pending: searching,
                                            emptyText: t(
                                                'An independent access manager is required.',
                                            ),
                                        }}
                                    />
                                </label>
                            </>
                        )}
                        {problem && (
                            <p
                                className="fw-notice"
                                data-tone="bad"
                                role="alert"
                            >
                                {problem}
                            </p>
                        )}
                        <p className="fw-empty">
                            {t(
                                'Policy approval does not enable payment collection or post transactions.',
                            )}
                        </p>
                        <footer className="receiving-footer">
                            <Button disabled={busy} onClick={requestClose}>
                                {t('Cancel')}
                            </Button>
                            <Button
                                type="submit"
                                variant="primary"
                                loading={busy}
                                disabled={
                                    !context ||
                                    !receivable ||
                                    !account ||
                                    !reviewer ||
                                    !from ||
                                    !!initial?.pending ||
                                    stale ||
                                    searching
                                }
                            >
                                {t('Submit for review')}
                            </Button>
                        </footer>
                    </>
                )}
            </form>
        </Dialog>
    );
}
function ReviewPolicy({
    endpoint,
    entity,
    row,
    close,
    done,
}: {
    endpoint: string;
    entity: number;
    row: Row;
    close: () => void;
    done: () => void;
}) {
    const { t } = useT();
    const [review, setReview] = useState<Review>();
    const [problem, setProblem] = useState('');
    const [busy, setBusy] = useState(false);
    useEffect(() => {
        const abort = new AbortController();
        void request<Review>(
            `${endpoint}/${row.id}/review?entity=${entity}`,
            abort.signal,
        )
            .then((v) => {
                if (!abort.signal.aborted) setReview(v);
            })
            .catch(() => {
                if (!abort.signal.aborted)
                    setProblem(t('Clearing policies could not load.'));
            });
        return () => abort.abort();
    }, [endpoint, entity, row.id, t]);
    async function decide(decision: 'approved' | 'rejected') {
        if (!review || busy) return;
        setBusy(true);
        setProblem('');
        try {
            await request(`${endpoint}/${row.id}/decide`, undefined, {
                entity,
                binding: review.binding,
                decision,
            });
            done();
        } catch (error) {
            setProblem(
                error instanceof Error && error.message
                    ? error.message
                    : t('Clearing policy could not be saved.'),
            );
        } finally {
            setBusy(false);
        }
    }
    return (
        <Dialog title={t('Review clearing policy')} close={close} busy={busy}>
            <div className="fw-form receiving-body">
                {review ? (
                    <>
                        <PolicyFacts row={review.row} />
                        <p className="fw-notice">
                            {t(
                                'Approval permanently classifies the clearing ledger account. It does not move funds.',
                            )}
                        </p>
                    </>
                ) : (
                    !problem && <p role="status">{t('Loading…')}</p>
                )}
                {problem && (
                    <p className="fw-notice" data-tone="bad" role="alert">
                        {problem}
                    </p>
                )}
                <footer className="receiving-footer">
                    <Button
                        data-dialog-initial-focus
                        disabled={busy}
                        onClick={close}
                    >
                        {t('Cancel')}
                    </Button>
                    <Button
                        variant="danger"
                        disabled={!review || busy}
                        onClick={() => void decide('rejected')}
                    >
                        {t('Reject')}
                    </Button>
                    <Button
                        variant="primary"
                        loading={busy}
                        disabled={!review}
                        onClick={() => void decide('approved')}
                    >
                        <CheckCircle2 size={15} />
                        {t('Approve')}
                    </Button>
                </footer>
            </div>
        </Dialog>
    );
}
function RevokePolicy({
    endpoint,
    entity,
    row,
    close,
    done,
}: {
    endpoint: string;
    entity: number;
    row: Row;
    close: () => void;
    done: () => void;
}) {
    const { t } = useT();
    const [busy, setBusy] = useState(false);
    const [problem, setProblem] = useState('');
    async function revoke() {
        setBusy(true);
        try {
            await request(`${endpoint}/${row.id}/revoke`, undefined, {
                entity,
            });
            done();
        } catch (error) {
            setProblem(
                error instanceof Error && error.message
                    ? error.message
                    : t('Clearing policy could not be saved.'),
            );
        } finally {
            setBusy(false);
        }
    }
    return (
        <Dialog title={t('Revoke clearing policy')} close={close} busy={busy}>
            <div className="fw-form receiving-body">
                <PolicyFacts row={row} />
                <p className="fw-notice" data-tone="warn">
                    {t(
                        'Revocation prevents future use of this policy but retains the historical ledger classification.',
                    )}
                </p>
                {problem && (
                    <p role="alert" className="fw-notice" data-tone="bad">
                        {problem}
                    </p>
                )}
                <footer className="receiving-footer">
                    <Button
                        data-dialog-initial-focus
                        disabled={busy}
                        onClick={close}
                    >
                        {t('Cancel')}
                    </Button>
                    <Button
                        variant="danger"
                        loading={busy}
                        onClick={() => void revoke()}
                    >
                        {t('Revoke')}
                    </Button>
                </footer>
            </div>
        </Dialog>
    );
}
