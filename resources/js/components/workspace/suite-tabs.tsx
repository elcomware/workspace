import type { LucideIcon } from 'lucide-react';

export type SuiteTabItem<T extends string> = {
    id: T;
    label: string;
    icon?: LucideIcon;
    badge?: number | string;
};

type Props<T extends string> = {
    label: string;
    items: SuiteTabItem<T>[];
    value: T;
    onChange: (value: T) => void;
};

export function SuiteTabs<T extends string>({
    label,
    items,
    value,
    onChange,
}: Props<T>) {
    return (
        <div
            role="tablist"
            aria-label={label}
            className="suite-tabs ws-view-strip"
        >
            {items.map((item) => {
                const Icon = item.icon;
                const active = item.id === value;
                return (
                    <button
                        key={item.id}
                        type="button"
                        role="tab"
                        aria-selected={active}
                        onClick={() => onChange(item.id)}
                    >
                        {Icon && <Icon aria-hidden className="size-4" />}
                        <span>{item.label}</span>
                        {item.badge !== undefined && (
                            <span className="ew-pill py-0 text-[11px]">
                                {item.badge}
                            </span>
                        )}
                    </button>
                );
            })}
        </div>
    );
}
