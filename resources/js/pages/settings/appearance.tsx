import { makeFormatter, useFormat } from '@/lib/format';
import { Head, router, usePage } from '@inertiajs/react';
import { Monitor, Moon, Sun } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { useAppearance, type Appearance } from '@/hooks/use-appearance';

type AccountPreferences = {
    locale: string;
    timezone: string;
    time_format: string;
    inbox_badge: string;
    theme: Appearance;
};

type PageProps = {
    account?: AccountPreferences;
    locales: string[];
    timezones: string[];
};

const localeLabels: Record<string, string> = {
    'en-GB': 'English (UK)',
    'en-US': 'English (US)',
    'fr-TG': 'Français (Togo)',
    'fr-FR': 'Français (France)',
    'pt-PT': 'Português',
    'ar-EG': 'العربية',
};

export default function AppearanceSettings() {
    const formatter = useFormat();
    const { account, locales, timezones } = usePage<PageProps>().props;
    const { appearance, updateAppearance } = useAppearance();

    const [locale, setLocale] = useState(account?.locale || 'en-GB');
    const [timezone, setTimezone] = useState(
        account?.timezone || 'Africa/Lome',
    );
    const [timeFormat, setTimeFormat] = useState(account?.time_format || '24');
    const [inboxBadge, setInboxBadge] = useState(account?.inbox_badge || 'on');
    const [theme, setTheme] = useState<Appearance>(
        account?.theme || appearance,
    );
    const [saving, setSaving] = useState(false);
    const [error, report] = useState('');

    const previewDate = (() => {
        try {
            return makeFormatter(
                locale + '-u-hc-' + (timeFormat === '12' ? 'h12' : 'h23'),
                timezone,
                formatter.currency,
            ).dateTime(new Date());
        } catch {
            return 'Invalid timezone or locale';
        }
    })();

    const previewNumber = (() => {
        try {
            return makeFormatter(locale, timezone, formatter.currency).number(
                1250000,
            );
        } catch {
            return '1,250,000';
        }
    })();

    const selectTheme = (next: Appearance) => {
        setTheme(next);
        updateAppearance(next);
    };

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.patch(
            '/settings/appearance',
            {
                locale,
                timezone,
                time_format: timeFormat,
                inbox_badge: inboxBadge,
                theme,
            },
            {
                preserveScroll: true,
                onStart: () => {
                    report('');
                    setSaving(true);
                },
                onError: (errors) => report(Object.values(errors)[0]),
                onFinish: () => setSaving(false),
            },
        );
    };

    const themeChoices: { key: Appearance; label: string; Icon: typeof Sun }[] =
        [
            { key: 'light', label: 'Light', Icon: Sun },
            { key: 'dark', label: 'Dark', Icon: Moon },
            { key: 'system', label: 'System', Icon: Monitor },
        ];

    return (
        <>
            <Head title="Preferences" />

            <div>
                <h2>Preferences</h2>
                <p>Choose your theme, regional format and unread indicator.</p>
            </div>

            <form onSubmit={submit}>
                <div>
                    <small>Appearance</small>
                    <div
                        className="ac-photo account-themes"
                        role="group"
                        aria-label="Theme preference"
                        style={{ marginTop: '0.5rem' }}
                    >
                        {themeChoices.map(({ key, label, Icon }) => (
                            <button
                                key={key}
                                type="button"
                                aria-pressed={theme === key}
                                onClick={() => selectTheme(key)}
                            >
                                <Icon size={15} />
                                {label}
                            </button>
                        ))}
                    </div>
                </div>

                <div className="ac-fields">
                    <label htmlFor="pref-locale">
                        Regional format
                        <select
                            id="pref-locale"
                            value={locale}
                            onChange={(e) => setLocale(e.target.value)}
                        >
                            {locales.map((code) => (
                                <option key={code} value={code}>
                                    {localeLabels[code] ?? code} ({code})
                                </option>
                            ))}
                        </select>
                    </label>

                    <label htmlFor="pref-timezone">
                        Time zone
                        <select
                            id="pref-timezone"
                            value={timezone}
                            onChange={(e) => setTimezone(e.target.value)}
                        >
                            {timezones.map((tz) => (
                                <option key={tz} value={tz}>
                                    {tz.replaceAll('_', ' ')}
                                </option>
                            ))}
                        </select>
                    </label>

                    <label htmlFor="pref-time-format">
                        Time format
                        <select
                            id="pref-time-format"
                            value={timeFormat}
                            onChange={(e) => setTimeFormat(e.target.value)}
                        >
                            <option value="24">24-hour (14:30)</option>
                            <option value="12">12-hour (2:30 PM)</option>
                        </select>
                    </label>

                    <label htmlFor="pref-inbox-badge">
                        Inbox unread badge
                        <select
                            id="pref-inbox-badge"
                            value={inboxBadge}
                            onChange={(e) => setInboxBadge(e.target.value)}
                        >
                            <option value="on">Show unread indicator</option>
                            <option value="off">Hide unread indicator</option>
                        </select>
                    </label>
                </div>

                <div className="ac-note">
                    <strong>Local time and number format</strong>
                    <p>
                        {previewDate} · {previewNumber} FCFA
                    </p>
                </div>

                {error && (
                    <p role="alert" className="ac-error">
                        {error}
                    </p>
                )}
                <footer>
                    <button className="primary" type="submit" disabled={saving}>
                        {saving ? 'Saving…' : 'Save preferences'}
                    </button>
                </footer>
            </form>
        </>
    );
}
