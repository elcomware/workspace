import { Link } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import { useEffect, useRef, type KeyboardEvent } from 'react';
import './tab-list.css';

export type TabItem<T extends string> = {
    id: T;
    label: string;
    icon?: LucideIcon;
    badge?: number | string;
    href?: string;
    panelId?: string;
    disabled?: boolean;
};

export function TabList<T extends string>({
    id,
    label,
    items,
    value,
    onChange,
    className = '',
    attached = false,
    currentPage = false,
}: {
    id: string;
    label: string;
    items: readonly TabItem<T>[];
    value: T;
    onChange?: (value: T) => void;
    className?: string;
    attached?: boolean;
    currentPage?: boolean;
}) {
    const list = useRef<HTMLElement>(null);
    const enabledItems = items.filter((item) => !item.disabled);
    const focusable =
        enabledItems.find((item) => item.id === value)?.id ??
        enabledItems[0]?.id;

    useEffect(() => {
        const nav = list.current;
        const active = nav?.querySelector<HTMLElement>(
            '[aria-selected="true"]',
        );
        if (!nav || !active) return;
        const bounds = nav.getBoundingClientRect();
        const tab = active.getBoundingClientRect();
        if (tab.left < bounds.left) nav.scrollLeft += tab.left - bounds.left;
        else if (tab.right > bounds.right)
            nav.scrollLeft += tab.right - bounds.right;
    }, [value]);

    function move(e: KeyboardEvent<HTMLElement>, index: number) {
        const enabledIndex = enabledItems.findIndex(
            (item) => item.id === items[index].id,
        );
        if (enabledIndex < 0) return;
        let next = enabledIndex;
        const right =
            getComputedStyle(e.currentTarget).direction === 'rtl' ? -1 : 1;
        if (e.key === 'Home') next = 0;
        else if (e.key === 'End') next = enabledItems.length - 1;
        else if (e.key === 'ArrowLeft')
            next =
                (enabledIndex - right + enabledItems.length) %
                enabledItems.length;
        else if (e.key === 'ArrowRight')
            next =
                (enabledIndex + right + enabledItems.length) %
                enabledItems.length;
        else if (e.key === ' ' && items[index].href) {
            e.preventDefault();
            e.currentTarget.click();
            return;
        } else return;
        e.preventDefault();
        document.getElementById(id + '-tab-' + enabledItems[next].id)?.focus();
        if (!enabledItems[next].href) onChange?.(enabledItems[next].id);
    }

    return (
        <nav
            ref={list}
            className={'ew-tabs ' + className}
            role="tablist"
            aria-label={label}
            data-attached={attached}
        >
            {items.map((item, index) => {
                const Icon = item.icon;
                const active = item.id === value;
                const props = {
                    id: id + '-tab-' + item.id,
                    role: 'tab',
                    'aria-selected': active,
                    'aria-current':
                        currentPage && active ? ('page' as const) : undefined,
                    'aria-controls': item.panelId,
                    'aria-disabled': item.disabled || undefined,
                    tabIndex: item.id === focusable ? 0 : -1,
                    onKeyDown: (e: KeyboardEvent<HTMLElement>) =>
                        move(e, index),
                    className: 'ew-tab',
                };
                const content = (
                    <>
                        {Icon && <Icon size={16} aria-hidden="true" />}
                        <span className="ew-tab-label">{item.label}</span>
                        {item.badge != null && (
                            <span className="ew-tab-count">{item.badge}</span>
                        )}
                    </>
                );
                return item.href && !item.disabled ? (
                    <Link key={item.id} href={item.href} {...props}>
                        {content}
                    </Link>
                ) : (
                    <button
                        key={item.id}
                        type="button"
                        disabled={item.disabled}
                        {...props}
                        onClick={() => onChange?.(item.id)}
                    >
                        {content}
                    </button>
                );
            })}
        </nav>
    );
}
