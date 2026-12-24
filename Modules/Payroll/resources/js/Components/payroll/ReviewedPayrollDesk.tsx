import { Button } from '@/components/design-system/Button';
import { HelpTip } from '@/components/design-system/HelpTip';
import { Panel } from '@/components/design-system/Panel';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { useEffect, useState, type FormEvent } from 'react';
import {
    params,
    reviewedRequest,
    type EmployerVersion,
    type PayrollDiscovery,
    type PayrollHistory,
    type ReviewedEstimate,
    type VersionSelection,
} from './reviewed-payroll';

function message(cause: unknown) {
    return cause instanceof Error
        ? cause.message
        : 'The estimate request could not be completed. Try again.';
}
function mergeById<T extends { id: number }>(old: T[], next: T[]) {
    return Array.from(
        new Map([...old, ...next].map((row) => [row.id, row])).values(),
    );
}
function useHistory({
    base,
    entity,
    contract,
}: {
    base: string;
    entity: number;
    contract: number | null;
}) {
    const [answer, setAnswer] = useState<{
        contract: number;
        history?: PayrollHistory;
        error?: string;
    }>();
    useEffect(() => {
        if (!contract) return;
        const id = contract;
        const cancel = new AbortController();
        void reviewedRequest<PayrollHistory>(
            base + '/reviewed-estimates/contracts/' + id + params({ entity }),
            { signal: cancel.signal },
        ).then(
            (history) => {
                if (!cancel.signal.aborted)
                    setAnswer({ contract: id, history });
            },
            (cause: unknown) => {
                if (!cancel.signal.aborted)
                    setAnswer({ contract: id, error: message(cause) });
            },
        );
        return () => cancel.abort();
    }, [base, entity, contract]);
    return answer?.contract === contract ? answer : undefined;
}

