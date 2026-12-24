import { PersonAvatar } from './PersonAvatar';
import { useT } from '@/lib/i18n';
import { useState, useRef, useId, useLayoutEffect, useEffect } from 'react';
import { createPortal } from 'react-dom';
import { toast } from 'sonner';
import { actionIcons } from './actionIcons';
import './controls.css';

export type Choice =
    | string
    | { value: string | number; label: string; disabled?: boolean };
type Props = {
    label: string;
    options: readonly Choice[];
    value?: string | number;
    defaultValue?: string | number;
    onChange?: (value: string) => void;
    name?: string;
    required?: boolean;
    disabled?: boolean;
    className?: string;
    placeholder?: string;
};
function tone(value: string) {
    if (
        /^(done|accepted|complete|completed|approved|go|verified|closed|low|mitigated)$/i.test(
            value,
        )
    )
        return 'good';
    if (/^(rejected|stop|blocked|critical|overdue|declined)$/i.test(value))
        return 'bad';
    if (
        /progress|review|waiting|active|pending|high|conditions|hold|requested|medium/i.test(
            value,
        )
    )
        return 'active';
    return 'neutral';
}

/** A compact native checkbox with a clickable, keyboard-accessible label. */
export function CheckboxField({
    checked,
    onChange,
    label,
    disabled,
}: {
    checked: boolean;
    onChange: (checked: boolean) => void;
    label: string;
    disabled?: boolean;
}) {
    return (
        <label className="vc-check-field">
            <input
                type="checkbox"
                checked={checked}
                onChange={(event) => onChange(event.target.checked)}
                disabled={disabled}
            />
            <span>{label}</span>
        </label>
    );
}

type RemoteChoices = {
    onSearch: (value: string) => void;
    pending: boolean;
    emptyText: string;
    notice?: string;
};

