import { Button } from '@/components/design-system/Button';
import { DateField } from '@/components/design-system/DateField';
import { FinancialConfigurationReview } from '@/components/design-system/FinancialConfigurationReview';
import { HelpTip } from '@/components/design-system/HelpTip';
import { Panel } from '@/components/design-system/Panel';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import {
    closeReviewTarget,
    reviewTarget,
} from '@/lib/configuration-review-target';
import { usePage } from '@inertiajs/react';
import { ArrowLeft, Calculator } from 'lucide-react';
import { useEffect, useState, type FormEvent } from 'react';
import '@Modules/Payroll/resources/css/payroll-estimates.css';
import { PayrollVersionUse } from './PayrollVersionUse';
import { ReviewedPayrollDesk } from './ReviewedPayrollDesk';
import {
    params,
    reviewedRequest,
    type EmployerVersion,
    type PayrollDiscovery,
    type VersionSelection,
} from './reviewed-payroll';

type Provenance = 'synthetic' | 'unverified';
type Method = 'fixed' | 'percent_of_base';
type Parameter = {
    id: number;
    code: string;
    label: string;
    method: Method;
    value: string;
    currency: string;
    provenance: Provenance;
    sourceReference: string;
    effectiveFrom: string;
    effectiveTo: string | null;
    recordedAt: string;
};
type Contract = {
    contractId: number;
    name: string;
    currency: string;
    frequency: string;
};
type Entity = { id: number; name: string; country: string; currency: string };
type Setup = {
    entityId: number;
    entityChoices: Entity[];
    currency: string;
    assessmentDate: string;
    canPreview: boolean;
    canUseSynthetic: boolean;
    canRecordEmployer: boolean;
    parametersState: 'unconfigured' | 'configured_unverified';
    activeParameters: Parameter[];
    versions: Parameter[];
    eligibleContracts: Contract[];
    contractChoices: (Contract & { previewEmployerId: number | null })[];
};
type Estimate = {
    contractId: number;
    entityId: number;
    currency: string;
    assessmentDate: string;
    baseFrequency: string;
    base: string;
    amount: string;
    employerAssertionId: number;
    employerProvenance: Provenance;
    parameter: Parameter;
};
type Payload = Record<string, number | string | null>;
type Scope = { entity: number | null; date: string };

class EstimateError extends Error {
    constructor(
        readonly status: number,
        message = '',
    ) {
        super(message);
    }
}

async function request<T>(
    url: string,
    options: { signal: AbortSignal } | { json: Payload },
): Promise<T> {
    const posting = 'json' in options;
    const token = posting
        ? document.cookie
              .split('; ')
              .find((cookie) => cookie.startsWith('XSRF-TOKEN='))
        : undefined;
    const response = await fetch(url, {
        method: posting ? 'POST' : 'GET',
        signal: posting ? undefined : options.signal,
        headers: posting
            ? {
                  Accept: 'application/json',
                  'Content-Type': 'application/json',
                  'X-XSRF-TOKEN': decodeURIComponent(token?.slice(11) ?? ''),
              }
            : { Accept: 'application/json' },
        body: posting ? JSON.stringify(options.json) : undefined,
        cache: 'no-store',
    });
    if (!response.ok) {
        if (response.status === 422) {
            const body = (await response.json()) as {
                errors?: Record<string, string[]>;
            };
            throw new EstimateError(
                422,
                Object.values(body.errors ?? {}).flat()[0],
            );
        }
        throw new EstimateError(response.status);
    }
    return (await response.json()) as T;
}

function useEstimateMessage() {
    const { t } = useT();
    return (error: unknown) => {
        if (error instanceof EstimateError) {
            if (error.status === 422 && error.message) return error.message;
            if (error.status === 403)
                return t('You no longer have access to payroll estimates.');
            if (error.status === 404)
                return t('This estimate scope is unavailable.');
        }
        return t('The estimate request could not be completed. Try again.');
    };
}

