import { useT } from '@/lib/i18n';
import { Eye, PenLine, Settings2, SlidersHorizontal } from 'lucide-react';
import { TabList } from './TabList';

export function EditorTabs({
    id,
    tabs,
    labels,
    active,
    onChange,
}: {
    id: string;
    tabs: readonly string[];
    /** Localized text is independent from stable tab keys used for icons. */
    labels?: readonly string[];
    active: number;
    onChange: (index: number) => void;
}) {
    const { t } = useT();
    return (
        <TabList
            id={id}
            className="ew-editor-tabs"
            label={t(id === 'studio' ? 'Compose sections' : 'Editor sections')}
            items={tabs.map((name, index) => ({
                id: String(index),
                label: labels?.[index] ?? name,
                icon:
                    name === 'Preview'
                        ? Eye
                        : name === 'Design'
                          ? SlidersHorizontal
                          : name === 'Details'
                            ? Settings2
                            : PenLine,
                panelId: id + '-panel-' + index,
            }))}
            value={String(active)}
            onChange={(key) => onChange(Number(key))}
        />
    );
}
