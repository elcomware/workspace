export type ReviewReason =
    | 'disabled'
    | 'requires_postgresql'
    | 'archived_entity'
    | null;
export type Activation = {
    id: number;
    versionId: number;
    startsOn: string;
    endsOn: string;
    fiscalYearStartsOn: string;
    fiscalYearEndsOn: string;
    revokedAt: string | null;
};
export type ActivationState = {
    canActivate: boolean;
    fiscalYear: { start: string; end: string; startsOn: string } | null;
    reason: ReviewReason;
    activation: Activation | null;
};
export type PayrollContract = {
    id: number;
    name: string;
    frequency: string;
    currency: string;
    state: 'candidate' | 'history_only' | 'not_active';
    hasHistory: boolean;
};
export type Component = {
    id: number;
    code: string;
    label: string;
    state: 'candidate' | 'not_active';
};
export type EmployerVersion = {
    id: number;
    contractId: number;
    entityId: number;
    effectiveFrom: string;
    effectiveTo: string | null;
    evidenceLabel: string;
};
export type PayrollDiscovery = {
    entityId: number;
    currency: string;
    assessmentDate: string;
    fiscalYearStartsOn: string | null;
    fiscalYearEndsOn: string | null;
    reason: ReviewReason | 'fiscal_year_unavailable' | 'fiscal_year_boundary';
    contracts: PayrollContract[];
    selectedContract: PayrollContract | null;
    nextContractAfter: number | null;
    parameters: Component[];
    nextParameterAfter: string | null;
    employerVersions: EmployerVersion[];
    nextEmployerBefore: number | null;
};
export type ReviewedEstimate = {
    id: number;
    code: string;
    assessmentDate: string;
    fiscalYearStartsOn: string;
    fiscalYearEndsOn: string;
    currency: string;
    frequency: string;
    base: string;
    value: string;
    amount: string;
    calculationBasis: {
        method: 'fixed' | 'percent_of_base';
        employer_version_id: number;
        parameter_version_id: number;
    };
};
export type PayrollHistory = {
    reason: ReviewReason;
    estimates: ReviewedEstimate[];
    nextBefore: number | null;
};
export type VersionSelection = {
    kind: 'employers' | 'parameters';
    id: number;
    label: string;
    effectiveFrom: string;
    effectiveTo: string | null;
};
export const params = (values: Record<string, string | number>) =>
    '?' +
    new URLSearchParams(
        Object.entries(values).map(([key, value]) => [key, String(value)]),
    );
export class PayrollRequestError extends Error {
    constructor(
        readonly status: number,
        message = 'The estimate request could not be completed. Try again.',
    ) {
        super(message);
    }
}
export async function reviewedRequest<T>(
    url: string,
    options: { signal: AbortSignal } | { body: Record<string, unknown> },
): Promise<T> {
    const write = 'body' in options;
    const token = write
        ? document.cookie
              .split('; ')
              .find((row) => row.startsWith('XSRF-TOKEN='))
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
        body: write ? JSON.stringify(options.body) : undefined,
        cache: 'no-store',
    });
    if (!response.ok) {
        if (response.status === 422) {
            const data = (await response.json()) as {
                errors?: Record<string, string[]>;
            };
            throw new PayrollRequestError(
                422,
                Object.values(data.errors ?? {}).flat()[0],
            );
        }
        if (response.status === 403)
            throw new PayrollRequestError(
                403,
                'You no longer have access to payroll estimates.',
            );
        if (response.status === 404)
            throw new PayrollRequestError(
                404,
                'This estimate scope is unavailable.',
            );
        if (response.status === 409)
            throw new PayrollRequestError(
                409,
                'Payroll estimates are unavailable.',
            );
        throw new PayrollRequestError(response.status);
    }
    return (await response.json()) as T;
}
