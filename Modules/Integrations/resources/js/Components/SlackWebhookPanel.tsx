import { useEffect, useId, useState } from 'react';
import { Button } from '@/components/design-system/Button';
import { HelpTip } from '@/components/design-system/HelpTip';
import { Panel } from '@/components/design-system/Panel';
import { useT } from '@/lib/i18n';

type Connection = {
    state: 'configured' | 'not_configured';
    destination: string | null;
    generation: number | null;
    lastTest: string | null;
};
const testText = 'Workspace Slack connection test.';

function csrf() {
    const cookie = document.cookie
        .split('; ')
        .find((part) => part.startsWith('XSRF-TOKEN='));
    return decodeURIComponent(cookie?.slice(11) ?? '');
}

export function SlackWebhookPanel({ base }: { base: string }) {
    const { t } = useT();
    const destinationId = useId();
    const [connection, setConnection] = useState<Connection>();
    const [destination, setDestination] = useState('');
    const [webhook, setWebhook] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState(false);
    const [preview, setPreview] = useState(false);
    const [attempt, setAttempt] = useState<string>();
    const [rotate, setRotate] = useState(false);
    const [disconnect, setDisconnect] = useState(false);
    const endpoint = `${base}/slack/configuration`;
    async function request(path: string, method = 'GET', body?: object) {
        const response = await fetch(path, {
            method,
            cache: 'no-store',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-XSRF-TOKEN': csrf(),
            },
            body: body ? JSON.stringify(body) : undefined,
        });
        if (!response.ok) throw new Error('request failed');
        return response.json();
    }
    useEffect(() => {
        let current = true;
        setConnection(undefined);
        setWebhook('');
        setDestination('');
        setError(false);
        setPreview(false);
        setAttempt(undefined);
        void request(endpoint)
            .then((data: Connection) => {
                if (current) setConnection(data);
            })
            .catch(() => {
                if (current) setError(true);
            });
        return () => {
            current = false;
        };
    }, [endpoint]);
    const save = async (remove = false) => {
        setBusy(true);
        setError(false);
        setPreview(false);
        try {
            const value: Connection = await request(
                endpoint,
                remove ? 'DELETE' : 'PUT',
                remove ? undefined : { destination, webhook_url: webhook },
            );
            setConnection(value);
            setRotate(false);
            setDisconnect(false);
            setAttempt(undefined);
        } catch {
            setError(true);
        } finally {
            setWebhook('');
            setBusy(false);
        }
    };
    const send = async () => {
        if (!attempt || !connection?.generation || busy) return;
        setBusy(true);
        setError(false);
        setPreview(false);
        try {
            const value: { state: string } = await request(
                `${base}/slack/tests`,
                'POST',
                { attempt, generation: connection.generation, confirmed: true },
            );
            setConnection({ ...connection, lastTest: value.state });
        } catch {
            setConnection({ ...connection, lastTest: 'unknown' });
        } finally {
            setAttempt(undefined);
            setBusy(false);
        }
    };
    const results: Record<string, string> = {
        delivered: t('Delivered'),
        failed: t('Delivery failed'),
        unknown: t('Delivery unknown'),
    };
    return (
        <Panel
            title={t('Slack connection')}
            description={t('Configure and test one Slack channel.')}
        >
            {error && (
                <p role="alert">
                    {t(
                        'Connection could not be updated. Check the settings and try again.',
                    )}
                </p>
            )}
            {!connection && !error && (
                <p role="status">{t('Loading connection…')}</p>
            )}
            {connection && (
                <div className="comm-native-connection">
                    <div className="comm-row">
                        <strong>
                            {connection.state === 'configured'
                                ? t('Configured')
                                : t('Not configured')}
                        </strong>
                        {connection.destination && (
                            <span>{connection.destination}</span>
                        )}
                    </div>
                    {connection.state === 'not_configured' || rotate ? (
                        <form
                            className="v11-fields"
                            onSubmit={(event) => {
                                event.preventDefault();
                                void save();
                            }}
                        >
                            <div className="v11-field">
                                <span>
                                    <label htmlFor={destinationId}>
                                        {t('Destination label')}
                                    </label>{' '}
                                    <HelpTip
                                        label={t('About destination label')}
                                    >
                                        {t(
                                            'Use the channel name where you created this webhook. The label is not verified by Slack.',
                                        )}
                                    </HelpTip>
                                </span>
                                <input
                                    id={destinationId}
                                    value={destination}
                                    onChange={(event) =>
                                        setDestination(event.target.value)
                                    }
                                    maxLength={81}
                                    placeholder="#enquiries"
                                    pattern="#[a-z0-9_-]+"
                                    required
                                    autoComplete="off"
                                />
                            </div>
                            <label className="v11-field">
                                {t('Slack webhook URL')}
                                <input
                                    type="password"
                                    value={webhook}
                                    onChange={(event) =>
                                        setWebhook(event.target.value)
                                    }
                                    required
                                    autoComplete="new-password"
                                    spellCheck={false}
                                />
                            </label>
                            <div className="comm-row">
                                <Button
                                    type="submit"
                                    variant="primary"
                                    loading={busy}
                                >
                                    {t('Save connection')}
                                </Button>
                                {rotate && (
                                    <Button
                                        onClick={() => {
                                            setRotate(false);
                                            setWebhook('');
                                        }}
                                        disabled={busy}
                                    >
                                        {t('Cancel')}
                                    </Button>
                                )}
                            </div>
                        </form>
                    ) : (
                        <>
                            <div className="comm-row">
                                <Button
                                    variant="primary"
                                    disabled={busy || disconnect}
                                    onClick={() => {
                                        setAttempt(crypto.randomUUID());
                                        setPreview(true);
                                    }}
                                >
                                    {t('Preview test')}
                                </Button>
                                <Button
                                    disabled={busy || preview}
                                    onClick={() => {
                                        setDestination(
                                            connection.destination ?? '',
                                        );
                                        setRotate(true);
                                    }}
                                >
                                    {t('Replace webhook')}
                                </Button>
                                <Button
                                    disabled={busy || preview}
                                    onClick={() => setDisconnect(true)}
                                >
                                    {t('Disconnect')}
                                </Button>
                            </div>
                            {preview && (
                                <div className="comm-example">
                                    <p>
                                        {t(
                                            'Send this test message to the configured Slack channel?',
                                        )}
                                    </p>
                                    <p>{testText}</p>
                                    <div className="comm-row">
                                        <Button
                                            variant="primary"
                                            loading={busy}
                                            onClick={() => void send()}
                                        >
                                            {t('Send test message')}
                                        </Button>
                                        <Button
                                            onClick={() => {
                                                setPreview(false);
                                                setAttempt(undefined);
                                            }}
                                        >
                                            {t('Cancel')}
                                        </Button>
                                    </div>
                                </div>
                            )}
                            {disconnect && (
                                <div className="comm-example">
                                    <p>
                                        {t(
                                            'Disconnect Slack? Messages already sent or in flight cannot be recalled.',
                                        )}
                                    </p>
                                    <div className="comm-row">
                                        <Button
                                            variant="danger"
                                            loading={busy}
                                            onClick={() => void save(true)}
                                        >
                                            {t('Disconnect')}
                                        </Button>
                                        <Button
                                            onClick={() => setDisconnect(false)}
                                        >
                                            {t('Cancel')}
                                        </Button>
                                    </div>
                                </div>
                            )}
                            {connection.lastTest && (
                                <p role="status">
                                    {t('Last test')}:{' '}
                                    {results[connection.lastTest] ??
                                        t('Delivery unknown')}
                                    {connection.lastTest === 'unknown' && (
                                        <>
                                            <br />
                                            {t(
                                                'Check Slack before sending another test.',
                                            )}
                                        </>
                                    )}
                                </p>
                            )}
                        </>
                    )}
                </div>
            )}
        </Panel>
    );
}