export function ReviewedPayrollDesk({
    base,
    initial,
    canGovern,
    reviewEmployer,
    openUse,
}: {
    base: string;
    initial: PayrollDiscovery;
    canGovern: boolean;
    reviewEmployer: (version: EmployerVersion, currency: string) => void;
    openUse: (version: VersionSelection) => void;
}) {
    const { t } = useT();
    const f = useFormat();
    const [data, setData] = useState(initial);
    const [contract, setContract] = useState<number | null>(null);
    const [parameter, setParameter] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [reload, setReload] = useState(0);
    const entity = initial.entityId;
    const endpoint = base + '/reviewed-estimates/discovery';
    const history = useHistory({ base, entity, contract });
    const selected =
        data.selectedContract?.id === contract ? data.selectedContract : null;
    useEffect(() => {
        if (!contract) return;
        const id = contract;
        const cancel = new AbortController();
        void reviewedRequest<PayrollDiscovery>(
            endpoint +
                params({
                    entity,
                    assessment_date: initial.assessmentDate,
                    contract_id: id,
                }),
            { signal: cancel.signal },
        ).then(
            (next) => {
                if (!cancel.signal.aborted)
                    setData((old) => ({
                        ...old,
                        fiscalYearStartsOn: next.fiscalYearStartsOn,
                        fiscalYearEndsOn: next.fiscalYearEndsOn,
                        reason: next.reason,
                        selectedContract: next.selectedContract,
                        employerVersions: next.employerVersions,
                        nextEmployerBefore: next.nextEmployerBefore,
                    }));
            },
            (cause: unknown) => {
                if (!cancel.signal.aborted) setError(message(cause));
            },
        );
        return () => cancel.abort();
    }, [contract, endpoint, entity, initial.assessmentDate, reload]);
    async function more(kind: 'contracts' | 'parameters' | 'employers') {
        if (busy) return;
        const afterContract =
            kind === 'contracts' ? data.nextContractAfter : null;
        const afterParameter =
            kind === 'parameters' ? data.nextParameterAfter : null;
        const beforeEmployer =
            kind === 'employers' ? data.nextEmployerBefore : null;
        if (!afterContract && !afterParameter && !beforeEmployer) return;
        setBusy(true);
        setError('');
        try {
            const query = params({
                entity,
                assessment_date: initial.assessmentDate,
                ...(afterContract !== null
                    ? { after_contract: afterContract }
                    : {}),
                ...(afterParameter !== null
                    ? { after_parameter: afterParameter }
                    : {}),
                ...(beforeEmployer !== null && contract !== null
                    ? { contract_id: contract, before_employer: beforeEmployer }
                    : {}),
            });
            const next = await reviewedRequest<PayrollDiscovery>(
                endpoint + query,
                {
                    signal: new AbortController().signal,
                },
            );
            setData((old) =>
                kind === 'contracts'
                    ? {
                          ...old,
                          contracts: mergeById(old.contracts, next.contracts),
                          nextContractAfter: next.nextContractAfter,
                      }
                    : kind === 'parameters'
                      ? {
                            ...old,
                            parameters: mergeById(
                                old.parameters,
                                next.parameters,
                            ),
                            nextParameterAfter: next.nextParameterAfter,
                        }
                      : {
                            ...old,
                            employerVersions: mergeById(
                                old.employerVersions,
                                next.employerVersions,
                            ),
                            nextEmployerBefore: next.nextEmployerBefore,
                        },
            );
        } catch (cause) {
            setError(message(cause));
        } finally {
            setBusy(false);
        }
    }
    const candidate = data.parameters.find(
        (row) => row.code === parameter && row.state === 'candidate',
    );
    function choose(next: number | null) {
        setError('');
        setContract(next);
        setData((old) => ({
            ...old,
            selectedContract: null,
            employerVersions: [],
            nextEmployerBefore: null,
        }));
    }
    return (
        <div className="payroll-estimate-stack">
            <Panel title={t('Component estimate')}>
                <p>
                    {t('Fiscal year')}:{' '}
                    {data.fiscalYearStartsOn && data.fiscalYearEndsOn
                        ? `${f.date(data.fiscalYearStartsOn)} – ${f.date(data.fiscalYearEndsOn)}`
                        : t('Fiscal year not recorded')}{' '}
                    <HelpTip label={t('About fiscal years')}>
                        {t(
                            'This follows the employer entity’s financial calendar, not a payroll run period.',
                        )}
                    </HelpTip>
                </p>
                {data.reason && (
                    <p>
                        {t(
                            data.reason === 'fiscal_year_unavailable'
                                ? 'The fiscal year is not recorded for this date.'
                                : data.reason === 'fiscal_year_boundary'
                                  ? 'Choose an assessment date in the current fiscal year.'
                                  : 'Payroll estimates are unavailable.',
                        )}
                    </p>
                )}
                {error && (
                    <div>
                        <p role="alert">{t(error)}</p>
                        {contract && (
                            <Button
                                size="sm"
                                onClick={() => {
                                    setError('');
                                    setReload((n) => n + 1);
                                }}
                            >
                                {t('Refresh')}
                            </Button>
                        )}
                    </div>
                )}
                <div className="payroll-reviewed-fields">
                    <label>
                        {t('Employment contract')}
                        <select
                            value={contract ?? ''}
                            disabled={busy}
                            onChange={(e) =>
                                choose(
                                    e.target.value
                                        ? Number(e.target.value)
                                        : null,
                                )
                            }
                        >
                            <option value="">{t('Choose a contract')}</option>
                            {data.contracts.map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.name} · #{item.id}
                                    {item.state === 'history_only'
                                        ? ' · ' + t('History only')
                                        : ''}
                                </option>
                            ))}
                        </select>
                    </label>
                    {data.nextContractAfter !== null && (
                        <Button
                            size="sm"
                            onClick={() => void more('contracts')}
                            loading={busy}
                        >
                            {t('More contracts')}
                        </Button>
                    )}
                </div>
                {!data.contracts.length && (
                    <p>
                        {t(
                            'No contracts have an employer recorded for this entity.',
                        )}
                    </p>
                )}
                {selected && selected.state !== 'candidate' && !data.reason && (
                    <p>
                        {t(
                            selected.state === 'history_only'
                                ? 'History only'
                                : 'No activated employer covers this assessment date.',
                        )}
                    </p>
                )}
                {selected?.state === 'candidate' && !data.reason && (
                    <div className="payroll-reviewed-fields">
                        <label>
                            {t('Parameter')}
                            <select
                                value={parameter}
                                disabled={busy}
                                onChange={(e) => setParameter(e.target.value)}
                            >
                                <option value="">
                                    {t('Choose a parameter')}
                                </option>
                                {data.parameters
                                    .filter((row) => row.state === 'candidate')
                                    .map((row) => (
                                        <option key={row.id} value={row.code}>
                                            {row.label} · {row.code}
                                        </option>
                                    ))}
                            </select>
                        </label>
                        {data.nextParameterAfter !== null && (
                            <Button
                                size="sm"
                                onClick={() => void more('parameters')}
                                loading={busy}
                            >
                                {t('More parameters')}
                            </Button>
                        )}
                    </div>
                )}
                {selected?.state === 'candidate' &&
                    !data.reason &&
                    !data.parameters.some(
                        (row) => row.state === 'candidate',
                    ) && (
                        <p>
                            {t(
                                'No activated parameter covers this assessment date.',
                            )}
                        </p>
                    )}
                {canGovern &&
                    data.selectedContract?.id === contract &&
                    data.employerVersions.length > 0 && (
                        <details className="payroll-estimate-history">
                            <summary>{t('Employer versions')}</summary>
                            <ul className="payroll-reviewed-list">
                                {data.employerVersions.map((version) => (
                                    <li key={version.id}>
                                        <strong>{version.evidenceLabel}</strong>
                                        <span>
                                            {f.date(version.effectiveFrom)}
                                            {version.effectiveTo
                                                ? ' – ' +
                                                  f.date(version.effectiveTo)
                                                : ''}
                                        </span>
                                        <Button
                                            size="sm"
                                            variant="ghost"
                                            onClick={() =>
                                                reviewEmployer(
                                                    version,
                                                    data.currency,
                                                )
                                            }
                                        >
                                            {t('Review employer')}
                                        </Button>
                                        <Button
                                            size="sm"
                                            variant="ghost"
                                            onClick={() =>
                                                openUse({
                                                    kind: 'employers',
                                                    id: version.id,
                                                    label: version.evidenceLabel,
                                                    effectiveFrom:
                                                        version.effectiveFrom,
                                                    effectiveTo:
                                                        version.effectiveTo,
                                                })
                                            }
                                        >
                                            {t('Use for payroll estimates')}
                                        </Button>
                                    </li>
                                ))}
                            </ul>
                            {data.nextEmployerBefore !== null && (
                                <Button
                                    size="sm"
                                    onClick={() => void more('employers')}
                                    loading={busy}
                                >
                                    {t('Load more')}
                                </Button>
                            )}
                        </details>
                    )}
            </Panel>
            {contract !== null && !history && (
                <p role="status">{t('Loading estimate settings…')}</p>
            )}
            {history?.error && <p role="alert">{t(history.error)}</p>}
            {contract !== null && history?.history && selected && (
                <EstimateHistory
                    key={contract}
                    initial={history.history}
                    endpoint={
                        base + '/reviewed-estimates/contracts/' + contract
                    }
                    entity={entity}
                    assessment={initial.assessmentDate}
                    code={
                        selected.state === 'candidate' && !data.reason
                            ? candidate?.code
                            : undefined
                    }
                />
            )}
        </div>
    );
}

