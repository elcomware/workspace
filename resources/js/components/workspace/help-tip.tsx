import { CircleHelp } from 'lucide-react';
import { useEffect, useId, useRef, useState, type ReactNode } from 'react';

type Props = {
    label?: string;
    children: ReactNode;
};

export function HelpTip({ label = 'More information', children }: Props) {
    const [open, setOpen] = useState(false);
    const id = useId();
    const wrapRef = useRef<HTMLSpanElement>(null);

    useEffect(() => {
        if (!open) return;

        function onKey(e: KeyboardEvent) {
            if (e.key === 'Escape') setOpen(false);
        }

        function onPointer(e: PointerEvent) {
            if (
                wrapRef.current &&
                e.target instanceof Node &&
                !wrapRef.current.contains(e.target)
            ) {
                setOpen(false);
            }
        }

        document.addEventListener('keydown', onKey);
        document.addEventListener('pointerdown', onPointer);
        return () => {
            document.removeEventListener('keydown', onKey);
            document.removeEventListener('pointerdown', onPointer);
        };
    }, [open]);

    return (
        <span
            ref={wrapRef}
            className="relative inline-flex items-center align-middle"
            onMouseEnter={() => setOpen(true)}
            onMouseLeave={() => setOpen(false)}
        >
            <button
                type="button"
                aria-label={label}
                aria-expanded={open}
                aria-describedby={open ? id : undefined}
                onClick={() => setOpen((v) => !v)}
                onFocus={() => setOpen(true)}
                onBlur={() => setOpen(false)}
                className="inline-flex size-4 items-center justify-center rounded-full text-muted-foreground hover:text-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
            >
                <CircleHelp aria-hidden className="size-3.5" />
            </button>
            {open && (
                <span
                    id={id}
                    role="tooltip"
                    className="absolute bottom-full left-1/2 z-50 mb-2 w-60 -translate-x-1/2 rounded-md border border-[var(--ew-rule)] bg-popover px-3 py-2 text-xs leading-relaxed font-normal text-popover-foreground shadow-md"
                >
                    {children}
                </span>
            )}
        </span>
    );
}
