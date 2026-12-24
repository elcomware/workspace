import { Button } from '@/components/design-system/Button';
import { StatusChip } from '@/components/design-system/Controls';
import { FinancialConfigurationReview } from '@/components/design-system/FinancialConfigurationReview';
import { HelpTip } from '@/components/design-system/HelpTip';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { usePage } from '@inertiajs/react';
import { X } from 'lucide-react';
import { useEffect, useId, useRef, useState, type FormEvent } from 'react';
import type { Invoice } from './types';
import {
    entityUrl,
    ReviewedTaxHistory,
    taxRequest,
    TaxVersionUse,
    treatments,
    type ReviewedHistory,
    type Treatment,
} from './ReviewedTaxEstimate';
import { createPortal } from 'react-dom';
import '@Modules/Finance/resources/css/invoice-tax-estimate.css';

type Provenance = 'synthetic' | 'unverified';
type Policy = {
    id: number;
    treatment: Treatment;
    rate: string;
    provenance: Provenance;
    sourceReference: string;
    effectiveFrom: string;
    effectiveTo: string | null;
    recordedAt: string;
};
type Settings = {
    entityId: number;
    currency: string;
    assessmentDate: string;
    canEstimate: boolean;
    canUseSynthetic: boolean;
    settings: Record<
        Treatment,
        {
            state: 'unconfigured' | 'configured_unverified';
            policy: Policy | null;
        }
    >;
    versions: Policy[];
};
type Estimate = {
    id: number;
    invoiceId: number;
    policyVersionId: number;
    assessmentDate: string;
    currency: string;
    treatment: Treatment;
    rate: string;
    provenance: Provenance;
    net: string;
    tax: string;
    gross: string;
    recordedAt: string;
};
type DraftEstimate = {
    invoiceId: number;
    state: 'missing' | 'recorded' | 'stale' | 'disabled' | 'not_draft';
    estimate: Estimate | null;
};

