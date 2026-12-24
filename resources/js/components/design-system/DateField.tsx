import { useRef, useState } from 'react';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { actionIcons } from './actionIcons';
import './controls.css';
export function DateField({
    value,
    onChange,
    name,
    required,
    className,
    defaultValue = '',
    label: providedLabel,
    emptyLabel: providedEmptyLabel,
    clearLabel,
    disabled,
    mode = 'date',
}: {
    value?: string;
    defaultValue?: string;
    onChange?: (iso: string) => void;
    name?: string;
    required?: boolean;
    className?: string;
    label?: string;
    emptyLabel?: string;
    clearLabel?: string;
    disabled?: boolean;
    mode?: 'date' | 'month';
}) {
    const formatter = useFormat();
    const { t } = useT();
    const label = providedLabel ?? t(name || 'Date');
    const emptyLabel = providedEmptyLabel ?? t('Select date');
    const picker = useRef<HTMLInputElement>(null);
    const [local, setLocal] = useState(defaultValue);
    const day = value ?? local;
    const display = day
        ? mode === 'month'
            ? formatter.monthYear(day + '-01')
            : formatter.date(day)
        : emptyLabel;
    function change(next: string) {
        setLocal(next);
        onChange?.(next);
    }
    return (
        <span className="vc-date">
            <button
                type="button"
                className={className}
                disabled={disabled}
                aria-label={label + ' · ' + display}
                onClick={() => picker.current?.showPicker()}
            >
                <actionIcons.remind size={14} />
                <span>{display}</span>
            </button>
            <input
                ref={picker}
                type={mode}
                tabIndex={-1}
                aria-label={label}
                name={name}
                required={required}
                disabled={disabled}
                value={day}
                onChange={(e) => change(e.target.value)}
            />
            {!required && day && !disabled && (
                <button
                    type="button"
                    aria-label={clearLabel ?? t('Clear :label', { label })}
                    onClick={() => change('')}
                >
                    <actionIcons.reject size={14} />
                </button>
            )}
        </span>
    );
}
