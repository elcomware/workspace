import { usePage } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, GripVertical } from 'lucide-react';
import {
    useCallback,
    useEffect,
    useId,
    useLayoutEffect,
    useRef,
    useState,
    type CSSProperties,
    type KeyboardEvent,
    type PointerEvent,
    type ReactNode,
} from 'react';
import '@styles/design-system/builders-kit.css';

type Saved = { size?: number; collapsed?: boolean };
const clamp = (n: number, lo: number, hi: number) =>
    Math.min(hi, Math.max(lo, n));

function read(key: string): Saved {
    try {
        const v = JSON.parse(localStorage.getItem(key) || '{}');
        return {
            size: Number.isFinite(v.size) ? v.size : undefined,
            collapsed: v.collapsed === true,
        };
    } catch {
        return {};
    }
}

/**
 * A real resizable split pane. The handle is a chiselled grip you can drag or
 * focus (ArrowLeft/ArrowRight, Shift for larger steps, Home/End, Enter to hide
 * or show the end pane, double-click to reset). The position is remembered per
 * user in localStorage. In a narrow container the panes stack and the handle
 * is not shown.
 */
export function SplitPane({
    id,
    start,
    end,
    startLabel = 'Editor',
    endLabel = 'Preview',
    defaultSize = 50,
    min = 28,
    max = 72,
    stackBelow = 820,
    collapsibleEnd = false,
    className = '',
}: {
    /** Unique per screen; combined with the signed-in user for storage. */
    id: string;
    start: ReactNode;
    end: ReactNode;
    startLabel?: string;
    endLabel?: string;
    /** Width of the start pane as a percentage. */
    defaultSize?: number;
    min?: number;
    max?: number;
    /** Container width (px) below which the panes stack. */
    stackBelow?: number;
    /** Allow the end pane to be hidden from the handle. */
    collapsibleEnd?: boolean;
    className?: string;
}) {
    const user =
        usePage<{ auth?: { user?: { id: number } | null } }>().props.auth?.user
            ?.id ?? 'guest';
    const key = `ew-split-v1:${user}:${id}`;
    const host = useRef<HTMLDivElement>(null);
    const [size, setSize] = useState(defaultSize);
    const [collapsed, setCollapsed] = useState(false);
    const [stacked, setStacked] = useState(false);
    const [dragging, setDragging] = useState(false);
    const [ready, setReady] = useState(false);
    const labelId = useId();
    const endId = useId();

    useLayoutEffect(() => {
        const saved = read(key);
        if (saved.size !== undefined) setSize(clamp(saved.size, min, max));
        setCollapsed(!!saved.collapsed && collapsibleEnd);
        setReady(true);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [key]);

    useEffect(() => {
        if (!ready || dragging) return;
        try {
            localStorage.setItem(key, JSON.stringify({ size, collapsed }));
        } catch {
            /* storage may be unavailable */
        }
    }, [size, collapsed, dragging, ready, key]);

    useLayoutEffect(() => {
        const node = host.current;
        if (!node) return;
        const measure = () => setStacked(node.clientWidth < stackBelow);
        const observer = new ResizeObserver(measure);
        observer.observe(node);
        measure();
        return () => observer.disconnect();
    }, [stackBelow]);

    const set = useCallback(
        (n: number) => setSize(Math.round(clamp(n, min, max) * 10) / 10),
        [min, max],
    );

    function fromPointer(e: PointerEvent<HTMLDivElement>) {
        const box = host.current!.getBoundingClientRect();
        const rtl = getComputedStyle(host.current!).direction === 'rtl';
        const x = rtl ? box.right - e.clientX : e.clientX - box.left;
        set((x / Math.max(box.width, 1)) * 100);
    }
    function keys(e: KeyboardEvent<HTMLDivElement>) {
        const rtl = getComputedStyle(e.currentTarget).direction === 'rtl';
        const step = e.shiftKey ? 10 : 2;
        if (e.key === 'ArrowLeft') set(size + (rtl ? step : -step));
        else if (e.key === 'ArrowRight') set(size + (rtl ? -step : step));
        else if (e.key === 'Home') set(min);
        else if (e.key === 'End') set(max);
        else if (e.key === 'Enter' && collapsibleEnd) setCollapsed((v) => !v);
        else return;
        e.preventDefault();
    }

    const hideEnd = collapsed && collapsibleEnd && !stacked;
    const style = { '--kit-split': hideEnd ? 100 : size } as CSSProperties;

    return (
        <div
            ref={host}
            className={
                'kit-split' +
                (stacked ? ' is-stacked' : '') +
                (dragging ? ' is-dragging' : '') +
                (hideEnd ? ' is-collapsed' : '') +
                (className ? ' ' + className : '')
            }
            style={style}
        >
            <div
                className="kit-split-pane kit-split-start"
                role="region"
                aria-label={startLabel}
            >
                {start}
            </div>
            {!stacked && (
                <div
                    role="separator"
                    tabIndex={0}
                    id={labelId}
                    className="kit-split-handle"
                    aria-label={`Resize ${startLabel} and ${endLabel}`}
                    aria-orientation="vertical"
                    aria-controls={endId}
                    aria-valuemin={min}
                    aria-valuemax={max}
                    aria-valuenow={Math.round(hideEnd ? max : size)}
                    aria-valuetext={
                        hideEnd
                            ? `${endLabel} hidden`
                            : `${startLabel} ${Math.round(size)} percent`
                    }
                    onKeyDown={keys}
                    onDoubleClick={() => {
                        set(defaultSize);
                        setCollapsed(false);
                    }}
                    onPointerDown={(e) => {
                        if (!e.isPrimary || e.button !== 0 || hideEnd) return;
                        e.preventDefault();
                        e.currentTarget.focus({ preventScroll: true });
                        e.currentTarget.setPointerCapture(e.pointerId);
                        setDragging(true);
                    }}
                    onPointerMove={(e) => dragging && fromPointer(e)}
                    onPointerUp={() => setDragging(false)}
                    onPointerCancel={() => setDragging(false)}
                >
                    <span className="kit-split-grip" aria-hidden="true">
                        <GripVertical size={14} />
                    </span>
                    {collapsibleEnd && (
                        <button
                            type="button"
                            className="kit-split-toggle"
                            tabIndex={-1}
                            aria-label={
                                hideEnd
                                    ? `Show ${endLabel}`
                                    : `Hide ${endLabel}`
                            }
                            onPointerDown={(e) => e.stopPropagation()}
                            onClick={() => setCollapsed((v) => !v)}
                        >
                            {hideEnd ? (
                                <ChevronLeft size={13} />
                            ) : (
                                <ChevronRight size={13} />
                            )}
                        </button>
                    )}
                </div>
            )}
            <div
                id={endId}
                className="kit-split-pane kit-split-end"
                role="region"
                aria-label={endLabel}
                hidden={hideEnd}
            >
                {end}
            </div>
        </div>
    );
}