function field(data: FormData, name: string): string {
    const value = data.get(name);
    return typeof value === 'string' ? value.trim() : '';
}

function sourceData(data: FormData): Payload {
    return {
        provenance: field(data, 'provenance') || 'unverified',
        source_reference: field(data, 'source_reference'),
        effective_from: field(data, 'effective_from'),
        effective_to: field(data, 'effective_to') || null,
    };
}

function SourceFields({ setup }: { setup: Setup }) {
    const { t } = useT();
    return (
        <>
            <label>
                {t('Effective from')}
                <DateField
                    name="effective_from"
                    label={t('Effective from')}
                    defaultValue={setup.assessmentDate}
                    required
                />
            </label>
            <label>
                {t('Effective to (optional)')}
                <input type="date" name="effective_to" />
            </label>
            {setup.canUseSynthetic && (
                <label>
                    {t('Source type')}
                    <select
                        name="provenance"
                        required
                        defaultValue="unverified"
                    >
                        <option value="unverified">{t('Cited source')}</option>
                        <option value="synthetic">{t('Example')}</option>
                    </select>
                </label>
            )}
            <label className="payroll-estimate-wide">
                <span className="payroll-estimate-with-help">
                    {t('Source reference')}
                    <HelpTip label={t('About the source reference')}>
                        {t(
                            'Use a short citation or a plain HTTPS link. Do not include credentials or private link parameters.',
                        )}
                    </HelpTip>
                </span>
                <input name="source_reference" required maxLength={320} />
            </label>
        </>
    );
}

function useEstimateCommand() {
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const message = useEstimateMessage();
    return {
        busy,
        error,
        async run<T>(url: string, json: Payload, done: (value: T) => void) {
            if (busy) return;
            setBusy(true);
            setError('');
            try {
                done(await request<T>(url, { json }));
            } catch (cause) {
                setError(message(cause));
            } finally {
                setBusy(false);
            }
        },
    };
}

type EditorProps = {
    setup: Setup;
    base: string;
    onSaved: (message: string) => void;
};

function EmployerEditor({ setup, base, onSaved }: EditorProps) {
    const { t } = useT();
    const command = useEstimateCommand();
    const [choice, setChoice] = useState('');
    const contract = setup.contractChoices.find(
        (row) => String(row.contractId) === choice,
    );
    const currentEmployer = setup.entityChoices.find(
        (row) => row.id === contract?.previewEmployerId,
    );
    const newEmployer = setup.entityChoices.find(
        (row) => row.id === setup.entityId,
    );
    function save(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!contract) return;
        const data = new FormData(event.currentTarget);
        void command.run(
            base + '/employers',
            {
                ...sourceData(data),
                entity: setup.entityId,
                contract_id: contract.contractId,
            },
            () => onSaved(t('Estimate employer recorded.')),
        );
    }
    return (
        <Panel
            title={t('Employer for estimates')}
            description={t(
                'Record an explicit employer for this estimate. The employment contract does not change.',
            )}
        >
            <form className="payroll-estimate-form" onSubmit={save}>
                <fieldset disabled={command.busy}>
                    <label className="payroll-estimate-wide">
                        {t('Employment contract')}
                        <select
                            value={choice}
                            onChange={(event) =>
                                setChoice(event.currentTarget.value)
                            }
                            required
                        >
                            <option value="">{t('Choose a contract')}</option>
                            {setup.contractChoices.map((row) => (
                                <option
                                    key={row.contractId}
                                    value={row.contractId}
                                >
                                    {row.name} · {row.currency} · #
                                    {row.contractId}
                                </option>
                            ))}
                        </select>
                    </label>
                    {contract && (
                        <dl className="payroll-estimate-plain payroll-estimate-wide">
                            <div>
                                <dt>{t('Current estimate employer')}</dt>
                                <dd>
                                    {currentEmployer?.name ??
                                        t('Not recorded for this date')}
                                </dd>
                            </div>
                            <div>
                                <dt>{t('Employer to record')}</dt>
                                <dd>{newEmployer?.name ?? setup.currency}</dd>
                            </div>
                        </dl>
                    )}
                    <SourceFields setup={setup} />
                    <div className="payroll-estimate-wide">
                        <Button type="submit" disabled={!contract}>
                            {t('Record estimate employer')}
                        </Button>
                    </div>
                </fieldset>
                {command.error && <p role="alert">{command.error}</p>}
            </form>
        </Panel>
    );
}

