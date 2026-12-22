import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { X } from 'lucide-react';
import { useEffect, useId, useRef, useState, type FormEvent } from 'react';
import { createPortal } from 'react-dom';
import { Button } from './Button';
import { StatusChip } from './Controls';
import { HelpTip } from './HelpTip';
import './financial-configuration-review.css';

type Basis =
    | 'exclusive_net'
    | 'fixed_amount'
    | 'contractual_base'
    | 'employment_relationship';
type Rounding = 'none' | 'toward_zero' | 'half_up' | 'half_even';
type Decision = 'approved' | 'rejected';
type ReviewState = 'pending' | Decision | 'stale' | 'unavailable';
type Tax = {
    treatment: 'taxable' | 'zero_rated' | 'exempt' | 'out_of_scope';
    rate: string;
};
type Payroll = {
    code: string;
    label: string;
    method: 'fixed' | 'percent_of_base';
    value: string;
    currency: string;
};
type Employer = {
    contractId: string;
    starts: string;
    ends: string;
    currency: string;
};
type Version = {
    id: number;
    sourceReference: string;
    effectiveFrom: string;
    effectiveTo: string | null;
    parameters: Tax | Payroll | Employer;
};
type Snapshot = {
    entity: { country: string; currency: string; packCode: string };
    version: Version;
    assessment: {
        assessment_date: string;
        source_revision: string;
        basis: Basis;
        rounding_mode: Rounding;
        rounding_scale: number | null;
    };
};
type Review = {
    state: ReviewState;
    decidedAt: string | null;
    fingerprint: string;
    canDecide: boolean;
    snapshot: Snapshot;
};
type Result = {
    entityId: number;
    versionId: number;
    canRequest: boolean;
    eligibleReviewers: { id: number; name: string }[];
    productionEstimateEnabled: false;
    review: Review | null;
};

type Payload = Record<string, number | string | null>;
class RequestError extends Error {
    constructor(
        readonly status: number,
        message = '',
    ) {
        super(message);
    }
}

async function request(
    endpoint: string,
    options: { signal: AbortSignal } | { payload: Payload },
): Promise<Result> {
    const write = 'payload' in options;
    const token = write
        ? document.cookie
              .split('; ')
              .find((item) => item.startsWith('XSRF-TOKEN='))
        : undefined;
    const response = await fetch(endpoint, {
        method: write ? 'POST' : 'GET',
        signal: write ? undefined : options.signal,
        headers: {
            Accept: 'application/json',
            ...(write
                ? {
                      'Content-Type': 'application/json',
                      'X-XSRF-TOKEN': decodeURIComponent(
                          token?.slice(11) ?? '',
                      ),
                  }
                : {}),
        },
        body: write ? JSON.stringify(options.payload) : undefined,
        cache: 'no-store',
    });
    if (!response.ok) {
        if (response.status === 422) {
            const body = (await response.json()) as {
                errors?: Record<string, string[]>;
            };
            throw new RequestError(
                422,
                Object.values(body.errors ?? {}).flat()[0],
            );
        }
        throw new RequestError(response.status);
    }
    return (await response.json()) as Result;
}