export function Combobox({
    options,
    label,
    name,
    value,
    defaultValue,
    onChange,
    placeholder,
    required,
    disabled,
    className = '',
    variant = 'field',
    remote,
}: Props & {
    variant?: 'field' | 'member' | 'status';
    remote?: RemoteChoices;
}) {
    const { t } = useT();
    const choices = options.map((c) =>
        typeof c === 'string'
            ? { label: c, value: c, disabled: false }
            : { ...c, value: String(c.value) },
    );
    const initial = String(
        defaultValue ?? (required ? '' : (choices[0]?.value ?? '')),
    );
    const [local, setLocal] = useState(initial);
    const selected = String(value ?? local);
    const display =
        choices.find((c) => c.value === selected)?.label ??
        (selected || placeholder || t('Choose'));
    const [open, toggle] = useState(false);
    const [search, filter] = useState('');
    const [index, point] = useState(0);
    const trigger = useRef<HTMLButtonElement>(null);
    const box = useRef<HTMLDivElement>(null);
    const list = useId();
    const visible = remote
        ? remote.pending
            ? []
            : choices
        : choices.filter((c) =>
              c.label.toLowerCase().includes(search.trim().toLowerCase()),
          );
    const active = Math.min(index, Math.max(0, visible.length - 1));

    const choose = (i: number) => {
        const c = visible[i];
        if (!c || c.disabled) return;
        setLocal(c.value);
        toggle(false);
        trigger.current?.focus({ preventScroll: true });
        if (selected !== c.value) onChange?.(c.value);
    };
    function show() {
        filter('');
        remote?.onSearch('');
        point(
            Math.max(
                0,
                choices.findIndex((c) => c.value === selected),
            ),
        );
        toggle(true);
    }
    useEffect(() => {
        const form = trigger.current?.form;
        const reset = () => setLocal(initial);
        form?.addEventListener('reset', reset);
        return () => form?.removeEventListener('reset', reset);
    }, [initial]);
    useLayoutEffect(() => {
        const el = box.current,
            btn = trigger.current;
        if (!open || !el || !btn) return;
        const place = () => {
            const r = btn.getBoundingClientRect();
            const w = Math.min(Math.max(228, r.width), window.innerWidth - 16);
            const below = window.innerHeight - r.bottom;
            const above = below < 250 && r.top > below;
            Object.assign(el.style, {
                width: w + 'px',
                left:
                    Math.max(8, Math.min(r.left, window.innerWidth - w - 8)) +
                    'px',
                maxHeight: Math.min(318, (above ? r.top : below) - 12) + 'px',
                top: above ? 'auto' : r.bottom + 4 + 'px',
                bottom: above ? window.innerHeight - r.top + 4 + 'px' : 'auto',
            });
        };
        const outside = (event: Event) => {
            if (
                !el.contains(event.target as Node) &&
                !btn.contains(event.target as Node)
            )
                toggle(false);
        };
        place();
        el.querySelector('input')?.focus({ preventScroll: true });
        document.addEventListener('pointerdown', outside, true);
        document.addEventListener('focusin', outside, true);
        window.addEventListener('resize', place);
        document.addEventListener('scroll', place, true);
        return () => {
            document.removeEventListener('pointerdown', outside, true);
            document.removeEventListener('focusin', outside, true);
            window.removeEventListener('resize', place);
            document.removeEventListener('scroll', place, true);
        };
    }, [open]);
    useLayoutEffect(() => {
        if (open)
            box.current
                ?.querySelector('[data-focus=true]')
                ?.scrollIntoView({ block: 'nearest' });
    }, [active, open, search]);
    const content = (
        <>
            {variant === 'member' && selected && (
                <PersonAvatar id={selected} name={display} size={21} />
            )}
            <span>
                {variant === 'member' && selected
                    ? display.split(' ')[0]
                    : display}
            </span>
        </>
    );
    const cls = 'vc-control vc-' + variant + ' ' + className;
    if (variant === 'status' && !onChange)
        return (
            <span title={display} className={cls} data-tone={tone(display)}>
                {content}
            </span>
        );
    return (
        <span className="vc-wrap">
            {(name || required) && (
                <input
                    className="vc-submit"
                    name={name}
                    value={selected}
                    onChange={() => {}}
                    onInvalid={() => trigger.current?.focus()}
                    required={required}
                    disabled={disabled}
                    aria-label={label}
                    tabIndex={-1}
                />
            )}
            <button
                type="button"
                ref={trigger}
                className={cls}
                title={display}
                data-tone={tone(display)}
                aria-haspopup="listbox"
                aria-expanded={open}
                aria-label={label + ' · ' + display}
                disabled={disabled}
                onClick={() => (open ? toggle(false) : show())}
                onKeyDown={(e) => {
                    if (['ArrowDown', 'ArrowUp'].includes(e.key)) {
                        e.preventDefault();
                        show();
                    }
                }}
            >
                {content}
            </button>
            {open &&
                createPortal(
                    <div
                        ref={box}
                        className="vc-popup"
                        onClick={(e) => e.stopPropagation()}
                        onKeyDown={(e) => {
                            e.stopPropagation();
                            if (e.key === 'Tab') {
                                toggle(false);
                                trigger.current?.focus();
                                return;
                            }
                            if (e.key === 'Escape') {
                                e.preventDefault();
                                toggle(false);
                                trigger.current?.focus();
                            }
                            if (e.key === 'Enter') {
                                e.preventDefault();
                                choose(active);
                            }
                            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                                e.preventDefault();
                                const n = visible.length || 1;
                                point(
                                    (active +
                                        (e.key === 'ArrowDown' ? 1 : -1) +
                                        n) %
                                        n,
                                );
                            }
                        }}
                    >
                        <input
                            role="combobox"
                            aria-expanded="true"
                            aria-controls={list}
                            aria-autocomplete="list"
                            aria-activedescendant={
                                visible[active]
                                    ? list + '-' + active
                                    : undefined
                            }
                            aria-label={label}
                            placeholder={t('Search: :label', { label })}
                            value={search}
                            onChange={(e) => {
                                filter(e.target.value);
                                point(0);
                                remote?.onSearch(e.target.value);
                            }}
                        />
                        <div
                            role="listbox"
                            aria-label={label}
                            id={list}
                            aria-busy={remote?.pending || undefined}
                        >
                            {visible.map((c, i) => (
                                <button
                                    type="button"
                                    key={c.value}
                                    id={list + '-' + i}
                                    tabIndex={-1}
                                    role="option"
                                    aria-selected={selected === c.value}
                                    disabled={c.disabled}
                                    data-focus={active === i}
                                    onMouseDown={(e) => e.preventDefault()}
                                    onClick={() => choose(i)}
                                >
                                    {variant === 'member' && c.value && (
                                        <PersonAvatar
                                            id={c.value}
                                            name={c.label}
                                            size={22}
                                        />
                                    )}
                                    {variant === 'status' && (
                                        <i data-tone={tone(c.label)} />
                                    )}
                                    <span>{c.label}</span>
                                    {selected === c.value && (
                                        <actionIcons.approve size={14} />
                                    )}
                                </button>
                            ))}
                            {!visible.length && !remote && (
                                <small>{t('No matches')}</small>
                            )}
                        </div>
                        {remote && (
                            <small
                                role="status"
                                aria-live="polite"
                                aria-atomic="true"
                            >
                                {visible.length
                                    ? remote.notice
                                    : remote.emptyText}
                            </small>
                        )}
                    </div>,
                    trigger.current?.closest('dialog') ?? document.body,
                )}
        </span>
    );
}

export function StatusChip({
    options = [],
    label = 'Status',
    ...props
}: Omit<Props, 'options' | 'label'> & {
    label?: string;
    options?: readonly Choice[];
}) {
    return (
        <Combobox {...props} variant="status" options={options} label={label} />
    );
}
export function MemberPicker({
    members,
    placeholder = 'Unassigned',
    ...props
}: Omit<Props, 'options'> & {
    members: readonly { id: number | string; name: string }[];
}) {
    return (
        <Combobox
            {...props}
            placeholder={placeholder}
            variant="member"
            options={[
                ...(!props.required ? [{ value: '', label: placeholder }] : []),
                ...members.map((m) => ({ value: m.id, label: m.name })),
            ]}
        />
    );
}

export { InlineText } from './InlineText';
type Save = () => Promise<boolean | string>;
export async function saveWithUndo(label: string, save: Save, undo: Save) {
    const run = async (fn: Save) => {
        try {
            const result = await fn();
            if (result === true) return true;
            toast.error(
                typeof result === 'string'
                    ? result
                    : 'Change could not be saved',
            );
        } catch {
            toast.error('Change could not be saved');
        }
        return false;
    };
    if (!(await run(save))) return false;
    toast.success(label, {
        action: {
            label: 'Undo',
            onClick: () => {
                void run(undo).then((ok) => {
                    if (ok) toast.success('Change undone');
                });
            },
        },
    });
    return true;
}