function ParameterEditor({ setup, base, onSaved }: EditorProps) {
    const { t } = useT();
    const command = useEstimateCommand();
    function save(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const data = new FormData(event.currentTarget);
        void command.run(
            base + '/parameters',
            {
                ...sourceData(data),
                entity: setup.entityId,
                code: field(data, 'code'),
                label: field(data, 'label'),
                method: field(data, 'method'),
                value: field(data, 'value').replace(',', '.'),
            },
            () => onSaved(t('Estimate parameter version recorded.')),
        );
    }
    return (
        <Panel
            title={t('Estimate parameters')}
            description={
                setup.parametersState === 'unconfigured'
                    ? t('No parameter is configured for this date.')
                    : t('Settings effective on the selected date.')
            }
        >
            <form className="payroll-estimate-form" onSubmit={save}>
                <fieldset disabled={command.busy}>
                    <label>
                        {t('Parameter code')}
                        <input name="code" required maxLength={40} />
                    </label>
                    <label>
                        {t('Parameter name')}
                        <input name="label" required maxLength={120} />
                    </label>
                    <label>
                        {t('Calculation method')}
                        <select name="method" defaultValue="fixed" required>
                            <option value="fixed">
                                {t('Fixed amount (:currency)', {
                                    currency: setup.currency,
                                })}
                            </option>
                            <option value="percent_of_base">
                                {t('Percentage of contract base')}
                            </option>
                        </select>
                    </label>
                    <label>
                        <span className="payroll-estimate-with-help">
                            {t('Parameter value')}
                            <HelpTip label={t('About the parameter value')}>
                                {t(
                                    'Enter zero only when it is known. If the value is unknown, leave it unconfigured.',
                                )}
                            </HelpTip>
                        </span>
                        <input
                            name="value"
                            inputMode="decimal"
                            required
                            maxLength={21}
                        />
                    </label>
                    <SourceFields setup={setup} />
                    <div className="payroll-estimate-wide">
                        <Button type="submit">
                            {t('Record parameter version')}
                        </Button>
                    </div>
                </fieldset>
                {command.error && <p role="alert">{command.error}</p>}
            </form>
        </Panel>
    );
}

function ParameterHistory({
    setup,
    onReview,
    onUse,
}: {
    setup: Setup;
    onReview: (version: Parameter) => void;
    onUse?: (version: Parameter) => void;
}) {
    const { t } = useT();
    const f = useFormat();
    if (setup.versions.length === 0) return null;
    const active = new Set(setup.activeParameters.map((p) => p.id));
    return (
        <details className="payroll-estimate-history">
            <summary>{t('Version history')}</summary>
            <dl className="payroll-estimate-plain">
                {setup.versions.map((parameter) => (
                    <div key={parameter.id}>
                        <dt>
                            {parameter.label} · <code>{parameter.code}</code>
                        </dt>
                        <dd>
                            {f.decimal(parameter.value)}{' '}
                            {parameter.method === 'fixed'
                                ? parameter.currency
                                : '%'}
                            {' · '}
                            {f.date(parameter.effectiveFrom)}
                            {parameter.effectiveTo
                                ? ' – ' + f.date(parameter.effectiveTo)
                                : ''}
                            {parameter.provenance === 'synthetic' &&
                                ' · ' + t('Example')}
                            {active.has(parameter.id) &&
                                ' · ' + t('Effective on selected date')}
                        </dd>
                        <dd>{parameter.sourceReference}</dd>
                        {parameter.provenance === 'unverified' && (
                            <dd>
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    aria-label={t('Review version :version', {
                                        version: parameter.id,
                                    })}
                                    onClick={() => onReview(parameter)}
                                >
                                    {t('Review version')}
                                </Button>
                                {onUse && (
                                    <Button
                                        size="sm"
                                        variant="ghost"
                                        aria-label={t(
                                            'Use version :version for estimates',
                                            {
                                                version: parameter.id,
                                            },
                                        )}
                                        onClick={() => onUse(parameter)}
                                    >
                                        {t('Use for payroll estimates')}
                                    </Button>
                                )}
                            </dd>
                        )}
                    </div>
                ))}
            </dl>
        </details>
    );
}

