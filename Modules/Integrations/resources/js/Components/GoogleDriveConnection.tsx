import { Button } from '@/components/v11/Button';
import { StatusChip } from '@/components/v11/Controls';
import { HelpTip } from '@/components/v11/HelpTip';
import { Panel } from '@/components/v11/Panel';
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

async function request<T>(
    path: string,
    method: 'GET' | 'POST' | 'DELETE',
    signal?: AbortSignal,
): Promise<T> {
    const response = await fetch(path, {
        method,
        signal,
        cache: 'no-store',
        headers: {
            Accept: 'application/json',
            ...(method === 'GET' ? {} : { 'X-XSRF-TOKEN': csrfToken() }),
        },
    });
    if (!response.ok) throw new Error();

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
                                alt=""
                                width={20}
                                height={20}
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
                                    onClick={() => setConfirm(true)}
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