export function FinancialConfigurationReview({
    endpoint,
    entity,
    today,
    version,
    versionId,
    close,
}: {
    endpoint: string;
    entity: { id: number; name: string; currency: string };
    today: string;
    close: () => void;
    version?: Version;
    versionId: number;
}) {
    const { t } = useT();
    const f = useFormat();
    const exactVersion = versionId;
    const hasVersion = version !== undefined;
    const title = useId();
    const dialog = useRef<HTMLDialogElement>(null);
    const [data, setData] = useState<Result>();
    const [loading, setLoading] = useState(true);
    const [busy, setBusy] = useState(false);
    const [needsRefresh, setNeedsRefresh] = useState(false);
    const [retry, setRetry] = useState(0);
    const [error, setError] = useState('');
    const [date, setDate] = useState(
        version &&
            today >= version.effectiveFrom &&
            (!version.effectiveTo || today <= version.effectiveTo)
            ? today
            : '',
    );
    const [edition, setEdition] = useState('');
    const [reviewer, setReviewer] = useState('');
    const [rounding, setRounding] = useState<Rounding | ''>('');
    const [scale, setScale] = useState('');
    const [confirm, setConfirm] = useState<Decision>();
    const review = data?.review;

    function validate(result: Result) {
        return (
            result.versionId === exactVersion &&
            result.entityId === entity.id &&
            Array.isArray(result.eligibleReviewers)
        );
    }

    useEffect(() => {
        const element = dialog.current;
        element?.showModal();
        return () => element?.close();
    }, []);

    useEffect(() => {
        const controller = new AbortController();
        void request(`${endpoint}?entity=${entity.id}`, {
            signal: controller.signal,
        })
            .then((result) => {
                if (controller.signal.aborted) return;
                if (
                    result.versionId !== exactVersion ||
                    (!hasVersion && !result.review) ||
                    result.entityId !== entity.id ||
                    !Array.isArray(result.eligibleReviewers)
                )
                    throw new RequestError(404);
                setData(result);
                setNeedsRefresh(false);
            })
            .catch((failure: unknown) => {
                if (controller.signal.aborted) return;
                setData(undefined);
                setError(
                    failure instanceof RequestError &&
                        [403, 404].includes(failure.status)
                        ? 'This configuration review is unavailable.'
                        : 'Could not load the configuration review.',
                );
            })
            .finally(() => {
                if (!controller.signal.aborted) setLoading(false);
            });
        return () => controller.abort();
    }, [endpoint, entity.id, retry, exactVersion, hasVersion]);

    const treatmentNames = {
        taxable: t('Taxable'),
        zero_rated: t('Zero-rated'),
        exempt: t('Exempt'),
        out_of_scope: t('Out of scope'),
    };
    const bases: Record<Basis, string> = {
        exclusive_net: t('Net amount before tax'),
        fixed_amount: t('Fixed amount'),
        contractual_base: t('Contractual base amount'),
        employment_relationship: t('Employment relationship'),
    };
    const roundingNames: Record<Rounding, string> = {
        none: t('No rounding'),
        toward_zero: t('Round toward zero'),
        half_up: t('Round half up'),
        half_even: t('Round ties to even'),
    };
    const stateNames: Record<ReviewState, string> = {
        pending: t('Review pending'),
        approved: t('Review approved'),
        rejected: t('Review rejected'),
        stale: t('Review out of date'),
        unavailable: t('Review unavailable'),
    };
    const basis: Basis =
        !version || 'treatment' in version.parameters
            ? 'exclusive_net'
            : 'contractId' in version.parameters
              ? 'employment_relationship'
              : version.parameters.method === 'fixed'
                ? 'fixed_amount'
                : 'contractual_base';
    const displayed = review?.snapshot.version ?? version;
    const parameters = displayed?.parameters;
    const employer =
        parameters && 'contractId' in parameters ? parameters : null;
    const requestedRounding =
        basis === 'employment_relationship' ? 'none' : rounding;
    const value = !parameters
        ? ''
        : 'treatment' in parameters
          ? f.decimal(parameters.rate) + ' %'
          : 'contractId' in parameters
            ? '#' + parameters.contractId
            : f.decimal(parameters.value) +
              ' ' +
              (parameters.method === 'fixed' ? parameters.currency : '%');
    const name = !parameters
        ? ''
        : 'treatment' in parameters
          ? treatmentNames[parameters.treatment]
          : 'contractId' in parameters
            ? t('Estimate employer')
            : `${parameters.label} · ${parameters.code}`;

    async function save(decision?: Decision) {
        if (busy || loading || needsRefresh || !data) return;
        if (
            decision
                ? !review?.canDecide || review.state !== 'pending'
                : !data.canRequest ||
                  !data.eligibleReviewers.some(
                      (option) => String(option.id) === reviewer,
                  ) ||
                  !requestedRounding ||
                  (requestedRounding !== 'none' && scale === '')
        )
            return;
        setBusy(true);
        setError('');
        try {
            const result = await request(
                decision ? endpoint + '/decision' : endpoint,
                {
                    payload:
                        decision && review
                            ? {
                                  entity: entity.id,
                                  fingerprint: review.fingerprint,
                                  decision,
                              }
                            : {
                                  entity: entity.id,
                                  reviewer_id: Number(reviewer),
                                  assessment_date: date,
                                  source_revision: edition.trim(),
                                  basis,
                                  rounding_mode: requestedRounding,
                                  rounding_scale:
                                      requestedRounding === 'none'
                                          ? null
                                          : Number(scale),
                              },
                },
            );
            if (!validate(result)) throw new RequestError(404);
            setData(result);
            setConfirm(undefined);
        } catch (failure) {
            if (failure instanceof RequestError && failure.status === 422) {
                setError(
                    failure.message ||
                        'Could not record the configuration review.',
                );
                if (decision) setNeedsRefresh(true);
            } else {
                setNeedsRefresh(true);
                if (
                    failure instanceof RequestError &&
                    [403, 404].includes(failure.status)
                ) {
                    setData(undefined);
                    setError('This configuration review is unavailable.');
                } else {
                    setError(
                        'Could not confirm the change. Refresh before trying again.',
                    );
                }
            }
        } finally {
            setBusy(false);
        }
    }

    function submit(event: FormEvent) {
        event.preventDefault();
        void save();
    }
    function refresh() {
        setError('');
        setConfirm(undefined);
        setLoading(true);
        setRetry((value) => value + 1);
    }

    return createPortal(
        <dialog
            className="financial-review-dialog"
            ref={dialog}
            aria-labelledby={title}
            onCancel={(event) => {
                event.preventDefault();
                if (!busy) close();
            }}
        >
            <header className="financial-review-head">
                <div>
                    <h2 id={title}>
                        {employer
                            ? t('Employer review')
                            : t('Configuration review')}
                    </h2>
                    <p>
                        {entity.name} ·{' '}
                        {t('Version :version', { version: exactVersion })}{' '}
                        <HelpTip label={t('Review scope')}>
                            {t(
                                'The decision applies only to this version and the inputs shown.',
                            )}
                        </HelpTip>
                    </p>
                </div>
                <Button
                    size="sm"
                    variant="icon"
                    disabled={busy}
                    aria-label={t('Close')}
                    onClick={close}
                >
                    <X size={16} aria-hidden="true" />
                </Button>
            </header>
            {loading && (
                <p role="status">{t('Loading configuration review…')}</p>
            )}
            {error && (
                <p role="alert" className="financial-review-error">
                    {t(error)}
                </p>
            )}
            {error && !loading && (needsRefresh || !data) && (
                <div>
                    <Button size="sm" onClick={refresh}>
                        {t('Refresh')}
                    </Button>
                </div>
            )}
            {data && displayed && (
                <section className="financial-review-record">
                    <div className="financial-review-row">
                        <h3>
                            {review
                                ? t('Reviewed configuration')
                                : t('Configuration version')}
                        </h3>
                        <StatusChip
                            value={
                                review
                                    ? stateNames[review.state]
                                    : t('Not reviewed')
                            }
                        />
                    </div>
                    <dl className="financial-review-facts">
                        <div>
                            <dt>
                                {t(employer ? 'Configuration' : 'Parameter')}
                            </dt>
                            <dd>{name}</dd>
                        </div>
                        <div>
                            <dt>
                                {t(
                                    employer
                                        ? 'Employment contract'
                                        : 'Configured value',
                                )}
                            </dt>
                            <dd>{value}</dd>
                        </div>
                        <div>
                            <dt>{t('Currency')}</dt>
                            <dd>
                                {review?.snapshot.entity.currency ??
                                    entity.currency}
                            </dd>
                        </div>
                        <div>
                            <dt>{t('Effective from')}</dt>
                            <dd>{f.date(displayed.effectiveFrom)}</dd>
                        </div>
                        {displayed.effectiveTo && (
                            <div>
                                <dt>{t('Effective to')}</dt>
                                <dd>{f.date(displayed.effectiveTo)}</dd>
                            </div>
                        )}
                        {employer ? (
                            employer.starts && (
                                <div className="financial-review-wide">
                                    <dt>{t('Contract dates')}</dt>
                                    <dd>
                                        {f.date(employer.starts)}
                                        {employer.ends
                                            ? ' – ' + f.date(employer.ends)
                                            : ''}
                                    </dd>
                                </div>
                            )
                        ) : (
                            <div className="financial-review-wide">
                                <dt>{t('Source reference')}</dt>
                                <dd>{displayed.sourceReference}</dd>
                            </div>
                        )}
                        {review && (
                            <>
                                <div>
                                    <dt>{t('Assessment date')}</dt>
                                    <dd>
                                        {f.date(
                                            review.snapshot.assessment
                                                .assessment_date,
                                        )}
                                    </dd>
                                </div>
                                <div>
                                    <dt>{t('Assessment basis')}</dt>
                                    <dd>
                                        {
                                            bases[
                                                review.snapshot.assessment.basis
                                            ]
                                        }
                                    </dd>
                                </div>
                                {!employer && (
                                    <div>
                                        <dt>{t('Rounding method')}</dt>
                                        <dd>
                                            {
                                                roundingNames[
                                                    review.snapshot.assessment
                                                        .rounding_mode
                                                ]
                                            }
                                            {review.snapshot.assessment
                                                .rounding_scale !== null
                                                ? ' · ' +
                                                  t(':count decimal places', {
                                                      count: review.snapshot
                                                          .assessment
                                                          .rounding_scale,
                                                  })
                                                : ''}
                                        </dd>
                                    </div>
                                )}
                                {review.decidedAt && (
                                    <div>
                                        <dt>{t('Decided on')}</dt>
                                        <dd>{f.dateTime(review.decidedAt)}</dd>
                                    </div>
                                )}
                                <div className="financial-review-wide">
                                    <dt>{t('Source edition or identifier')}</dt>
                                    <dd>
                                        {
                                            review.snapshot.assessment
                                                .source_revision
                                        }
                                    </dd>
                                </div>
                            </>
                        )}
                    </dl>
                    {review?.state === 'stale' && (
                        <p>
                            {t(
                                'The original snapshot is shown. Open a new configuration version to request another review.',
                            )}
                        </p>
                    )}
                </section>
            )}
            {version &&
                data?.canRequest &&
                data.eligibleReviewers.length === 0 && (
                    <p>
                        {t(
                            'No independent organisation access manager is available to review this version.',
                        )}
                    </p>
                )}
            {version &&
                data?.canRequest &&
                data.eligibleReviewers.length > 0 && (
                    <form className="financial-review-form" onSubmit={submit}>
                        <div className="financial-review-fields">
                            <label>
                                <span>{t('Independent reviewer')}</span>
                                <select
                                    aria-label={t('Independent reviewer')}
                                    required
                                    value={reviewer}
                                    disabled={busy}
                                    onChange={(e) =>
                                        setReviewer(e.target.value)
                                    }
                                >
                                    <option value="">
                                        {t('Choose a reviewer')}
                                    </option>
                                    {data.eligibleReviewers.map((person) => (
                                        <option
                                            key={person.id}
                                            value={person.id}
                                        >
                                            {person.name}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <label>
                                <span>{t('Assessment date')}</span>
                                <input
                                    type="date"
                                    required
                                    value={date}
                                    min={version.effectiveFrom}
                                    max={version.effectiveTo ?? undefined}
                                    disabled={busy}
                                    onChange={(e) => setDate(e.target.value)}
                                />
                            </label>
                            <label className="financial-review-wide">
                                <span>{t('Source edition or identifier')}</span>
                                <input
                                    required
                                    maxLength={160}
                                    value={edition}
                                    disabled={busy}
                                    onChange={(e) => setEdition(e.target.value)}
                                />
                                <small>
                                    {t('Use a short identifier, not a link.')}
                                </small>
                            </label>
                            {basis !== 'employment_relationship' && (
                                <label>
                                    <span>{t('Rounding method')}</span>
                                    <select
                                        aria-label={t('Rounding method')}
                                        required
                                        value={rounding}
                                        disabled={busy}
                                        onChange={(e) => {
                                            setRounding(
                                                e.target.value as Rounding | '',
                                            );
                                            setScale('');
                                        }}
                                    >
                                        <option value="">
                                            {t('Choose a rounding method')}
                                        </option>
                                        {Object.entries(roundingNames).map(
                                            ([value, label]) => (
                                                <option
                                                    key={value}
                                                    value={value}
                                                >
                                                    {label}
                                                </option>
                                            ),
                                        )}
                                    </select>
                                </label>
                            )}
                            {basis !== 'employment_relationship' &&
                                rounding &&
                                rounding !== 'none' && (
                                    <label>
                                        <span>{t('Decimal places')}</span>
                                        <input
                                            type="number"
                                            min="0"
                                            max="4"
                                            step="1"
                                            required
                                            value={scale}
                                            disabled={busy}
                                            onChange={(e) =>
                                                setScale(e.target.value)
                                            }
                                        />
                                    </label>
                                )}
                        </div>
                        <p>
                            {t('Assessment basis')}: {bases[basis]}
                        </p>
                        <div className="financial-review-actions">
                            <Button
                                type="submit"
                                size="sm"
                                variant="primary"
                                disabled={loading || needsRefresh}
                                loading={busy}
                            >
                                {t('Request review')}
                            </Button>
                        </div>
                    </form>
                )}
            {review?.canDecide &&
                review.state === 'pending' &&
                !needsRefresh && (
                    <div className="financial-review-decision">
                        {confirm ? (
                            <>
                                <p>
                                    {confirm === 'approved'
                                        ? t(
                                              'Confirm approval of this exact version?',
                                          )
                                        : t(
                                              'Confirm rejection of this exact version?',
                                          )}
                                </p>
                                <div className="financial-review-actions">
                                    <Button
                                        size="sm"
                                        disabled={busy}
                                        onClick={() => setConfirm(undefined)}
                                    >
                                        {t('Cancel')}
                                    </Button>
                                    <Button
                                        size="sm"
                                        variant={
                                            confirm === 'approved'
                                                ? 'primary'
                                                : 'danger'
                                        }
                                        loading={busy}
                                        onClick={() => void save(confirm)}
                                    >
                                        {confirm === 'approved'
                                            ? t('Confirm approval')
                                            : t('Confirm rejection')}
                                    </Button>
                                </div>
                            </>
                        ) : (
                            <div className="financial-review-actions">
                                <Button
                                    size="sm"
                                    onClick={() => setConfirm('rejected')}
                                >
                                    {t('Reject version')}
                                </Button>
                                <Button
                                    size="sm"
                                    variant="primary"
                                    onClick={() => setConfirm('approved')}
                                >
                                    {t('Approve version')}
                                </Button>
                            </div>
                        )}
                    </div>
                )}
        </dialog>,
        document.body,
    );
}
