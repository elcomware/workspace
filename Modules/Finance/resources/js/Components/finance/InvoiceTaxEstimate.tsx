import { Button } from '@/components/v11/Button';
import { StatusChip } from '@/components/v11/Controls';
import { FinancialConfigurationReview } from '@/components/v11/FinancialConfigurationReview';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { X } from 'lucide-react';
import { useEffect, useId, useRef, useState, type FormEvent } from 'react';
import type { Invoice } from './types';
import { createPortal } from 'react-dom';
import '../../../css/invoice-tax-estimate.css';

const treatments = ['taxable', 'zero_rated', 'exempt', 'out_of_scope'] as const;
type Treatment = (typeof treatments)[number];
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

function urlWithEntity(url: string, entity: number) {
    return `${url}?entity=${entity}`;
}

async function request<T>(
    url: string,
    options: { signal: AbortSignal } | { payload: Record<string, unknown> },
) {
    const write = 'payload' in options;
    const token = write
        ? document.cookie
              .split('; ')
              .find((item) => item.startsWith('XSRF-TOKEN='))
        : undefined;
    const response = await fetch(url, {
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
            const failure: { errors?: Record<string, string[]> } =
                await response.json();
            const first = Object.values(failure.errors ?? {}).flat()[0];
            if (first) throw new Error(first);
        }
        throw new Error('Tax estimate request could not be completed.');
    }
    return (await response.json()) as T;
}

