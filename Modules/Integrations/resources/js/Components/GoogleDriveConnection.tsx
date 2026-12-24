import { Button } from '@/components/design-system/Button';
import { Combobox, StatusChip } from '@/components/design-system/Controls';
import { HelpTip } from '@/components/design-system/HelpTip';
import { Panel } from '@/components/design-system/Panel';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { useEffect, useState } from 'react';

type Status = {
    provider: 'google';
    state:
        | 'not_configured'
        | 'disconnected'
        | 'connected'
        | 'reauthorization_required';
    displayName: string | null;
    lastVerifiedAt: string | null;
    canDisconnect: boolean;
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
    body?: Record<string, number>,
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

export function GoogleDriveConnection({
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
    const endpoint = `/work/${encodeURIComponent(organizationSlug)}/integrations/connections/google`;
    const [data, setData] = useState<Status>();
    const [error, setError] = useState(false);
    const [pending, setPending] = useState(false);
    const [confirm, setConfirm] = useState(false);
    const [copyOpen, setCopyOpen] = useState(false);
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

    async function connect() {
        setError(false);
        setPending(true);
        try {
            const reply = await request<{ authorizationUrl: string }>(
                endpoint + '/connect',
                'POST',
            );
            const url = new URL(reply.authorizationUrl);
            if (
                url.origin !== 'https://accounts.google.com' ||
                url.pathname !== '/o/oauth2/v2/auth'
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
            title="Google Drive"
            actions={
                data ? <StatusChip value={status[data.state]} /> : undefined
            }
        >
            <div className="grid gap-2">
                {error && (
                    <p role="alert">
                        {t('Could not update Google Drive.')}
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
                        {t(
                            'Google Drive is not configured for this installation.',
                        )}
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
                        <Button
                            type="button"
                            variant="primary"
                            disabled={
                                pending || data.state === 'not_configured'
                            }
                            title={t(
                                data.state === 'connected'
                                    ? 'Change Google Drive account'
                                    : data.state === 'reauthorization_required'
                                      ? 'Reconnect Google Drive'
                                      : 'Connect Google Drive',
                            )}
                            onClick={() => void connect()}
                        >
                            <img
                                src="/brand/providers/google-drive.png"
                                className="drive-action-mark"
                                alt=""
                                width={24}
                                height={24}
                                aria-hidden="true"
                            />
                            {data.state === 'connected'
                                ? t('Change Google Drive account')
                                : data.state === 'reauthorization_required'
                                  ? t('Reconnect Google Drive')
                                  : t('Connect Google Drive')}
                        </Button>
                        {data.canDisconnect && (
                            <>
                                <Button
                                    type="button"
                                    disabled={pending}
                                    onClick={() => {
                                        setCopyOpen(false);
                                        setConfirm(true);
                                    }}
                                >
                                    {t('Disconnect')}
                                </Button>
                                <HelpTip label={t('Disconnect')}>
                                    {t(
                                        'This disconnects only this workspace. Manage account-wide access from your Google account.',
                                    )}
                                </HelpTip>
                            </>
                        )}
                    </div>
                )}
                {!confirm && data?.state === 'connected' && !copyOpen && (
                    <div>
                        <Button
                            type="button"
                            disabled={pending}
                            onClick={() => setCopyOpen(true)}
                            title={t('Copy to Google Drive')}
                        >
                            <img
                                src="/brand/providers/google-drive.png"
                                className="drive-action-mark"
                                alt=""
                                width={24}
                                height={24}
                                aria-hidden="true"
                            />
                            {t('Copy to Google Drive')}
                        </Button>
                    </div>
                )}
                {!confirm && data?.state === 'connected' && copyOpen && (
                    <CopyForm
                        endpoint={endpoint}
                        onClose={() => setCopyOpen(false)}
                    />
                )}
                {confirm && (
                    <div className="grid gap-2">
                        <p>
                            {t('Disconnect Google Drive from this workspace?')}
                        </p>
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

type Documents = {
    documents: {
        versionId: number;
        name: string;
        title: string;
        bytes: number;
    }[];
    destination: string;
    connectionRevision: number;
};

function CopyForm({
    endpoint,
    onClose,
}: {
    endpoint: string;
    onClose: () => void;
}) {
    const { t } = useT();
    const formatter = useFormat();
    const [choices, setChoices] = useState<Documents>();
    const [selected, setSelected] = useState('');
    const [pending, setPending] = useState(false);
    const [result, setResult] = useState<'error' | 'stale' | 'copied'>();
    useEffect(() => {
        const controller = new AbortController();
        request<Documents>(endpoint + '/documents', 'GET', controller.signal)
            .then(setChoices)
            .catch((error: unknown) => {
                if (!controller.signal.aborted) {
                    setResult(
                        error instanceof RequestFailure && error.status === 409
                            ? 'stale'
                            : 'error',
                    );
                }
            });
        return () => controller.abort();
    }, [endpoint]);

    const documents = (choices?.documents ?? []).map((document) => ({
        ...document,
        label: [
            document.title,
            document.name,
            document.bytes < 1000
                ? t(':size bytes', { size: formatter.number(document.bytes) })
                : t(':size KB', {
                      size: formatter.number(document.bytes / 1000, 1),
                  }),
        ].join(' · '),
    }));
    const options = documents.map(({ versionId, label }) => ({
        value: String(versionId),
        label: documents.some(
            (other) => other.versionId !== versionId && other.label === label,
        )
            ? label + ' · ' + t('Ref. :version', { version: String(versionId) })
            : label,
    }));
    const selectedOption = options.find((option) => option.value === selected);

    async function copy() {
        const choice = choices?.documents.find(
            (document) => String(document.versionId) === selected,
        );
        if (!choices || !choice || pending) return;
        setPending(true);
        setResult(undefined);
        try {
            await request(endpoint + '/copies', 'POST', undefined, {
                versionId: choice.versionId,
                connectionRevision: choices.connectionRevision,
            });
            setResult('copied');
        } catch (error) {
            setResult(
                error instanceof RequestFailure && error.status === 409
                    ? 'stale'
                    : 'error',
            );
        } finally {
            setPending(false);
        }
    }

    return (
        <div className="grid gap-2 border-t pt-2">
            {choices && (
                <>
                    <p className="break-words">
                        {t('Destination: My Drive · :account', {
                            account: choices.destination,
                        })}
                    </p>
                    {choices.documents.length ? (
                        <>
                            <Combobox
                                label={t('Published website document')}
                                options={options}
                                placeholder={t('Choose a document')}
                                value={selected}
                                onChange={(value) => {
                                    setSelected(value);
                                    setResult(undefined);
                                }}
                                disabled={pending || result === 'stale'}
                                required
                            />
                            {selectedOption && (
                                <p className="break-words">
                                    {t('Selected file: :file', {
                                        file: selectedOption.label,
                                    })}
                                </p>
                            )}
                        </>
                    ) : (
                        <p>
                            {t('No published PDF or Word documents available.')}
                        </p>
                    )}
                </>
            )}
            {!choices && !result && <p role="status">{t('Loading…')}</p>}
            {result === 'copied' && (
                <p role="status">{t('Copy saved in My Drive.')}</p>
            )}
            {result === 'stale' && (
                <p role="alert">
                    {t(
                        'The connection changed or expired. Check the Google account before trying again.',
                    )}
                </p>
            )}
            {result === 'error' && (
                <p role="alert">
                    {choices
                        ? t(
                              'The copy could not be confirmed. You can try the same file again without creating a second copy.',
                          )
                        : t('Could not load published documents.')}
                </p>
            )}
            <div className="flex flex-wrap gap-2">
                <Button type="button" disabled={pending} onClick={onClose}>
                    {result === 'copied' ? t('Done') : t('Cancel')}
                </Button>
                {choices && choices.documents.length > 0 && (
                    <Button
                        type="button"
                        variant="primary"
                        disabled={
                            !selected ||
                            pending ||
                            result === 'stale' ||
                            result === 'copied'
                        }
                        onClick={() => void copy()}
                    >
                        {pending ? t('Copying…') : t('Copy to My Drive')}
                    </Button>
                )}
            </div>
        </div>
    );
}
