import { Input } from '@/components/ui/input';
import { Button } from '@/components/design-system/Button';
import { StatusChip } from '@/components/design-system/Controls';
import { HelpTip } from '@/components/design-system/HelpTip';
import { Panel } from '@/components/design-system/Panel';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { useEffect, useState } from 'react';

type Status = {
    provider: 'hubspot';
    state:
        | 'not_configured'
        | 'disconnected'
        | 'connected'
        | 'reauthorization_required';
    displayName: string | null;
    lastVerifiedAt: string | null;
    canDisconnect: boolean;
    companyPreview:
        | 'not_available'
        | 'needs_consent'
        | 'ready'
        | 'reconnect_required';
    connectionRevision: number | null;
};

function csrfToken() {
    const token = document.cookie
        .split('; ')
        .find((part) => part.startsWith('XSRF-TOKEN='));
    return decodeURIComponent(token?.slice(11) ?? '');
}

class RequestFailure extends Error {
    constructor(readonly status: number) {
        super();
    }
}

async function request<T>(
    path: string,
    method: 'GET' | 'POST' | 'DELETE',
    signal?: AbortSignal,
    body?: Record<string, boolean | number | string>,
): Promise<T> {
    const common = { signal, cache: 'no-store' as const };
    const response =
        method === 'POST'
            ? await fetch(path, {
                  ...common,
                  method: 'POST',
                  body: body ? JSON.stringify(body) : undefined,
                  headers: {
                      Accept: 'application/json',
                      'X-XSRF-TOKEN': csrfToken(),
                      ...(body ? { 'Content-Type': 'application/json' } : {}),
                  },
              })
            : await fetch(path, {
                  ...common,
                  method,
                  headers: {
                      Accept: 'application/json',
                      ...(method === 'DELETE'
                          ? { 'X-XSRF-TOKEN': csrfToken() }
                          : {}),
                  },
              });
    if (!response.ok) throw new RequestFailure(response.status);

    return (await response.json()) as T;
}

export function HubSpotConnection({
    organizationSlug,
    canManage,
}: {
    organizationSlug: string;
    canManage: boolean;
}) {
    return canManage ? (
        <ConnectionCard
            key={organizationSlug}
            organizationSlug={organizationSlug}
        />
    ) : null;
}

function ConnectionCard({ organizationSlug }: { organizationSlug: string }) {
    const { t } = useT();
    const formatter = useFormat();
    const endpoint = `/work/${encodeURIComponent(organizationSlug)}/integrations/connections/hubspot`;
    const [data, setData] = useState<Status>();
    const [error, setError] = useState(false);
    const [pending, setPending] = useState(false);
    const [confirm, setConfirm] = useState(false);
    const [attempt, setAttempt] = useState(0);

    useEffect(() => {
        const controller = new AbortController();
        request<Status>(endpoint, 'GET', controller.signal)
            .then(setData)
            .catch(() => {
                if (!controller.signal.aborted) setError(true);
            });
        return () => controller.abort();
    }, [endpoint, attempt]);

    async function connect(companyPreview = false) {
        setError(false);
        setPending(true);
        try {
            const reply = await request<{ authorizationUrl: string }>(
                endpoint + '/connect',
                'POST',
                undefined,
                { companyPreview },
            );
            const url = new URL(reply.authorizationUrl);
            if (
                url.origin !== 'https://app.hubspot.com' ||
                url.pathname !== '/oauth/authorize'
            )
                throw new Error();
            window.location.assign(url.href);
        } catch {
            setError(true);
            setPending(false);
        }
    }

    async function disconnect() {
        setError(false);
        setPending(true);
        try {
            setData(await request<Status>(endpoint, 'DELETE'));
            setConfirm(false);
        } catch {
            setError(true);
        } finally {
            setPending(false);
        }
    }

    const status = {
        not_configured: t('Needs setup'),
        disconnected: t('Not connected'),
        connected: t('Connected'),
        reauthorization_required: t('Reconnect required'),
    };
    return (
        <Panel
            title="HubSpot"
            actions={
                data ? <StatusChip value={status[data.state]} /> : undefined
            }
        >
            <div className="grid gap-2">
                {error && (
                    <p role="alert">
                        {t('Could not update HubSpot.')}
                        {!data && (
                            <Button
                                type="button"
                                onClick={() => {
                                    setError(false);
                                    setAttempt(attempt + 1);
                                }}
                            >
                                {t('Try again')}
                            </Button>
                        )}
                    </p>
                )}
                {!data && !error && <p role="status">{t('Loading…')}</p>}
                {data?.state === 'not_configured' && (
                    <p>
                        {t('HubSpot is not configured for this installation.')}
                    </p>
                )}
                {data?.displayName && (
                    <p className="break-words">
                        {data.displayName}
                        {data.lastVerifiedAt && (
                            <>
                                {' '}
                                ·{' '}
                                {t('Checked :date', {
                                    date: formatter.date(data.lastVerifiedAt),
                                })}
                            </>
                        )}
                    </p>
                )}
                {data && !confirm && (
                    <div className="flex flex-wrap items-center gap-2">
                        {data.state !== 'not_configured' && (
                            <Button
                                type="button"
                                variant="primary"
                                disabled={pending}
                                onClick={() => void connect()}
                            >
                                {data.state === 'connected'
                                    ? t('Change account')
                                    : data.state === 'reauthorization_required'
                                      ? t('Reconnect HubSpot')
                                      : t('Connect HubSpot')}
                            </Button>
                        )}
                        {data.canDisconnect && (
                            <>
                                <Button
                                    type="button"
                                    disabled={pending}
                                    onClick={() => setConfirm(true)}
                                >
                                    {t('Disconnect')}
                                </Button>
                                <HelpTip label={t('Disconnect')}>
                                    {t(
                                        'This disconnects only this workspace. Manage app access in HubSpot.',
                                    )}
                                </HelpTip>
                            </>
                        )}
                    </div>
                )}
                {!confirm && data?.companyPreview === 'needs_consent' && (
                    <div className="flex flex-wrap items-center gap-2 border-t pt-2">
                        <Button
                            type="button"
                            disabled={pending}
                            onClick={() => void connect(true)}
                        >
                            {t('Allow company previews')}
                        </Button>
                        <HelpTip label={t('Allow company previews')}>
                            {t(
                                'Authorize HubSpot to read a company name and domain by record ID. No records are imported or changed.',
                            )}
                        </HelpTip>
                    </div>
                )}
                {!confirm && data?.companyPreview === 'reconnect_required' && (
                    <div>
                        <Button
                            type="button"
                            disabled={pending}
                            onClick={() => void connect(true)}
                        >
                            {t('Reconnect company previews')}
                        </Button>
                    </div>
                )}
                {!confirm &&
                    data?.companyPreview === 'ready' &&
                    data.connectionRevision !== null && (
                        <CompanyPreview
                            key={data.connectionRevision}
                            endpoint={endpoint}
                            generation={data.connectionRevision}
                            connectionBusy={pending}
                            onStale={() => setAttempt((value) => value + 1)}
                        />
                    )}
                {confirm && (
                    <div className="grid gap-2">
                        <p>{t('Disconnect HubSpot from this workspace?')}</p>
                        <div className="flex flex-wrap gap-2">
                            <Button
                                type="button"
                                disabled={pending}
                                onClick={() => setConfirm(false)}
                            >
                                {t('Cancel')}
                            </Button>
                            <Button
                                type="button"
                                variant="primary"
                                disabled={pending}
                                onClick={() => void disconnect()}
                            >
                                {t('Disconnect')}
                            </Button>
                        </div>
                    </div>
                )}
            </div>
        </Panel>
    );
}

