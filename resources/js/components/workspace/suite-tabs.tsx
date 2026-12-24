import type { LucideIcon } from 'lucide-react';
import { useId } from 'react';
import { TabList } from '@/components/design-system/TabList';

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
    const id = useId();
    return (
        <TabList
            id={id}
            className="suite-tabs ws-view-strip"
            label={label}
            items={items}
            value={value}
            onChange={onChange}
        />
    );
}
