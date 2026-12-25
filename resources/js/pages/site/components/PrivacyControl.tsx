import { useT } from '@/lib/i18n';
import {
    Cookie,
    LockKeyhole,
    ShieldCheck,
    SlidersHorizontal,
    X,
} from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import {
    readPrivacyPreferences,
    requiredOnly,
    storePrivacyPreferences,
    type PrivacyPreferences,
} from '../lib/privacy';
import type { Lang } from '../lib/model';
import './privacy-control.css';

type PolicySummary = { title: string; description: string | null };

export function PrivacyControl({
    lang,
    theme,
    onPreferenceChange,
}: {
    lang: Lang;
    theme: 'light' | 'dark';
    onPreferenceChange: (preferences: PrivacyPreferences) => void;
}) {
    const { t } = useT();
    const id = useId();
    const trigger = useRef<HTMLButtonElement>(null);
    const dialog = useRef<HTMLDialogElement>(null);
    const [open, setOpen] = useState(false);
    const [draft, setDraft] = useState<PrivacyPreferences>(requiredOnly);
    const [saved, setSaved] = useState<PrivacyPreferences>(requiredOnly);
    const [status, setStatus] = useState('');
    const [summary, setSummary] = useState<{
        lang: Lang;
        content: PolicySummary | null;
    } | null>(null);

    useEffect(() => {
        try {
            setSaved(readPrivacyPreferences(window.localStorage));
        } catch {
            // Access to localStorage itself can be blocked.
        }
    }, []);

    // Fetch only on request, only published summary fields, on our own origin.
    // The essential disclosures below work even if the policy request fails.
    useEffect(() => {
        if (!open || summary?.lang === lang) return;
        const controller = new AbortController();
        void fetch('/api/public/privacy/' + lang, {
            headers: { Accept: 'application/json' },
            signal: controller.signal,
        })
            .then((response) => (response.ok ? response.json() : null))
            .then((value: unknown) => {
                if (controller.signal.aborted) return;
                const content =
                    typeof value === 'object' &&
                    value !== null &&
                    'title' in value &&
                    typeof value.title === 'string' &&
                    'description' in value &&
                    (typeof value.description === 'string' ||
                        value.description === null)
                        ? { title: value.title, description: value.description }
                        : null;
                setSummary({ lang, content });
            })
            .catch(() => {
                if (!controller.signal.aborted)
                    setSummary({ lang, content: null });
            });
        return () => controller.abort();
    }, [open, lang, summary?.lang]);

    const show = () => {
        setStatus('');
        setDraft(saved);
        dialog.current?.showModal();
        setOpen(true);
    };
    const close = () => dialog.current?.close();
    const onClose = () => {
        setOpen(false);
        trigger.current?.focus();
    };
    const save = (preferences: PrivacyPreferences) => {
        let persisted = false;
        try {
            persisted = storePrivacyPreferences(
                window.localStorage,
                preferences,
                theme,
            );
        } catch {
            // The visitor still has a safe required-only default.
        }
        setSaved(preferences);
        setDraft(preferences);
        onPreferenceChange(preferences);
        setStatus(
            persisted
                ? t('Privacy preferences saved.')
                : t(
                      'Browser storage is unavailable. Your choice could not be remembered.',
                  ),
        );
        if (persisted) close();
    };

    return (
        <>
            <div className="site-privacy-control">
                <button
                    type="button"
                    ref={trigger}
                    className="site-privacy-trigger"
                    aria-label={t('Privacy & cookies')}
                    aria-haspopup="dialog"
                    aria-controls={id + '-dialog'}
                    onClick={show}
                >
                    <ShieldCheck
                        size={21}
                        strokeWidth={1.8}
                        aria-hidden="true"
                    />
                </button>
                <span className="site-privacy-hint" aria-hidden="true">
                    {t('Privacy & cookies')}
                </span>
                <span className="site-privacy-sr" role="status">
                    {status}
                </span>
            </div>
            <dialog
                ref={dialog}
                id={id + '-dialog'}
                className="site-privacy-dialog"
                aria-labelledby={id + '-title'}
                aria-describedby={id + '-intro'}
                onClose={onClose}
            >
                <div className="site-privacy-header">
                    <span className="site-privacy-mark">
                        <ShieldCheck
                            size={29}
                            strokeWidth={1.6}
                            aria-hidden="true"
                        />
                    </span>
                    <div>
                        <p className="site-privacy-kicker">
                            {t('Your choices')}
                        </p>
                        <h2 id={id + '-title'}>{t('Privacy & cookies')}</h2>
                    </div>
                    <button
                        type="button"
                        className="site-privacy-close"
                        aria-label={t('Close')}
                        onClick={close}
                    >
                        <X size={22} aria-hidden="true" />
                    </button>
                </div>
                <div className="site-privacy-body">
                    <p id={id + '-intro'}>
                        {t(
                            'Choose what this site remembers. Essential features always work.',
                        )}
                    </p>
                    <section className="site-privacy-option">
                        <span className="site-privacy-icon">
                            <LockKeyhole size={20} aria-hidden="true" />
                        </span>
                        <div>
                            <h3>{t('Essential storage')}</h3>
                            <p>
                                {t(
                                    'Protect sign-in and forms, carry a brief to the enquiry form, and remember your privacy choice.',
                                )}
                            </p>
                        </div>
                        <span className="site-privacy-always">
                            {t('Always on')}
                        </span>
                    </section>
                    <section className="site-privacy-option">
                        <span className="site-privacy-icon">
                            <SlidersHorizontal size={20} aria-hidden="true" />
                        </span>
                        <div>
                            <h3 id={id + '-appearance'}>
                                {t('Remember display preferences')}
                            </h3>
                            <p id={id + '-appearance-description'}>
                                {t(
                                    'Remember your light or dark theme for future visits. Off: current page only.',
                                )}
                            </p>
                        </div>
                        <button
                            type="button"
                            className="site-privacy-switch"
                            role="switch"
                            aria-checked={draft.rememberAppearance}
                            aria-labelledby={id + '-appearance'}
                            aria-describedby={id + '-appearance-description'}
                            onClick={() =>
                                setDraft({
                                    rememberAppearance:
                                        !draft.rememberAppearance,
                                })
                            }
                        >
                            <span />
                        </button>
                    </section>
                    <section className="site-privacy-option">
                        <span className="site-privacy-icon">
                            <Cookie size={20} aria-hidden="true" />
                        </span>
                        <div>
                            <h3>{t('Analytics and advertising')}</h3>
                            <p>
                                {t(
                                    'Optional tracking scripts are not enabled.',
                                )}
                            </p>
                        </div>
                        <span className="site-privacy-always">
                            {t('Not in use')}
                        </span>
                    </section>
                    <div className="site-privacy-policy">
                        <h3>{t('Your information')}</h3>
                        <p>
                            {t(
                                'Elcomware reviews submitted enquiries and applications. Free-tool downloads stay under your control.',
                            )}
                        </p>
                        {summary?.lang === lang &&
                            summary.content?.description && (
                                <p className="site-privacy-policy-note">
                                    {summary.content.description}
                                </p>
                            )}
                        <p>
                            {t(
                                'Enquiries may include the originating campaign or website.',
                            )}
                        </p>
                        <a href={'/' + lang + '/privacy/'}>
                            {t('Read the privacy policy')}
                        </a>
                        <a href={'/' + lang + '/contact/'}>{t('Contact')}</a>
                    </div>
                    {open && status && (
                        <p className="site-privacy-warning" role="status">
                            {status}
                        </p>
                    )}
                </div>
                <div className="site-privacy-actions">
                    <button
                        type="button"
                        className="site-privacy-action"
                        onClick={() => save(requiredOnly)}
                    >
                        {t('Required only')}
                    </button>
                    <button
                        type="button"
                        className="site-privacy-action site-privacy-primary"
                        onClick={() => save(draft)}
                    >
                        {t('Save preferences')}
                    </button>
                </div>
            </dialog>
        </>
    );
}
