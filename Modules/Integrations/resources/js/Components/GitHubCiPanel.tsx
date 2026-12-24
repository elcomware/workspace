import { Input } from '@/components/ui/input';
import { Button } from '@/components/design-system/Button';
import { HelpTip } from '@/components/design-system/HelpTip';
import { Panel } from '@/components/design-system/Panel';
import { useT } from '@/lib/i18n';
import { useEffect, useId, useRef, useState } from 'react';

type Result = {
    state:
        | 'not_configured'
        | 'unavailable'
        | 'no_run'
        | 'running'
        | 'passed'
        | 'failed';
    runUrl: string | null;
};

const labels = {
    not_configured: 'Not configured',
    unavailable: 'Unavailable',
    no_run: 'No matching run',
    running: 'Check running',
    passed: 'Check passed',
    failed: 'Check did not pass',
} as const;

export function GitHubCiPanel({ base }: { base: string }) {
    const { t } = useT();
    const id = useId();
    const endpoint = base + '/github/ci';
    const [configured, setConfigured] = useState<boolean>();
    const [sha, setSha] = useState('');
    const [result, setResult] = useState<Result>();
    const [busy, setBusy] = useState(false);
    const [statusError, setStatusError] = useState(false);
    const request = useRef<AbortController | null>(null);

    useEffect(() => {
        const controller = new AbortController();
        fetch(endpoint, {
            cache: 'no-store',
            headers: { Accept: 'application/json' },
            signal: controller.signal,
        })
            .then(async (response) => {
                if (!response.ok) throw new Error('Unavailable');
                const status: { configured: boolean } = await response.json();
                setConfigured(status.configured);
            })
            .catch(() => {
                if (!controller.signal.aborted) setStatusError(true);
            });

        return () => {
            controller.abort();
            request.current?.abort();
        };
    }, [endpoint]);

    const valid = /^[0-9a-f]{40}$/i.test(sha.trim());

    async function check() {
        if (!valid || busy) return;
        const controller = new AbortController();
        request.current?.abort();
        request.current = controller;
        setResult(undefined);
        setBusy(true);
        try {
            const xsrf = document.cookie
                .split('; ')
                .find((part) => part.startsWith('XSRF-TOKEN='));
            const response = await fetch(endpoint, {
                method: 'POST',
                cache: 'no-store',
                signal: controller.signal,
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': decodeURIComponent(xsrf?.slice(11) ?? ''),
                },
                body: JSON.stringify({ sha: sha.trim().toLowerCase() }),
            });
            if (!response.ok) throw new Error('Unavailable');
            const next: Result = await response.json();
            if (!controller.signal.aborted) setResult(next);
        } catch {
            if (!controller.signal.aborted)
                setResult({ state: 'unavailable', runUrl: null });
        } finally {
            if (!controller.signal.aborted) setBusy(false);
        }
    }

    return (
        <Panel
            title="GitHub"
            description={t(
                'Check a commit against the workflow approved for this workspace.',
            )}
        >
            {statusError ? (
                <p role="alert">{t('Unavailable')}</p>
            ) : configured === undefined ? (
                <p role="status">{t('Loading…')}</p>
            ) : !configured ? (
                <p>
                    {t('GitHub checks are not configured for this workspace.')}
                </p>
            ) : (
                <form
                    className="space-y-3"
                    onSubmit={(event) => {
                        event.preventDefault();
                        void check();
                    }}
                >
                    <div className="flex flex-wrap items-center gap-2">
                        <label htmlFor={id}>{t('Commit ID')}</label>
                        <HelpTip
                            label={t('Commit ID')}
                            ariaLabel={t('Help with the commit ID')}
                        >
                            {t('Paste the full 40-character ID from GitHub.')}
                        </HelpTip>
                    </div>
                    <Input
                        id={id}
                        value={sha}
                        maxLength={40}
                        required
                        autoComplete="off"
                        spellCheck={false}
                        disabled={busy}
                        onChange={(event) => {
                            setSha(event.target.value);
                            setResult(undefined);
                        }}
                    />
                    <Button
                        variant="primary"
                        type="submit"
                        loading={busy}
                        disabled={!valid || busy}
                    >
                        {t('Check workflow')}
                    </Button>
                    <div role="status">
                        {result && (
                            <p>
                                {t(labels[result.state])}
                                {result.runUrl && (
                                    <>
                                        {' · '}
                                        <a
                                            href={result.runUrl}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                        >
                                            {t('Open run on GitHub')}
                                        </a>
                                    </>
                                )}
                            </p>
                        )}
                    </div>
                </form>
            )}
        </Panel>
    );
}