function Preview({ setup, base }: { setup: Setup; base: string }) {
    const f = useFormat();
    const { t } = useT();
    const command = useEstimateCommand();
    const [choice, setChoice] = useState('');
    const [code, setCode] = useState('');
    const [estimate, setEstimate] = useState<Estimate | null>(null);
    const contract = setup.eligibleContracts.find(
        (row) => String(row.contractId) === choice,
    );
    const parameter = setup.activeParameters.find((row) => row.code === code);
    const result =
        estimate?.entityId === setup.entityId &&
        estimate.assessmentDate === setup.assessmentDate &&
        estimate.contractId === contract?.contractId &&
        estimate?.parameter.id === parameter?.id
            ? estimate
            : null;
    function preview(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!contract || !parameter || !setup.canPreview) return;
        setEstimate(null);
        void command.run<{ estimate: Estimate }>(
            base + '/preview',
            {
                entity: setup.entityId,
                contract_id: contract.contractId,
                assessment_date: setup.assessmentDate,
                code: parameter.code,
            },
            (reply) => setEstimate(reply.estimate),
        );
    }
    return (
        <Panel
            title={t('Component estimate')}
            description={t('Review one pay component at a time.')}
        >
            {!setup.canPreview ? (
                <p className="payroll-estimate-notice">
                    {t('Payroll estimates are unavailable.')}
                </p>
            ) : (
                <form className="payroll-estimate-form" onSubmit={preview}>
                    <fieldset disabled={command.busy}>
                        <label>
                            {t('Eligible contract')}
                            <select
                                value={choice}
                                onChange={(event) =>
                                    setChoice(event.currentTarget.value)
                                }
                                required
                            >
                                <option value="">
                                    {t('Choose a contract')}
                                </option>
                                {setup.eligibleContracts.map((row) => (
                                    <option
                                        key={row.contractId}
                                        value={row.contractId}
                                    >
                                        {row.name} · {row.currency} · #
                                        {row.contractId}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label>
                            {t('Parameter')}
                            <select
                                value={code}
                                onChange={(event) =>
                                    setCode(event.currentTarget.value)
                                }
                                required
                            >
                                <option value="">
                                    {t('Choose a parameter')}
                                </option>
                                {setup.activeParameters.map((row) => (
                                    <option key={row.id} value={row.code}>
                                        {row.label} · {row.code}
                                    </option>
                                ))}
                            </select>
                        </label>
                        {setup.eligibleContracts.length === 0 && (
                            <p className="payroll-estimate-notice payroll-estimate-wide">
                                {t(
                                    'No eligible contract. An administrator must record its employer for this date and currency.',
                                )}
                            </p>
                        )}
                        {setup.activeParameters.length === 0 && (
                            <p className="payroll-estimate-notice payroll-estimate-wide">
                                {t('No parameter is configured for this date.')}
                            </p>
                        )}
                        <div className="payroll-estimate-wide">
                            <Button
                                type="submit"
                                variant="primary"
                                disabled={!contract || !parameter}
                            >
                                <Calculator size={15} aria-hidden="true" />
                                {t('Calculate draft estimate')}
                            </Button>
                        </div>
                    </fieldset>
                    {command.error && <p role="alert">{command.error}</p>}
                </form>
            )}
            {result && (
                <section
                    className="payroll-estimate-result"
                    aria-live="polite"
                    aria-label={t('Draft estimate result')}
                >
                    <h3>{result.parameter.label}</h3>
                    <dl className="payroll-estimate-plain">
                        <div>
                            <dt>{t('Estimated component amount')}</dt>
                            <dd>
                                <strong>
                                    {f.decimal(result.amount)} {result.currency}
                                </strong>
                            </dd>
                        </div>
                        <div>
                            <dt>{t('Contract base')}</dt>
                            <dd>
                                {f.decimal(result.base)} {result.currency}
                                {' · '}
                                {result.baseFrequency === 'monthly'
                                    ? t('Monthly')
                                    : result.baseFrequency === 'hourly'
                                      ? t('Hourly')
                                      : result.baseFrequency}
                            </dd>
                        </div>
                        <div>
                            <dt>{t('Assessment date')}</dt>
                            <dd>{f.date(result.assessmentDate)}</dd>
                        </div>
                        <div>
                            <dt>{t('Parameter source')}</dt>
                            <dd>
                                {result.parameter.sourceReference}
                                {result.parameter.provenance === 'synthetic' &&
                                    ' · ' + t('Example')}
                            </dd>
                        </div>
                        <div>
                            <dt>{t('Employer assertion')}</dt>
                            <dd>
                                #{result.employerAssertionId}
                                {result.employerProvenance === 'synthetic' &&
                                    ' · ' + t('Example')}
                            </dd>
                        </div>
                    </dl>
                </section>
            )}
        </Panel>
    );
}

export function EstimateDesk({
    base,
    today,
    back,
}: {
    base: string;
    today: string;
    back: () => void;
}) {
    const { t } = useT();
    const message = useEstimateMessage();
    const api = base + '/estimate-setup';
    const { url } = usePage();
    const linkedReview = reviewTarget(url);
    const [scope, setScope] = useState<Scope>({
        entity: linkedReview?.entityId ?? null,
        date: today,
    });
    const [reload, refresh] = useState(0);
    const [selectedReview, selectReview] = useState<{
        entityId: number;
        version: Parameter;
    }>();
    const [employerReview, setEmployerReview] = useState<{
        version: EmployerVersion;
        currency: string;
    }>();
    const [activationVersion, setActivationVersion] =
        useState<VersionSelection>();
    const [answer, setAnswer] = useState<
        | {
              key: string;
              setup: Setup;
              discovery?: PayrollDiscovery;
              discoveryError?: string;
              error?: never;
          }
        | {
              key: string;
              setup?: never;
              discovery?: never;
              discoveryError?: never;
              error: unknown;
          }
    >();
    const [notice, setNotice] = useState<{ scope: string; text: string }>();
    const scopeKey = `${scope.entity ?? ''}:${scope.date}`;
    const key = `${scopeKey}:${reload}`;
    useEffect(() => {
        const cancel = new AbortController();
        const query = new URLSearchParams({ assessment_date: scope.date });
        if (scope.entity !== null) query.set('entity', String(scope.entity));
        const options = { signal: cancel.signal };
        void request<Setup>(`${api}?${query}`, options).then(
            async (setup) => {
                try {
                    const discovery = await reviewedRequest<PayrollDiscovery>(
                        base +
                            '/reviewed-estimates/discovery' +
                            params({
                                entity: setup.entityId,
                                assessment_date: setup.assessmentDate,
                            }),
                        options,
                    );
                    if (!cancel.signal.aborted)
                        setAnswer({ key, setup, discovery });
                } catch (cause) {
                    if (!cancel.signal.aborted)
                        setAnswer({
                            key,
                            setup,
                            discoveryError:
                                cause instanceof Error
                                    ? cause.message
                                    : 'Payroll estimates are unavailable.',
                        });
                }
            },
            (error: unknown) => {
                if (!cancel.signal.aborted) setAnswer({ key, error });
            },
        );
        return () => cancel.abort();
    }, [api, base, key, scope.date, scope.entity]);
    const current = answer?.key === key ? answer : undefined;
    const context = current?.setup;
    const discovery = current?.discovery;
    const advocate = context?.entityChoices.find(
        (item) => item.id === context.entityId,
    );
    const scopeChoices = context ?? (!current ? answer?.setup : undefined);
    const linkedReviewEntity = context?.entityChoices.find(
        (item) => item.id === linkedReview?.entityId,
    );
    const reviewEntity = context?.entityChoices.find(
        (item) => item.id === selectedReview?.entityId,
    );
    function onSaved(text: string) {
        setNotice({ scope: scopeKey, text });
        refresh((value) => value + 1);
    }
    function apply(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const data = new FormData(event.currentTarget);
        const entity = Number(field(data, 'entity'));
        const date = field(data, 'assessment_date');
        if (
            !scopeChoices?.entityChoices.some((row) => row.id === entity) ||
            !date
        )
            return;
        setNotice(undefined);
        selectReview(undefined);
        setEmployerReview(undefined);
        setActivationVersion(undefined);
        setScope({ entity, date });
    }

    return (
        <div className="suite people-desk payroll-estimate-desk">
            <div className="suite-head">
                <div>
                    <h1>{t('Draft payroll estimates')}</h1>
                    <p className="suite-muted">
                        {t('Statutory payroll unavailable')}
                    </p>
                    <p>
                        {t('Plan pay components before preparing vouchers.')}{' '}
                        <HelpTip label={t('About effective dates')}>
                            {t(
                                'New versions apply from their effective date. Saved estimates keep their original settings.',
                            )}
                        </HelpTip>
                    </p>
                </div>
                <Button variant="secondary" onClick={back}>
                    <ArrowLeft size={15} aria-hidden="true" />
                    {t('All vouchers')}
                </Button>
            </div>
            {scopeChoices && (
                <Panel className="payroll-estimate-scope">
                    <form
                        key={`${scopeChoices.entityId}:${scopeChoices.assessmentDate}`}
                        aria-label={t('Estimate scope')}
                        onSubmit={apply}
                    >
                        <label>
                            {t('Employer entity')}
                            <select
                                name="entity"
                                required
                                defaultValue={scopeChoices.entityId}
                            >
                                {scopeChoices.entityChoices.map((row) => (
                                    <option key={row.id} value={row.id}>
                                        {row.name} · {row.country} ·{' '}
                                        {row.currency}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label>
                            {t('Assessment date')}
                            <DateField
                                label={t('Assessment date')}
                                name="assessment_date"
                                defaultValue={scopeChoices.assessmentDate}
                                required
                            />
                        </label>
                        <Button type="submit" disabled={!context}>
                            {t('Apply scope')}
                        </Button>
                    </form>
                </Panel>
            )}
            {notice?.scope === scopeKey && (
                <p role="status" className="payroll-estimate-notice">
                    {notice.text}
                </p>
            )}
            {!current && (
                <p role="status" className="payroll-estimate-notice">
                    {t('Loading estimate settings…')}
                </p>
            )}
            {current?.error !== undefined && (
                <Panel>
                    <p role="alert">{message(current.error)}</p>
                    <Button
                        variant="secondary"
                        onClick={() => setScope({ entity: null, date: today })}
                    >
                        {t('Reset scope')}
                    </Button>
                    <Button
                        variant="secondary"
                        onClick={() => refresh((value) => value + 1)}
                    >
                        {t('Try again')}
                    </Button>
                </Panel>
            )}
            {context && (
                <div className="payroll-estimate-grid" key={key}>
                    <div className="payroll-estimate-stack">
                        {context.canRecordEmployer &&
                            context.contractChoices.length > 0 && (
                                <EmployerEditor
                                    base={api}
                                    setup={context}
                                    onSaved={onSaved}
                                />
                            )}
                        <ParameterEditor
                            base={api}
                            setup={context}
                            onSaved={onSaved}
                        />
                        <ParameterHistory
                            setup={context}
                            onReview={(version) =>
                                selectReview({
                                    entityId: context.entityId,
                                    version,
                                })
                            }
                            onUse={
                                context.canRecordEmployer && discovery
                                    ? (version) =>
                                          setActivationVersion({
                                              kind: 'parameters',
                                              id: version.id,
                                              label:
                                                  version.label +
                                                  ' · ' +
                                                  version.code,
                                              effectiveFrom:
                                                  version.effectiveFrom,
                                              effectiveTo: version.effectiveTo,
                                          })
                                    : undefined
                            }
                        />
                    </div>
                    {discovery &&
                    discovery.reason === 'requires_postgresql' &&
                    context.canPreview &&
                    context.canUseSynthetic ? (
                        <Preview base={api} setup={context} />
                    ) : discovery ? (
                        <ReviewedPayrollDesk
                            base={base}
                            initial={discovery}
                            canGovern={context.canRecordEmployer}
                            reviewEmployer={(version, currency) =>
                                setEmployerReview({ version, currency })
                            }
                            openUse={setActivationVersion}
                        />
                    ) : (
                        current.discoveryError && (
                            <Panel>
                                <p role="alert">{t(current.discoveryError)}</p>
                                <Button onClick={() => refresh((n) => n + 1)}>
                                    {t('Try again')}
                                </Button>
                            </Panel>
                        )
                    )}
                </div>
            )}
            {employerReview &&
                advocate &&
                discovery?.entityId === employerReview.version.entityId &&
                context?.canRecordEmployer && (
                    <FinancialConfigurationReview
                        key={`employer:${advocate.id}:${employerReview.version.id}`}
                        endpoint={`${api}/employers/${employerReview.version.id}/review`}
                        entity={advocate}
                        versionId={employerReview.version.id}
                        version={{
                            ...employerReview.version,
                            sourceReference: '',
                            parameters: {
                                contractId: String(
                                    employerReview.version.contractId,
                                ),
                                starts: '',
                                ends: '',
                                currency: employerReview.currency,
                            },
                        }}
                        today={context.assessmentDate}
                        close={() => setEmployerReview(undefined)}
                    />
                )}
            {activationVersion &&
                advocate &&
                discovery &&
                context?.canRecordEmployer && (
                    <PayrollVersionUse
                        key={`${activationVersion.kind}:${activationVersion.id}`}
                        base={base}
                        entity={advocate}
                        today={today}
                        version={activationVersion}
                        closed={(changed) => {
                            setActivationVersion(undefined);
                            if (changed) refresh((n) => n + 1);
                        }}
                    />
                )}
            {linkedReview && linkedReviewEntity && (
                <FinancialConfigurationReview
                    key={`linked:${linkedReviewEntity.id}:${linkedReview.versionId}`}
                    endpoint={`${api}/parameters/${linkedReview.versionId}/review`}
                    entity={linkedReviewEntity}
                    versionId={linkedReview.versionId}
                    today={today}
                    close={() => closeReviewTarget(url)}
                />
            )}
            {selectedReview &&
                reviewEntity &&
                context?.entityId === reviewEntity.id && (
                    <FinancialConfigurationReview
                        key={`${reviewEntity.id}:${selectedReview.version.id}`}
                        endpoint={`${api}/parameters/${selectedReview.version.id}/review`}
                        versionId={selectedReview.version.id}
                        entity={reviewEntity}
                        version={{
                            ...selectedReview.version,
                            parameters: selectedReview.version,
                        }}
                        today={context.assessmentDate}
                        close={() => selectReview(undefined)}
                    />
                )}
        </div>
    );
}