type Company = { id: string; name: string | null; domain: string | null };

function CompanyPreview({
    endpoint,
    generation,
    connectionBusy,
    onStale,
}: {
    endpoint: string;
    generation: number;
    connectionBusy: boolean;
    onStale: () => void;
}) {
    const { t } = useT();
    const [id, setId] = useState('');
    const [pending, setPending] = useState(false);
    const [company, setCompany] = useState<Company>();
    const [error, setError] = useState<'not_found' | 'unavailable'>();
    const valid = /^[1-9]\d{0,19}$/.test(id.trim());
    async function preview() {
        if (!valid || pending || connectionBusy) return;
        setPending(true);
        setCompany(undefined);
        setError(undefined);
        try {
            setCompany(
                await request<Company>(
                    endpoint + '/company-preview',
                    'POST',
                    undefined,
                    {
                        companyId: id.trim(),
                        connectionRevision: generation,
                    },
                ),
            );
        } catch (failure) {
            if (failure instanceof RequestFailure && failure.status === 409) {
                onStale();
            }
            setError(
                failure instanceof RequestFailure && failure.status === 404
                    ? 'not_found'
                    : 'unavailable',
            );
        } finally {
            setPending(false);
        }
    }

    return (
        <form
            className="grid gap-2 border-t pt-2"
            onSubmit={(event) => {
                event.preventDefault();
                void preview();
            }}
        >
            <div className="flex items-center gap-2">
                <label htmlFor="hubspot-company-record">
                    {t('Company record ID')}
                </label>
                <HelpTip label={t('Company record ID')}>
                    {t(
                        'Use the record ID shown in HubSpot. Only the name and domain are displayed.',
                    )}
                </HelpTip>
            </div>
            <div className="flex flex-wrap gap-2">
                <Input
                    id="hubspot-company-record"
                    inputMode="numeric"
                    maxLength={20}
                    autoComplete="off"
                    value={id}
                    disabled={pending || connectionBusy}
                    onChange={(event) => {
                        setId(event.target.value);
                        setCompany(undefined);
                        setError(undefined);
                    }}
                />
                <Button
                    type="submit"
                    disabled={!valid || pending || connectionBusy}
                >
                    {pending ? t('Loading…') : t('Preview company')}
                </Button>
            </div>
            {error && (
                <p role="alert">
                    {error === 'not_found'
                        ? t('Company not found in this HubSpot account.')
                        : t('Could not preview this company.')}
                </p>
            )}
            {company && (
                <div role="status" className="grid break-words">
                    <strong>{company.name ?? t('Unnamed company')}</strong>
                    {company.domain && <span>{company.domain}</span>}
                </div>
            )}
        </form>
    );
}
