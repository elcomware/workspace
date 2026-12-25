import { Globe2 } from 'lucide-react';
import { useT } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import { cmsCompletionRatio } from './cms-locales';
import { Combobox } from './Controls';
import './cms-locale-picker.css';

export type CmsLocaleOption<T extends string = string> = {
    code: T;
    label: string;
    status?: 'published' | 'draft' | 'missing';
};

/** A single locale selector for authored content or a separate preview.
 * Callers supply supported locales and evidence-based status, not invented copies.
 */
export function CmsLocalePicker<T extends string>({
    value,
    locales,
    onChange,
    label,
    disabled,
    showSummary = false,
    progress,
}: {
    value: T;
    locales: readonly CmsLocaleOption<T>[];
    onChange: (code: T) => void;
    label?: string;
    disabled?: boolean;
    showSummary?: boolean;
    progress?: { completed: number; total: number };
}) {
    const { t, tc } = useT();
    const format = useFormat();
    const fraction = cmsCompletionRatio(progress, locales.length);
    const textLabel = label ?? t('Editing language');
    const statusLabels = {
        published: t('Published'),
        draft: t('Draft'),
        missing: t('Translation pending'),
    };
    const picker = (
        <span className="cms-locale-picker">
            <Globe2 size={15} aria-hidden="true" />
            <Combobox
                label={textLabel}
                options={locales.map((locale) => ({
                    value: locale.code,
                    label:
                        locale.label +
                        (locale.status
                            ? ' · ' + statusLabels[locale.status]
                            : ''),
                }))}
                value={value}
                onChange={(code) => {
                    const locale = locales.find(
                        (option) => option.code === code,
                    );
                    if (locale) onChange(locale.code);
                }}
                disabled={disabled}
            />
        </span>
    );
    if (!showSummary) return picker;
    return (
        <span className="cms-language-summary">
            <span className="cms-language-label">{textLabel}</span>
            {picker}
            <span className="cms-language-count">
                {tc(':count language|:count languages', locales.length)}
            </span>
            {fraction !== null && progress && (
                <span
                    className="cms-language-progress"
                    title={
                        t('Translation progress') +
                        ' · ' +
                        format.number(progress.completed) +
                        ' / ' +
                        format.number(progress.total)
                    }
                >
                    <meter
                        min={0}
                        max={1}
                        value={fraction}
                        aria-label={t('Translation progress')}
                    />
                    <b>{format.percent(fraction)}</b>
                </span>
            )}
        </span>
    );
}
