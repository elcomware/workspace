import { Button } from '@/components/design-system/Button';
import { useT } from '@/lib/i18n';
import { submissionHeaders } from '@/pages/site/lib/submission';
import { Copy } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

export function EnquiryLinkDialog({
    endpoint,
    name,
    onClose,
}: {
    endpoint: string;
    name: string;
    onClose: () => void;
}) {
    const { locale, t } = useT();
    const [language, setLanguage] = useState<'en' | 'fr'>(
        locale === 'fr' ? 'fr' : 'en',
    );
    const [busy, setBusy] = useState(false);
    const [link, setLink] = useState('');
    const [status, setStatus] = useState('');
    const [error, setError] = useState('');
    const modal = useRef<HTMLDialogElement>(null);
    const input = useRef<HTMLInputElement>(null);

    useEffect(() => {
        const dialog = modal.current!;
        dialog.showModal();
        return () => dialog.close();
    }, []);

    async function generate() {
        setBusy(true);
        setError('');
        setStatus('');
        setLink('');
        try {
            const response = await fetch(endpoint, {
                method: 'POST',
                headers: submissionHeaders(),
                body: JSON.stringify({ locale: language }),
                signal: AbortSignal.timeout(12000),
            });
            if (response.status === 422) {
                setError(
                    t(
                        'Only a ready campaign within its scheduled dates can have a public enquiry link.',
                    ),
                );
                return;
            }
            if (!response.ok) throw Error();
            const body: { path?: unknown } = await response.json();
            if (typeof body.path !== 'string') throw Error();
            const path = new URL(body.path, window.location.origin);
            const code = path.searchParams.get('campaign');
            if (
                path.origin !== window.location.origin ||
                path.pathname !== '/' + language + '/contact' ||
                !code ||
                !/^[0-9a-f-]{36}$/i.test(code)
            )
                throw Error();
            setLink(
                window.location.origin + path.pathname + '?campaign=' + code,
            );
            setStatus(t('Link ready to copy.'));
        } catch {
            setError(
                t('Could not prepare the enquiry link. Please try again.'),
            );
        } finally {
            setBusy(false);
        }
    }

    async function copy() {
        try {
            await navigator.clipboard.writeText(link);
            setStatus(t('Link copied.'));
        } catch {
            input.current?.focus();
            input.current?.select();
            setStatus(t('The link is selected. Copy it manually.'));
        }
    }

    return (
        <dialog
            className="mk-enquiry-dialog"
            ref={modal}
            aria-labelledby="mk-enquiry-link-title"
            onCancel={(event) => {
                event.preventDefault();
                if (!busy) onClose();
            }}
        >
            <form
                onSubmit={(event) => {
                    event.preventDefault();
                    if (!busy) void generate();
                }}
            >
                <header>
                    <h2 id="mk-enquiry-link-title">
                        {t('Public enquiry link')}
                    </h2>
                </header>
                <p>
                    <strong>{name}</strong>
                </p>
                <p>
                    {t(
                        'Share this link to attach enquiries to this campaign while it is active.',
                    )}
                </p>
                <div
                    className="mk-link-language"
                    role="group"
                    aria-labelledby="mk-link-language-label"
                >
                    <span id="mk-link-language-label">
                        {t('Link language')}
                    </span>
                    <div>
                        {(['en', 'fr'] as const).map((option) => (
                            <Button
                                key={option}
                                lang={option}
                                aria-pressed={language === option}
                                disabled={busy}
                                onClick={() => {
                                    if (option === language) return;
                                    setLanguage(option);
                                    setLink('');
                                    setStatus('');
                                    setError('');
                                }}
                            >
                                {option === 'en' ? 'English' : 'Français'}
                            </Button>
                        ))}
                    </div>
                </div>
                {link && (
                    <label>
                        {t('Public enquiry link')}
                        <input
                            ref={input}
                            type="url"
                            dir="ltr"
                            value={link}
                            readOnly
                            onFocus={(event) => event.currentTarget.select()}
                        />
                    </label>
                )}
                {error && (
                    <p role="alert" className="op-error">
                        {error}
                    </p>
                )}
                <p role="status" hidden={!status}>
                    {status}
                </p>
                <footer>
                    <Button onClick={onClose} disabled={busy}>
                        {t('Close')}
                    </Button>
                    {link ? (
                        <Button variant="primary" onClick={() => void copy()}>
                            <Copy size={16} aria-hidden="true" />{' '}
                            {t('Copy link')}
                        </Button>
                    ) : (
                        <Button type="submit" variant="primary" loading={busy}>
                            {t('Prepare link')}
                        </Button>
                    )}
                </footer>
            </form>
        </dialog>
    );
}