export function InvoiceTaxEstimate({
    base,
    entity,
    today,
    invoice,
    close,
}: {
    base: string;
    entity: { id: number; name: string };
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
    const [loaded, setLoaded] = useState<{
        policies: Settings;
        draft: DraftEstimate | null;
    }>();
    const [retry, setRetry] = useState(0);
    const [loading, setLoading] = useState(true);
    const [busy, setBusy] = useState(false);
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
        void Promise.all([
            request<Settings>(urlWithEntity(policiesUrl, entity.id), {
                signal: abort.signal,
            }),
            draftUrl
                ? request<DraftEstimate>(urlWithEntity(draftUrl, entity.id), {
                      signal: abort.signal,
                  })
                : Promise.resolve(null),
        ])
            .then(([policies, draft]) => {
                if (!abort.signal.aborted) setLoaded({ policies, draft });
            })
            .catch(() => {
                if (!abort.signal.aborted)
                    setError('Tax estimate data could not be loaded.');
            })
            .finally(() => {
                if (!abort.signal.aborted) setLoading(false);
            });
        return () => abort.abort();
    }, [draftUrl, entity.id, policiesUrl, retry]);

    const labels: Record<Treatment, string> = {
        taxable: t('Taxable'),
        zero_rated: t('Zero-rated'),
        exempt: t('Exempt'),
        out_of_scope: t('Out of scope'),
    };
    const provenanceLabel = (value: Provenance) =>
        value === 'synthetic' ? t('Synthetic test data') : t('Unverified');
    const percent = (value: string) => `${f.decimal(value)} %`;
    const draft = loaded?.draft;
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
                await request<DraftEstimate>(draftUrl, {
                    payload: {
                        entity: entity.id,
                        treatment,
                        assessment_date: from,
                    },
                });
                setNotice('Draft estimate recorded.');
            } else {
                await request<{ policy: Policy }>(policiesUrl, {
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
                        if (!busy) close();
                    }}
                >
                    <header className="inv-tax-head">
                        <div>
                            <h2 id={titleId}>
                                {draftUrl
                                    ? t('Estimate tax')
                                    : t('Tax estimate settings')}
                            </h2>
                            <p>
                                {entity.name}
                                {invoice ? ' · ' + invoice.title : ''}
                            </p>
                        </div>
                        <Button
                            variant="icon"
                            size="sm"
                            aria-label={t('Close')}
                            disabled={busy}
                            onClick={close}
                        >
                            <X size={16} aria-hidden="true" />
                        </Button>
                    </header>
                    <p className="inv-tax-note">
                        {t(
                            'For planning only. Does not change invoices, payments, or postings.',
                        )}
                    </p>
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
                    {snapshot && (
                        <section
                            className="inv-tax-record"
                            aria-label={t('Saved estimate')}
                        >
                            <div className="inv-tax-title-line">
                                <h3>{t('Saved estimate')}</h3>
                                <StatusChip
                                    value={provenanceLabel(snapshot.provenance)}
                                />
                            </div>
                            {draft?.state === 'stale' && (
                                <p>
                                    {t(
                                        'This estimate is out of date. It does not reflect the current draft or setting.',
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
                            {t('No estimate has been recorded for this draft.')}
                        </p>
                    )}
                    {draft?.state === 'not_draft' && (
                        <p>
                            {t('Only a saved draft can have a tax estimate.')}
                        </p>
                    )}
                    {policies && !policies.canEstimate && (
                        <p>
                            {t(
                                'Tax estimates are disabled in production. Recorded settings are not approved tax rules.',
                            )}
                        </p>
                    )}

                    {policies &&
                        (!draftUrl ||
                            (policies.canEstimate &&
                                draft?.state !== 'disabled' &&
                                draft?.state !== 'not_draft')) && (
                            <form className="inv-tax-form" onSubmit={save}>
                                <div className="inv-tax-fields">
                                    <label>
                                        {t('Tax treatment')}
                                        <select
                                            value={treatment}
                                            onChange={(e) =>
                                                setTreatment(
                                                    e.target.value as Treatment,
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
                                    {!draftUrl && treatment === 'taxable' && (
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
                                                    setRate(e.target.value)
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
                                            {t('Effective to (optional)')}
                                            <input
                                                type="date"
                                                min={from}
                                                value={to}
                                                onChange={(e) =>
                                                    setTo(e.target.value)
                                                }
                                                disabled={busy}
                                            />
                                        </label>
                                    )}
                                </div>
                                {draftUrl &&
                                    !policies.settings[treatment]?.policy &&
                                    from === policies.assessmentDate && (
                                        <p>
                                            {t(
                                                'No setting applies to this treatment on this date. Missing setup is not a zero rate.',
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
                                                        {t('Unverified')}
                                                    </option>
                                                    <option value="synthetic">
                                                        {t(
                                                            'Synthetic test data',
                                                        )}
                                                    </option>
                                                </select>
                                            </label>
                                        )}
                                        <label>
                                            {t('Source reference')}
                                            <input
                                                aria-describedby={sourceHelp}
                                                required
                                                maxLength={320}
                                                value={source}
                                                onChange={(e) =>
                                                    setSource(e.target.value)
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
                                                !policies.settings[treatment]
                                                    ?.policy)
                                        }
                                    >
                                        {draftUrl
                                            ? t('Record estimate')
                                            : t('Save estimate setting')}
                                    </Button>
                                </footer>
                            </form>
                        )}

                    {!draftUrl && policies && (
                        <details className="inv-tax-settings">
                            <summary>
                                {t('Current settings and history')}
                            </summary>
                            <p>
                                {t('Settings on :date', {
                                    date: f.date(policies.assessmentDate),
                                })}
                            </p>
                            <dl>
                                {treatments.map((value) => {
                                    const policy =
                                        policies.settings[value]?.policy;
                                    return (
                                        <div key={value}>
                                            <dt>{labels[value]}</dt>
                                            <dd>
                                                {policy
                                                    ? `${percent(policy.rate)} · ${provenanceLabel(policy.provenance)}`
                                                    : t('Not configured')}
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
                                                {labels[policy.treatment]} ·{' '}
                                                {percent(policy.rate)}
                                            </strong>
                                            <small>
                                                {provenanceLabel(
                                                    policy.provenance,
                                                )}{' '}
                                                · {f.date(policy.effectiveFrom)}
                                                {policy.effectiveTo
                                                    ? ' – ' +
                                                      f.date(policy.effectiveTo)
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
                                                        { version: policy.id },
                                                    )}
                                                    onClick={() =>
                                                        setReviewVersion(policy)
                                                    }
                                                >
                                                    {t('Review version')}
                                                </Button>
                                            )}
                                        </li>
                                    ))}
                                </ol>
                            )}
                        </details>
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