export function InvoiceTaxEstimate({
    base,
    entity,
    today,
    invoice,
    close,
}: {
    base: string;
    entity: { id: number; name: string; fiscalYearStartMonth: number };
    today: string;
    invoice?: Invoice;
    close: () => void;
}) {
    const f = useFormat();
    const { t } = useT();
    const titleId = useId();
    const sourceHelp = useId();
    const dialog = useRef<HTMLDialogElement>(null);
    const policiesUrl = base + '/tax-estimate-policies';
    const draftUrl = invoice
        ? base + '/invoices/' + encodeURIComponent(invoice.id) + '/tax-estimate'
        : null;
    const reviewedUrl = invoice
        ? base +
          '/invoices/' +
          encodeURIComponent(invoice.id) +
          '/reviewed-tax-estimates'
        : null;
    const canActivate =
        usePage().props.workspace.permissions.includes('access.manage');
    const [useVersion, setUseVersion] = useState<Policy>();
    const [loaded, setLoaded] = useState<{
        policies: Settings;
        draft: DraftEstimate | null;
        reviewed: ReviewedHistory | null;
    }>();
    const [retry, setRetry] = useState(0);
    const [loading, setLoading] = useState(true);
    const [busy, setBusy] = useState(false);
    const [reviewedWriting, setReviewedWriting] = useState(false);
    const [error, setError] = useState('');
    const [notice, setNotice] = useState('');
    const [reviewVersion, setReviewVersion] = useState<Policy>();
    const [treatment, setTreatment] = useState<Treatment>('taxable');
    const [provenance, setProvenance] = useState<Provenance>('unverified');
    const [rate, setRate] = useState('');
    const [source, setSource] = useState('');
    const [from, setFrom] = useState(today);
    const [to, setTo] = useState('');

    useEffect(() => {
        const element = dialog.current;
        element?.showModal();
        return () => element?.close();
    }, []);

    useEffect(() => {
        const abort = new AbortController();
        void (async () => {
            const options = { signal: abort.signal };
            const policies = await taxRequest<Settings>(
                entityUrl(policiesUrl, entity.id),
                options,
            );
            const reviewed = reviewedUrl
                ? await taxRequest<ReviewedHistory>(
                      entityUrl(reviewedUrl, entity.id),
                      options,
                  )
                : null;
            const legacy =
                !!draftUrl &&
                policies.canUseSynthetic &&
                policies.canEstimate &&
                reviewed?.reason === 'requires_postgresql';
            const draft =
                legacy && draftUrl
                    ? await taxRequest<DraftEstimate>(
                          entityUrl(draftUrl, entity.id),
                          options,
                      )
                    : null;
            if (!abort.signal.aborted) setLoaded({ policies, draft, reviewed });
        })()
            .catch(() => {
                if (!abort.signal.aborted)
                    setError('Tax estimate data could not be loaded.');
            })
            .finally(() => {
                if (!abort.signal.aborted) setLoading(false);
            });
        return () => abort.abort();
    }, [draftUrl, entity.id, policiesUrl, reviewedUrl, retry]);

    const labels: Record<Treatment, string> = {
        taxable: t('Taxable'),
        zero_rated: t('Zero-rated'),
        exempt: t('Exempt'),
        out_of_scope: t('Out of scope'),
    };
    const percent = (value: string) => `${f.decimal(value)} %`;
    const draft = loaded?.draft;
    const reviewed = loaded?.reviewed;
    const useReviewed = !!reviewed && !draft;
    const snapshot = draft?.estimate;
    const policies = loaded?.policies;
    const sourcePolicy =
        snapshot &&
        policies?.versions.find((p) => p.id === snapshot.policyVersionId);

    async function save(event: FormEvent) {
        event.preventDefault();
        if (busy || loading || !policies) return;
        if (
            draftUrl &&
            (!policies.canEstimate ||
                draft?.state === 'disabled' ||
                draft?.state === 'not_draft')
        )
            return;
        setBusy(true);
        setError('');
        setNotice('');
        try {
            if (draftUrl) {
                await taxRequest<DraftEstimate>(draftUrl, {
                    payload: {
                        entity: entity.id,
                        treatment,
                        assessment_date: from,
                    },
                });
                setNotice('Draft estimate recorded.');
            } else {
                await taxRequest<{ policy: Policy }>(policiesUrl, {
                    payload: {
                        entity: entity.id,
                        treatment,
                        ...(treatment === 'taxable' ? { rate } : {}),
                        provenance,
                        source_reference: source.trim(),
                        effective_from: from,
                        effective_to: to || null,
                    },
                });
                setSource('');
                setRate('');
                setNotice('Tax estimate setting recorded.');
            }
            setLoading(true);
            setRetry((value) => value + 1);
        } catch (failure) {
            setError(
                failure instanceof Error
                    ? failure.message
                    : 'Tax estimate request could not be completed.',
            );
        } finally {
            setBusy(false);
        }
    }

    return (
        <>
            {createPortal(
                <dialog
                    ref={dialog}
                    aria-labelledby={titleId}
                    className="inv-tax-dialog"
                    onCancel={(event) => {
                        event.preventDefault();
                        if (!busy && !reviewedWriting) close();
                    }}
                >
                    <header className="inv-tax-head">
                        <div>
                            <h2 id={titleId}>
                                {draftUrl
                                    ? t(
                                          invoice?.status === 'Draft'
                                              ? 'Estimate tax'
                                              : 'Estimate history',
                                      )
                                    : t('Tax estimate settings')}
                            </h2>
                            <p>
                                {entity.name}
                                {invoice ? ' · ' + invoice.title : ''}{' '}
                                <HelpTip label={t('About tax estimates')}>
                                    {t(
                                        'Estimates do not change invoice totals.',
                                    )}
                                </HelpTip>
                            </p>
                        </div>
                        <Button
                            variant="icon"
                            size="sm"
                            aria-label={t('Close')}
                            disabled={busy || reviewedWriting}
                            onClick={close}
                        >
                            <X size={16} aria-hidden="true" />
                        </Button>
                    </header>
                    {loading && (
                        <p role="status">{t('Loading tax estimate data…')}</p>
                    )}
                    {error && (
                        <p role="alert" className="inv-tax-error">
                            {t(error)}
                        </p>
                    )}
                    {error && !loading && (
                        <Button
                            size="sm"
                            onClick={() => {
                                setError('');
                                setLoading(true);
                                setRetry((value) => value + 1);
                            }}
                        >
                            {t('Refresh')}
                        </Button>
                    )}
                    {notice && <p role="status">{t(notice)}</p>}
                    {useVersion ? (
                        <TaxVersionUse
                            key={useVersion.id}
                            endpoint={
                                policiesUrl +
                                '/' +
                                useVersion.id +
                                '/internal-use'
                            }
                            entity={entity}
                            policy={useVersion}
                            today={today}
                            done={() => setUseVersion(undefined)}
                            writing={setReviewedWriting}
                        />
                    ) : useReviewed && reviewed && reviewedUrl ? (
                        <ReviewedTaxHistory
                            endpoint={reviewedUrl}
                            entity={entity}
                            initial={reviewed}
                            today={today}
                            draft={invoice?.status === 'Draft'}
                            labels={labels}
                            writing={setReviewedWriting}
                        />
                    ) : (
                        <>
                            {snapshot && (
                                <section
                                    className="inv-tax-record"
                                    aria-label={t('Saved estimate')}
                                >
                                    <div className="inv-tax-title-line">
                                        <h3>{t('Saved estimate')}</h3>
                                        {snapshot.provenance ===
                                            'synthetic' && (
                                            <StatusChip value={t('Example')} />
                                        )}
                                    </div>
                                    {draft?.state === 'stale' && (
                                        <p>
                                            {t(
                                                'The draft or its settings changed. Recalculate when ready.',
                                            )}
                                        </p>
                                    )}
                                    <dl>
                                        <div>
                                            <dt>{t('Net')}</dt>
                                            <dd>
                                                {f.decimal(snapshot.net)}{' '}
                                                {snapshot.currency}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt>{t('Estimated tax')}</dt>
                                            <dd>
                                                {f.decimal(snapshot.tax)}{' '}
                                                {snapshot.currency}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt>{t('Estimated total')}</dt>
                                            <dd>
                                                {f.decimal(snapshot.gross)}{' '}
                                                {snapshot.currency}
                                            </dd>
                                        </div>
                                    </dl>
                                    <small>
                                        {labels[snapshot.treatment]} ·{' '}
                                        {percent(snapshot.rate)} ·{' '}
                                        {f.date(snapshot.assessmentDate)}
                                    </small>
                                    {sourcePolicy && (
                                        <small>
                                            {t('Source')}:{' '}
                                            {sourcePolicy.sourceReference}
                                        </small>
                                    )}
                                </section>
                            )}
                            {draft?.state === 'missing' && !snapshot && (
                                <p>
                                    {t(
                                        'No estimate has been recorded for this draft.',
                                    )}
                                </p>
                            )}
                            {draft?.state === 'not_draft' && (
                                <p>
                                    {t(
                                        'Only a saved draft can have a tax estimate.',
                                    )}
                                </p>
                            )}

                            {policies &&
                                (!draftUrl ||
                                    (policies.canEstimate &&
                                        draft?.state !== 'disabled' &&
                                        draft?.state !== 'not_draft')) && (
                                    <form
                                        className="inv-tax-form"
                                        onSubmit={save}
                                    >
                                        <div className="inv-tax-fields">
                                            <label>
                                                {t('Tax treatment')}
                                                <select
                                                    value={treatment}
                                                    onChange={(e) =>
                                                        setTreatment(
                                                            e.target
                                                                .value as Treatment,
                                                        )
                                                    }
                                                    disabled={busy}
                                                >
                                                    {treatments.map((value) => (
                                                        <option
                                                            key={value}
                                                            value={value}
                                                        >
                                                            {labels[value]}
                                                        </option>
                                                    ))}
                                                </select>
                                            </label>
                                            {!draftUrl &&
                                                treatment === 'taxable' && (
                                                    <label>
                                                        {t('Tax rate (%)')}
                                                        <input
                                                            type="number"
                                                            inputMode="decimal"
                                                            required
                                                            min="0.0001"
                                                            max="100"
                                                            step="0.0001"
                                                            value={rate}
                                                            onChange={(e) =>
                                                                setRate(
                                                                    e.target
                                                                        .value,
                                                                )
                                                            }
                                                            disabled={busy}
                                                        />
                                                    </label>
                                                )}
                                            <label>
                                                {draftUrl
                                                    ? t('Assessment date')
                                                    : t('Effective from')}
                                                <input
                                                    type="date"
                                                    required
                                                    value={from}
                                                    onChange={(e) =>
                                                        setFrom(e.target.value)
                                                    }
                                                    disabled={busy}
                                                />
                                            </label>
                                            {!draftUrl && (
                                                <label>
                                                    {t(
                                                        'Effective to (optional)',
                                                    )}
                                                    <input
                                                        type="date"
                                                        min={from}
                                                        value={to}
                                                        onChange={(e) =>
                                                            setTo(
                                                                e.target.value,
                                                            )
                                                        }
                                                        disabled={busy}
                                                    />
                                                </label>
                                            )}
                                        </div>
                                        {draftUrl &&
                                            !policies.settings[treatment]
                                                ?.policy &&
                                            from ===
                                                policies.assessmentDate && (
                                                <p>
                                                    {t(
                                                        'No setting applies on this date.',
                                                    )}
                                                </p>
                                            )}
                                        {!draftUrl && (
                                            <>
                                                {policies.canUseSynthetic && (
                                                    <label>
                                                        {t('Data source type')}
                                                        <select
                                                            value={provenance}
                                                            onChange={(e) =>
                                                                setProvenance(
                                                                    e.target
                                                                        .value as Provenance,
                                                                )
                                                            }
                                                            disabled={busy}
                                                        >
                                                            <option value="unverified">
                                                                {t(
                                                                    'Cited source',
                                                                )}
                                                            </option>
                                                            <option value="synthetic">
                                                                {t('Example')}
                                                            </option>
                                                        </select>
                                                    </label>
                                                )}
                                                <label>
                                                    {t('Source reference')}
                                                    <input
                                                        aria-describedby={
                                                            sourceHelp
                                                        }
                                                        required
                                                        maxLength={320}
                                                        value={source}
                                                        onChange={(e) =>
                                                            setSource(
                                                                e.target.value,
                                                            )
                                                        }
                                                        disabled={busy}
                                                    />
                                                    <small id={sourceHelp}>
                                                        {t(
                                                            'Use a short citation or public source. Do not enter confidential details.',
                                                        )}
                                                    </small>
                                                </label>
                                            </>
                                        )}
                                        <footer className="inv-tax-actions">
                                            <Button
                                                size="sm"
                                                variant="primary"
                                                type="submit"
                                                loading={busy}
                                                disabled={
                                                    loading ||
                                                    (Boolean(draftUrl) &&
                                                        from ===
                                                            policies.assessmentDate &&
                                                        !policies.settings[
                                                            treatment
                                                        ]?.policy)
                                                }
                                            >
                                                {draftUrl
                                                    ? t('Record estimate')
                                                    : t(
                                                          'Save estimate setting',
                                                      )}
                                            </Button>
                                        </footer>
                                    </form>
                                )}

                            {!draftUrl && policies && (
                                <details className="inv-tax-settings">
                                    <summary>{t('Version history')}</summary>
                                    <p>
                                        {t('Settings on :date', {
                                            date: f.date(
                                                policies.assessmentDate,
                                            ),
                                        })}{' '}
                                        <HelpTip
                                            label={t('About effective dates')}
                                        >
                                            {t(
                                                'New versions apply from their effective date. Saved estimates keep their original settings.',
                                            )}
                                        </HelpTip>
                                    </p>
                                    <dl>
                                        {treatments.map((value) => {
                                            const policy =
                                                policies.settings[value]
                                                    ?.policy;
                                            return (
                                                <div key={value}>
                                                    <dt>{labels[value]}</dt>
                                                    <dd>
                                                        {policy
                                                            ? `${percent(policy.rate)}${policy.provenance === 'synthetic' ? ' · ' + t('Example') : ''}`
                                                            : t(
                                                                  'Not configured',
                                                              )}
                                                    </dd>
                                                </div>
                                            );
                                        })}
                                    </dl>
                                    {!!policies.versions.length && (
                                        <ol>
                                            {policies.versions.map((policy) => (
                                                <li key={policy.id}>
                                                    <strong>
                                                        {
                                                            labels[
                                                                policy.treatment
                                                            ]
                                                        }{' '}
                                                        · {percent(policy.rate)}
                                                    </strong>
                                                    <small>
                                                        {policy.provenance ===
                                                            'synthetic' &&
                                                            t('Example') +
                                                                ' · '}
                                                        {f.date(
                                                            policy.effectiveFrom,
                                                        )}
                                                        {policy.effectiveTo
                                                            ? ' – ' +
                                                              f.date(
                                                                  policy.effectiveTo,
                                                              )
                                                            : ''}
                                                    </small>
                                                    <small>
                                                        {policy.sourceReference}
                                                    </small>
                                                    {policy.provenance ===
                                                        'unverified' && (
                                                        <Button
                                                            size="sm"
                                                            variant="ghost"
                                                            aria-label={t(
                                                                'Review version :version',
                                                                {
                                                                    version:
                                                                        policy.id,
                                                                },
                                                            )}
                                                            onClick={() =>
                                                                setReviewVersion(
                                                                    policy,
                                                                )
                                                            }
                                                        >
                                                            {t(
                                                                'Review version',
                                                            )}
                                                        </Button>
                                                    )}
                                                    {canActivate &&
                                                        policy.provenance ===
                                                            'unverified' && (
                                                            <Button
                                                                size="sm"
                                                                variant="ghost"
                                                                aria-label={t(
                                                                    'Use version :version for estimates',
                                                                    {
                                                                        version:
                                                                            policy.id,
                                                                    },
                                                                )}
                                                                onClick={() =>
                                                                    setUseVersion(
                                                                        policy,
                                                                    )
                                                                }
                                                            >
                                                                {t(
                                                                    'Use for tax estimates',
                                                                )}
                                                            </Button>
                                                        )}
                                                </li>
                                            ))}
                                        </ol>
                                    )}
                                </details>
                            )}
                        </>
                    )}
                </dialog>,
                document.body,
            )}
            {reviewVersion && policies && (
                <FinancialConfigurationReview
                    key={`${entity.id}:${reviewVersion.id}`}
                    endpoint={`${policiesUrl}/${reviewVersion.id}/review`}
                    versionId={reviewVersion.id}
                    entity={{ ...entity, currency: policies.currency }}
                    version={{
                        ...reviewVersion,
                        parameters: {
                            treatment: reviewVersion.treatment,
                            rate: reviewVersion.rate,
                        },
                    }}
                    today={today}
                    close={() => setReviewVersion(undefined)}
                />
            )}
        </>
    );
}
