import { useState, useRef } from 'react';
import './controls.css';
export function InlineText({
    label,
    value,
    onChange,
    disabled,
    multiline,
    display,
    placeholder = 'Add ' + label.toLowerCase(),
    required,
    className = '',
    type = 'text',
}: {
    label: string;
    value: string;
    onChange: (next: string) => void;
    disabled?: boolean;
    multiline?: boolean;
    display?: string;
    placeholder?: string;
    required?: boolean;
    className?: string;
    type?: 'text' | 'number';
}) {
    const [editing, edit] = useState(false);
    const cancelled = useRef(false);
    const common = {
        className: 'vc-editor ' + className,
        'aria-label': label,
        defaultValue: value,
        required,
        autoFocus: true,
        onBlur: (
            e: React.FocusEvent<HTMLInputElement | HTMLTextAreaElement>,
        ) => {
            edit(false);
            const next = e.currentTarget.value.trim();
            if (
                !cancelled.current &&
                e.currentTarget.validity.valid &&
                next !== value &&
                (!required || next)
            )
                onChange(next);
        },
        onKeyDown: (
            e: React.KeyboardEvent<HTMLInputElement | HTMLTextAreaElement>,
        ) => {
            if (
                e.key === 'Escape' ||
                (e.key === 'Enter' && (!multiline || e.ctrlKey || e.metaKey))
            ) {
                e.stopPropagation();
                e.preventDefault();
                cancelled.current = e.key === 'Escape';
                e.currentTarget.blur();
            }
        },
    };
    if (editing)
        return multiline ? (
            <textarea rows={3} {...common} />
        ) : (
            <input
                type={type}
                step={type === 'number' ? 'any' : undefined}
                {...common}
            />
        );
    return (
        <button
            type="button"
            aria-label={label}
            className={'vc-inline ' + className}
            disabled={disabled}
            onClick={() => {
                cancelled.current = false;
                edit(true);
            }}
        >
            {display ?? (value || <span>{placeholder}</span>)}
        </button>
    );
}
