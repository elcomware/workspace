import { useLayoutEffect, useRef, type ReactNode } from 'react';
import { SplitPane } from '@/components/design-system/SplitPane';

// Keep the table mounted so opening a record preserves its filters and scroll.
export function RecordSplit({
    name,
    children,
    panel,
}: {
    name: string;
    children: ReactNode;
    panel: ReactNode;
}) {
    const container = useRef<HTMLDivElement>(null);
    const previous = useRef<HTMLElement | null>(null);
    const open = !!panel;
    useLayoutEffect(() => {
        const parent = container.current;
        if (!parent) return;
        if (open) {
            previous.current =
                Array.from(
                    parent.querySelectorAll<HTMLElement>(
                        '.rg-cell[data-active=true] > button,.rg-link[aria-current=true]',
                    ),
                ).find((n) => n.offsetWidth) ?? null;
        } else if (previous.current) {
            previous.current.focus({ preventScroll: true });
            previous.current.scrollIntoView({
                block: 'nearest',
                inline: 'nearest',
            });
            previous.current = null;
        }
    }, [open, panel]);
    return (
        <div ref={container}>
            <SplitPane
                id={'delivery-' + name}
                className={open ? 'rg-split' : 'rg-split rg-closed'}
                stackBelow={705}
                min={45}
                max={68}
                defaultSize={64}
                startLabel={name}
                endLabel="Record details"
                start={children}
                end={panel}
            />
        </div>
    );
}
