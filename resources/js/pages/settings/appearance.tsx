import { makeFormatter, useFormat } from '@/lib/format';
import { Head, router, usePage } from '@inertiajs/react';
import { Monitor, Moon, Sun } from 'lucide-react';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import { useT } from '@/lib/i18n';
import { Combobox } from '@/components/design-system/Controls';
import { Button } from '@/components/design-system/Button';
import { HelpTip } from '@/components/design-system/HelpTip';
import {
    clearQuickAppearance,
    getQuickAppearance,
    useAppearance,
    type Appearance,
} from '@/hooks/use-appearance';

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
    const { t } = useT();
    const { account, auth, locales, timezones } = usePage<PageProps>().props;
    const userId = auth.user?.id;
    const { appearance, updateAppearance } = useAppearance();

    const [locale, setLocale] = useState(account?.locale || 'en-GB');
    const [timezone, setTimezone] = useState(
        account?.timezone || 'Africa/Lome',
    );
    const [timeFormat, setTimeFormat] = useState(account?.time_format || '24');
    const [inboxBadge, setInboxBadge] = useState(account?.inbox_badge || 'on');
    const theme = appearance;
    const [saving, setSaving] = useState(false);
    const [error, report] = useState('');
    // The account menu can save language while this page is open. Reflect
    // that server value without discarding other unsaved preference fields.
    useEffect(() => setLocale(account?.locale || 'en-GB'), [account?.locale]);
    // Prefer an explicit device selection on entry; otherwise use the saved
    // account theme. Do not reset the local form preview on every render.
    const syncedTheme = useRef<{ userId?: number; mode: Appearance } | null>(
        null,
    );
    useEffect(() => {
        const quick = userId === undefined ? null : getQuickAppearance(userId);
        const mode = quick ?? account?.theme;
        const synced = syncedTheme.current;
        if (mode && (synced?.mode !== mode || synced?.userId !== userId)) {
            syncedTheme.current = { userId, mode };
            if (appearance !== mode) updateAppearance(mode);
        }
    }, [account?.theme, appearance, updateAppearance, userId]);

    const previewDate = (() => {
        try {
            return makeFormatter(
                locale + '-u-hc-' + (timeFormat === '12' ? 'h12' : 'h23'),
                timezone,
                formatter.currency,
            ).dateTime(new Date());
        } catch {
            return t('Invalid timezone or locale');
        }
    })();

    const previewAmount = (() => {
        try {
            return makeFormatter(locale, timezone, formatter.currency).money(
                1250000,
            );
        } catch {
            return '—';
        }
    })();

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const quick = userId === undefined ? null : getQuickAppearance(userId);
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
                onSuccess: () => {
                    if (userId !== undefined) {
                        clearQuickAppearance(userId, quick);
                    }
                },
                onError: (errors) => report(Object.values(errors)[0]),
                onFinish: () => setSaving(false),
            },
        );
    };

    const themeChoices: { key: Appearance; label: string; Icon: typeof Sun }[] =
        [
            { key: 'light', label: t('Light'), Icon: Sun },
            { key: 'dark', label: t('Dark'), Icon: Moon },
            { key: 'system', label: t('System'), Icon: Monitor },
        ];

    return (
        <>
            <Head title={t('Preferences')} />
            <div className="suite-row">
                <h2>{t('Preferences')}</h2>
                <HelpTip
                    label={t('Preferences')}
                    ariaLabel={t('Help with :setting settings', {
                        setting: t('Preferences'),
                    })}
                >
                    {t(
                        'Choose your theme, regional format and unread indicator.',
                    )}
                </HelpTip>
            </div>
            <form className="ac-preferences" onSubmit={submit}>
                <div>
                    <div className="suite-row">
                        <strong>{t('Appearance')}</strong>
                        <HelpTip
                            label={t('Appearance')}
                            ariaLabel={t('Help with :setting settings', {
                                setting: t('Appearance'),
                            })}
                        >
                            {t(
                                'System follows your device. Save to update your account preference.',
                            )}
                        </HelpTip>
                    </div>
                    <div
                        className="ac-photo account-themes"
                        role="group"
                        aria-label={t('Theme preference')}
                    >
                        {themeChoices.map(({ key, label, Icon }) => (
                            <Button
                                key={key}
                                aria-pressed={theme === key}
                                onClick={() => updateAppearance(key)}
                            >
                                <Icon size={15} /> {label}
                            </Button>
                        ))}
                    </div>
                </div>
                <div className="ac-fields">
                    <div className="ac-pref-field">
                        <span className="ac-pref-label">
                            {t('Regional format')}
                        </span>
                        <Combobox
                            label={t('Regional format')}
                            value={locale}
                            onChange={setLocale}
                            options={locales.map((code) => ({
                                value: code,
                                label:
                                    (localeLabels[code] ?? code) +
                                    ' (' +
                                    code +
                                    ')',
                            }))}
                        />
                    </div>
                    <div className="ac-pref-field">
                        <span className="ac-pref-label">{t('Time zone')}</span>
                        <Combobox
                            label={t('Time zone')}
                            value={timezone}
                            onChange={setTimezone}
                            options={timezones.map((tz) => ({
                                value: tz,
                                label: tz.replaceAll('_', ' '),
                            }))}
                        />
                    </div>
                    <div className="ac-pref-field">
                        <span className="ac-pref-label">
                            {t('Time format')}
                        </span>
                        <Combobox
                            label={t('Time format')}
                            value={timeFormat}
                            onChange={setTimeFormat}
                            options={[
                                { value: '24', label: t('24-hour (14:30)') },
                                { value: '12', label: t('12-hour (2:30 PM)') },
                            ]}
                        />
                    </div>
                    <div className="ac-pref-field">
                        <span className="ac-pref-label">
                            {t('Inbox unread badge')}
                        </span>
                        <Combobox
                            label={t('Inbox unread badge')}
                            value={inboxBadge}
                            onChange={setInboxBadge}
                            options={[
                                {
                                    value: 'on',
                                    label: t('Show unread indicator'),
                                },
                                {
                                    value: 'off',
                                    label: t('Hide unread indicator'),
                                },
                            ]}
                        />
                    </div>
                </div>
                <div className="ac-note" aria-live="polite">
                    <strong>{t('Local time and number format')}</strong>
                    <p>
                        {previewDate} · {previewAmount}
                    </p>
                </div>
                {error && (
                    <p role="alert" className="ac-error">
                        {error}
                    </p>
                )}
                <footer>
                    <Button variant="primary" type="submit" loading={saving}>
                        {saving ? t('Saving…') : t('Save preferences')}
                    </Button>
                </footer>
            </form>
        </>
    );
}
