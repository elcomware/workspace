import { type KeyboardEvent } from 'react';
import { useT } from '@/lib/i18n';
import { Eye, PenLine, Settings2, SlidersHorizontal } from 'lucide-react';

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
    function move(e: KeyboardEvent<HTMLButtonElement>, i: number) {
        const last = tabs.length - 1;
        const right =
            getComputedStyle(e.currentTarget).direction === 'rtl' ? -1 : 1;
        let next = i;
        if (e.key === 'Home') next = 0;
        else if (e.key === 'End') next = last;
        else if (e.key === 'ArrowLeft')
            next = (i - right + tabs.length) % tabs.length;
        else if (e.key === 'ArrowRight')
            next = (i + right + tabs.length) % tabs.length;
        else return;
        e.preventDefault();
        onChange(next);
        document.getElementById(id + '-tab-' + next)?.focus();
    }
    return (
        <div
            className="ew-editor-tabs"
            role="tablist"
            aria-label={t(
                id === 'studio' ? 'Compose sections' : 'Editor sections',
            )}
        >
            {tabs.map((name, i) => {
                const Icon =
                    name === 'Preview'
                        ? Eye
                        : name === 'Design'
                          ? SlidersHorizontal
                          : name === 'Details'
                            ? Settings2
                            : PenLine;
                return (
                    <button
                        key={name}
                        type="button"
                        id={id + '-tab-' + i}
                        role="tab"
                        aria-controls={id + '-panel-' + i}
                        aria-selected={active === i}
                        tabIndex={active === i ? 0 : -1}
                        onKeyDown={(e) => move(e, i)}
                        onClick={() => onChange(i)}
                    >
                        <Icon size={16} aria-hidden="true" />
                        {labels?.[i] ?? name}
                    </button>
                );
            })}
        </div>
    );
}
