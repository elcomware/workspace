import { Button } from '@/components/design-system/Button';
import { Combobox } from '@/components/design-system/Controls';
import { useT } from '@/lib/i18n';
import { usePage } from '@inertiajs/react';
import { Globe2 } from 'lucide-react';
import { useState } from 'react';
import {
    websiteLocale,
    websiteLocaleLabel,
    type WebsiteLocale,
} from './website-locale';

/** Independent language selector for opening a published public homepage. */
export function WebsiteLocaleNavigation({
    locales,
}: {
    locales: readonly WebsiteLocale[];
}) {
    const { t, locale } = useT();
    const { auth } = usePage().props;
    const [chosen, setChosen] = useState<string | null>(null);
    const selected = websiteLocale(locales, auth.user.locale || locale, chosen);

    return (
        <>
            {selected ? (
                <Combobox
                    className="eco-website-locale"
                    label={t('Language')}
                    options={locales.map((option) => ({
                        value: option.tag,
                        label: websiteLocaleLabel(option),
                    }))}
                    value={selected.tag}
                    onChange={setChosen}
                />
            ) : (
                <span className="eco-website-empty">
                    {t('No published website languages')}
                </span>
            )}
            {selected ? (
                <a
                    className="v-button v-secondary v-size-md"
                    href={selected.href}
                    target="_blank"
                    rel="noopener noreferrer"
                >
                    <Globe2 aria-hidden="true" />
                    {t('View website')}
                </a>
            ) : (
                <Button disabled>
                    <Globe2 aria-hidden="true" />
                    {t('View website')}
                </Button>
            )}
        </>
    );
}