function EstimateHistory({
    initial,
    endpoint,
    entity,
    assessment,
    code,
}: {
    initial: PayrollHistory;
    endpoint: string;
    entity: number;
    assessment: string;
    code?: string;
}) {
    const { t } = useT();
    const f = useFormat();
    const [data, setData] = useState(initial);
    const [filter, setFilter] = useState('');
    const [year, setYear] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [notice, setNotice] = useState(false);
    async function read(fiscalYear: string, before?: number) {
        if (busy) return;
        setBusy(true);
        setError('');
        setNotice(false);
        try {
            const next = await reviewedRequest<PayrollHistory>(
                endpoint +
                    params({
                        entity,
                        ...(fiscalYear
                            ? { fiscal_year_starts_on: fiscalYear }
                            : {}),
                        ...(before ? { before } : {}),
                    }),
                { signal: new AbortController().signal },
            );
            setData((old) =>
                before
                    ? {
                          ...next,
                          estimates: mergeById(old.estimates, next.estimates),
                      }
                    : next,
            );
            setYear(fiscalYear);
        } catch (cause) {
            setError(message(cause));
        } finally {
            setBusy(false);
        }
    }
    async function record(event: FormEvent) {
        event.preventDefault();
        if (busy || !code) return;
        setBusy(true);
        setError('');
        setNotice(false);
        try {
            const result = await reviewedRequest<{
                estimate: ReviewedEstimate;
            }>(endpoint, {
                body: { entity, assessment_date: assessment, code },
            });
            if (!year || result.estimate.fiscalYearStartsOn === year)
                setData((old) => ({
                    ...old,
                    estimates: mergeById([result.estimate], old.estimates),
                }));
            setNotice(true);
        } catch (cause) {
            setError(message(cause));
        } finally {
            setBusy(false);
        }
    }
    return (
        <Panel title={t('Estimate history')}>
            {code && (
                <form onSubmit={(event) => void record(event)}>
                    <Button
                        type="submit"
                        variant="primary"
                        size="sm"
                        loading={busy}
                    >
                        {t('Record estimate')}
                    </Button>
                </form>
            )}
            {notice && <p role="status">{t('Estimate saved.')}</p>}
            {error && <p role="alert">{t(error)}</p>}
            <form
                className="payroll-reviewed-fields"
                onSubmit={(e) => {
                    e.preventDefault();
                    void read(filter);
                }}
            >
                <label>
                    {t('Fiscal year start')}
                    <input
                        type="date"
                        value={filter}
                        disabled={busy}
                        onChange={(e) => setFilter(e.target.value)}
                    />
                </label>
                <Button size="sm" type="submit" disabled={busy}>
                    {t('Apply filter')}
                </Button>
                <Button
                    size="sm"
                    variant="ghost"
                    onClick={() => {
                        setFilter('');
                        void read('');
                    }}
                    disabled={busy}
                >
                    {t('All years')}
                </Button>
            </form>
            {!data.estimates.length && <p>{t('No saved estimates.')}</p>}
            {data.estimates.map((row) => (
                <section key={row.id} className="payroll-estimate-result">
                    <h3>
                        {row.code} · {f.date(row.assessmentDate)}
                    </h3>
                    <dl className="payroll-estimate-plain">
                        <div>
                            <dt>{t('Contract base')}</dt>
                            <dd>
                                {f.decimal(row.base)} {row.currency}
                            </dd>
                        </div>
                        <div>
                            <dt>{t('Parameter value')}</dt>
                            <dd>
                                {f.decimal(row.value)}{' '}
                                {row.calculationBasis.method === 'fixed'
                                    ? row.currency
                                    : '%'}
                            </dd>
                        </div>
                        <div>
                            <dt>{t('Estimated component amount')}</dt>
                            <dd>
                                {f.decimal(row.amount)} {row.currency}
                            </dd>
                        </div>
                    </dl>
                    <p>
                        {t('Fiscal year')}: {f.date(row.fiscalYearStartsOn)} –{' '}
                        {f.date(row.fiscalYearEndsOn)}
                    </p>
                    <p>
                        {t('Employer version')}:{' '}
                        {row.calculationBasis.employer_version_id} ·{' '}
                        {t('Parameter version')}:{' '}
                        {row.calculationBasis.parameter_version_id}
                    </p>
                </section>
            ))}
            {data.nextBefore && (
                <Button
                    size="sm"
                    disabled={busy}
                    onClick={() =>
                        void read(year, data.nextBefore ?? undefined)
                    }
                >
                    {t('Load more')}
                </Button>
            )}
        </Panel>
    );
}
